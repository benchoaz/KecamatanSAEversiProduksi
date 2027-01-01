<?php

namespace Tests\Feature;

use App\Models\CommodityPrice;
use App\Services\Economy\BapanasFetcherService;
use App\Services\Economy\SembakoSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SembakoSyncFallbackTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function bapanasHolidayPayload(int $today = 0, int $yesterday = 17000, string $yesterdayDate = '31-12-2026'): array
    {
        $ids = [27, 28, 37, 127, 38, 36, 35, 34];
        $rows = [];
        foreach ($ids as $idx => $id) {
            $rows[] = [
                'id' => $id,
                'name' => 'Komoditas '.$id,
                'satuan' => 'Rp./Kg',
                'today' => $today,
                'yesterday' => $yesterday > 0 ? $yesterday + ($idx * 100) : 0,
                'yesterday_date' => $yesterdayDate,
            ];
        }

        return [
            'status' => 'success',
            'request_data' => [
                ['nasional' => 'Kab. Probolinggo', 'today' => '01 Januari 2027'],
            ],
            'data' => $rows,
        ];
    }

    public function test_parse_response_payload_falls_back_to_yesterday_when_today_is_zero(): void
    {
        $fetcher = app(BapanasFetcherService::class);
        $parsed = $fetcher->parseResponsePayload($this->bapanasHolidayPayload(today: 0, yesterday: 17000, yesterdayDate: '31-12-2026'));

        $this->assertTrue($parsed['used_yesterday_fallback']);
        $this->assertSame('2026-12-31', $parsed['effective_date']);
        $this->assertSame(8, $parsed['non_zero_count']);
        $this->assertSame(17000, $parsed['items'][0]['price_today']);
        $this->assertSame(CommodityPrice::TREND_FLAT, $parsed['items'][0]['trend']);
        $this->assertSame('2026-12-31', $fetcher->parseIndonesianDate('31-12-2026'));
    }

    public function test_sembako_sync_command_succeeds_with_yesterday_fallback_on_holiday(): void
    {
        Http::fake([
            'https://api-panelhargav2.badanpangan.go.id/*' => function ($request) {
                $cityId = (string) ($request->data()['city_id'] ?? '');
                if ($cityId === '') {
                    return Http::response($this->bapanasHolidayPayload(today: 16500, yesterday: 16000), 200);
                }

                return Http::response($this->bapanasHolidayPayload(today: 0, yesterday: 17000, yesterdayDate: '31-12-2026'), 200);
            },
        ]);

        $this->artisan('sembako:sync-prices', ['--source' => 'bapanas'])
            ->assertExitCode(0);

        $this->assertDatabaseHas('commodity_prices', [
            'market_code' => 'all',
            'commodity_slug' => 'beras-premium',
            'effective_date' => '2026-12-31',
            'price_today' => 17000,
            'source' => CommodityPrice::SOURCE_BAPANAS,
        ]);
    }

    public function test_sembako_sync_retains_recent_db_data_when_both_today_and_yesterday_are_zero(): void
    {
        $recentDate = now('Asia/Jakarta')->subDay()->toDateString();

        CommodityPrice::create([
            'area_code' => 'probolinggokab',
            'area_name' => 'Kabupaten Probolinggo',
            'market_code' => 'all',
            'market_name' => 'Kabupaten Probolinggo',
            'commodity_slug' => 'beras-premium',
            'commodity_name' => 'Beras Premium',
            'category' => 'Beras',
            'unit' => 'kg',
            'is_featured' => true,
            'sort_order' => 1,
            'price_yesterday' => 16500,
            'price_today' => 17000,
            'change_amount' => 500,
            'change_percent' => 3.03,
            'trend' => CommodityPrice::TREND_UP,
            'effective_date' => $recentDate,
            'source' => CommodityPrice::SOURCE_BAPANAS,
            'fetched_at' => now('Asia/Jakarta'),
        ]);

        Http::fake([
            'https://api-panelhargav2.badanpangan.go.id/*' => function ($request) {
                $cityId = (string) ($request->data()['city_id'] ?? '');
                if ($cityId === '') {
                    return Http::response($this->bapanasHolidayPayload(today: 16500, yesterday: 16000), 200);
                }

                return Http::response($this->bapanasHolidayPayload(today: 0, yesterday: 0), 200);
            },
        ]);

        $result = app(SembakoSyncService::class)->sync(null, 4, 'bapanas');

        $this->assertTrue($result['success']);
        $this->assertTrue($result['skipped'] ?? false);
        $this->assertSame($recentDate, $result['effective_date']);
        $this->assertNotEmpty($result['stale_warning']);

        $this->artisan('sembako:sync-prices', ['--source' => 'bapanas'])
            ->assertExitCode(0);
    }
}
