<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\AppProfile;
use App\Models\CommodityPrice;
use App\Models\User;
use App\Models\WhatsappSession;
use App\Services\Economy\SembakoQueryService;
use App\Services\Economy\SembakoSyncService;
use App\Services\Economy\SiskaperbapoFetcherService;
use App\Services\WhatsApp\SembakoPriceBotHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SembakoPriceMonitorTest extends TestCase
{
    use RefreshDatabase;

    private function sampleHtml(int $berasMedNow = 15000, int $berasMedYest = 14500, int $rawitNow = 55000, int $rawitYest = 60000, int $minyakKemasanNow = 20000): string
    {
        $fmt = fn (int $v) => $v > 0 ? number_format($v, 0, ',', '.') : '0';

        return <<<HTML
        <h3 class="page-header">Harga Rata-Rata Kabupaten Probolinggo</h3>
        <div class="pasar">Pasar : Pasar Semampir</div>
        <table class="mobile-price-table">
            <tbody>
                <tr class="price-category">
                    <td data-label="No">01</td>
                    <td data-label="Nama Bahan Pokok">BERAS</td>
                    <td data-label="Satuan"></td>
                    <td data-label="Harga Kemarin">0</td>
                    <td data-label="Harga Sekarang">0</td>
                </tr>
                <tr>
                    <td></td>
                    <td>- Beras Premium</td>
                    <td>kg</td>
                    <td>16.500</td>
                    <td>16.500</td>
                </tr>
                <tr>
                    <td></td>
                    <td>- Beras Medium</td>
                    <td>kg</td>
                    <td>{$fmt($berasMedYest)}</td>
                    <td>{$fmt($berasMedNow)}</td>
                </tr>
                <tr><td></td><td>- Gula Kristal Putih</td><td>kg</td><td>19.000</td><td>19.000</td></tr>
                <tr><td></td><td>- Minyak Goreng MINYAKITA</td><td>1 Liter</td><td>15.700</td><td>15.700</td></tr>
                <tr><td></td><td>- Minyak Goreng Kemasan Premium</td><td>1 liter</td><td>20.000</td><td>{$fmt($minyakKemasanNow)}</td></tr>
                <tr><td></td><td>- Telur Ayam Ras</td><td>kg</td><td>27.000</td><td>27.000</td></tr>
                <tr><td></td><td>- Daging Ayam Ras</td><td>kg</td><td>43.000</td><td>40.000</td></tr>
                <tr><td></td><td>- Daging Sapi Paha Belakang</td><td>kg</td><td>125.000</td><td>125.000</td></tr>
                <tr class="price-category"><td>02</td><td>CABE</td><td></td><td>0</td><td>0</td></tr>
                <tr><td></td><td>- Cabe Rawit Merah</td><td>kg</td><td>{$fmt($rawitYest)}</td><td>{$fmt($rawitNow)}</td></tr>
                <tr><td></td><td>- Cabe Merah Besar</td><td>kg</td><td>58.000</td><td>58.000</td></tr>
                <tr><td></td><td>- Bawang Merah</td><td>kg</td><td>30.000</td><td>30.000</td></tr>
                <tr><td></td><td>- Bawang Putih Sinco/Honan</td><td>kg</td><td>28.000</td><td>28.000</td></tr>
                <tr><td></td><td>- GAS ELPIGI 3 Kg</td><td>Kg</td><td>20.000</td><td>20.000</td></tr>
                <tr class="price-category"><td>03</td><td>PUPUK</td><td></td><td>0</td><td>0</td></tr>
                <tr><td></td><td>- Pupuk NPK Non Subsidi</td><td>Kg</td><td>15.000</td><td>15.000</td></tr>
            </tbody>
        </table>
        HTML;
    }

    public function test_parser_extracts_featured_and_extra_commodities_with_trends(): void
    {
        $fetcher = app(SiskaperbapoFetcherService::class);
        $parsed = $fetcher->parseTableHtml($this->sampleHtml());

        $this->assertSame(14, $parsed['non_zero_count']);
        $bySlug = collect($parsed['items'])->keyBy('commodity_slug');

        $berasMed = $bySlug->get('beras-medium');
        $this->assertNotNull($berasMed);
        $this->assertTrue($berasMed['is_featured']);
        $this->assertSame(15000, $berasMed['price_today']);
        $this->assertSame(500, $berasMed['change_amount']);
        $this->assertSame(CommodityPrice::TREND_UP, $berasMed['trend']);

        $rawit = $bySlug->get('cabe-rawit-merah');
        $this->assertNotNull($rawit);
        $this->assertSame(-5000, $rawit['change_amount']);
        $this->assertSame(CommodityPrice::TREND_DOWN, $rawit['trend']);

        $lpg = $bySlug->get('gas-elpigi-3-kg');
        $this->assertNotNull($lpg);
        $this->assertSame('Gas Elpiji 3 Kg', $lpg['commodity_name']);
        $this->assertFalse($lpg['is_featured']);
    }

    public function test_sync_service_handles_holiday_zero_lookback_and_per_item_area_fallback(): void
    {
        $emptyHtml = '<table class="mobile-price-table"><tbody><tr><td></td><td>- Beras Premium</td><td>kg</td><td>0</td><td>0</td></tr></tbody></table>';
        $areaHtml = $this->sampleHtml(berasMedNow: 14433, berasMedYest: 14433, minyakKemasanNow: 20333);
        $semampirHtml = $this->sampleHtml(berasMedNow: 15000, berasMedYest: 14500, minyakKemasanNow: 0);

        Http::fake(function ($request) use ($emptyHtml, $areaHtml, $semampirHtml) {
            $url = $request->url();
            if (str_ends_with($url, '/harga/tabel')) {
                return Http::response('<form id="form1"><input type="hidden" name="csrf_token" value="tok123"></form>', 200);
            }
            if (str_ends_with($url, '/harga/tabel.nodesign')) {
                $data = $request->data();
                if (($data['tanggal'] ?? '') === '2026-12-31') {
                    return Http::response($emptyHtml, 200);
                }
                if (($data['pasar'] ?? '') === '85') {
                    return Http::response($semampirHtml, 200);
                }

                return Http::response($areaHtml, 200);
            }

            return Http::response('', 404);
        });

        $result = app(SembakoSyncService::class)->sync('2026-12-31', 3, 'siskaperbapo');

        $this->assertTrue($result['success']);
        $this->assertSame('2026-12-30', $result['effective_date']);
        $this->assertSame('85', $result['active_market_code']);

        $monitor = app(SembakoQueryService::class)->getHomepageMonitorData();
        $this->assertTrue($monitor['has_data']);
        $this->assertSame('closest', $monitor['default_tab']);

        // Minyak Kemasan di Pasar Semampir bernilai 0 -> otomatis diisi dari Rata-Rata Kabupaten (20.333)
        $closestFeatured = collect($monitor['tabs']['closest']['featured'])->keyBy('slug');
        $minyak = $closestFeatured->get('minyak-goreng-kemasan-premium');
        $this->assertNotNull($minyak);
        $this->assertSame(20333, $minyak['price_today']);
        $this->assertTrue($minyak['is_area_fallback']);
    }

    public function test_sync_service_auto_switches_away_from_stale_frozen_primary_market(): void
    {
        // Simulasikan riwayat 12 hari lalu: Pasar 85 beku sama persis, sementara Pasar 83 & Kabupaten bergerak
        $oldDate = '2026-12-18';
        foreach (['cabe-rawit-merah' => 55000, 'bawang-merah' => 30000, 'daging-ayam-ras' => 40000] as $slug => $frozenPrice) {
            CommodityPrice::create([
                'area_code' => 'probolinggokab',
                'area_name' => 'Kabupaten Probolinggo',
                'market_code' => '85',
                'market_name' => 'Pasar Semampir (Kraksaan)',
                'commodity_slug' => $slug,
                'commodity_name' => $slug,
                'unit' => 'kg',
                'is_featured' => true,
                'price_today' => $frozenPrice,
                'effective_date' => $oldDate,
            ]);
            CommodityPrice::create([
                'area_code' => 'probolinggokab',
                'area_name' => 'Kabupaten Probolinggo',
                'market_code' => '83',
                'market_name' => 'Pasar Dringu',
                'commodity_slug' => $slug,
                'commodity_name' => $slug,
                'unit' => 'kg',
                'is_featured' => true,
                'price_today' => $frozenPrice + 7000,
                'effective_date' => $oldDate,
            ]);
            CommodityPrice::create([
                'area_code' => 'probolinggokab',
                'area_name' => 'Kabupaten Probolinggo',
                'market_code' => 'all',
                'market_name' => 'Rata-Rata Kabupaten Probolinggo',
                'commodity_slug' => $slug,
                'commodity_name' => $slug,
                'unit' => 'kg',
                'is_featured' => true,
                'price_today' => $frozenPrice + 5000,
                'effective_date' => $oldDate,
            ]);
        }

        Http::fake([
            '*/harga/tabel' => Http::response('<input name="csrf_token" value="tok456">', 200),
            '*/harga/tabel.nodesign' => Http::response($this->sampleHtml(rawitNow: 55000, rawitYest: 55000), 200),
        ]);

        $result = app(SembakoSyncService::class)->sync('2026-12-30', 1, 'siskaperbapo');

        $this->assertSame('83', $result['active_market_code']);
        $this->assertSame('Pasar Dringu', $result['active_market_name']);
        $this->assertNotNull($result['stale_warning']);
    }

    public function test_whatsapp_bot_handler_and_ai_block_and_open_data_endpoint(): void
    {
        Http::fake([
            '*/harga/tabel' => Http::response('<input name="csrf_token" value="tok789">', 200),
            '*/harga/tabel.nodesign' => Http::response($this->sampleHtml(), 200),
        ]);

        app(SembakoSyncService::class)->sync('2026-12-31', 0, 'siskaperbapo');

        $botHandler = app(SembakoPriceBotHandler::class);

        // 1. Direct query harga sembako -> native WA formatting (tanpa ** atau markdown link)
        $res = $botHandler->tryHandle('081234567890', 'info harga sembako hari ini');
        $this->assertNotNull($res);
        $this->assertSame('sembako_price_lookup', $res['intent']);
        $this->assertStringContainsString('*HARGA BAHAN POKOK', $res['reply']);
        $this->assertStringContainsString('Rp 15.000/kg', $res['reply']);
        $this->assertStringNotContainsString('**', $res['reply']);
        $this->assertStringNotContainsString('](http', $res['reply']);

        // 2. Jangan membajak sesi pengaduan/form warga yang sedang aktif
        WhatsappSession::create([
            'phone' => '6281234567890',
            'state' => 'COMPLAINT_DESCRIPTION',
            'temp_data' => [],
        ]);
        $blockedDuringSession = $botHandler->tryHandle('081234567890', 'harga sembako');
        $this->assertNull($blockedDuringSession);

        // 3. AI Knowledge Block menyertakan komoditas non-featured saat ditanya spesifik ("pupuk npk")
        $aiBlock = app(SembakoQueryService::class)->getAiKnowledgeBlock('berapa harga pupuk npk hari ini?');
        $this->assertStringContainsString('Pupuk NPK Non Subsidi: Rp 15.000/kg', $aiBlock);

        // 4. Endpoint Open Data SPBE (/api/v1/open/harga-pangan) kembali HTTP 200 & Zero-PII
        $apiResp = $this->getJson('/api/v1/open/harga-pangan');
        $apiResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.effective_date', '2026-12-31');
    }

    public function test_sync_service_falls_back_to_bapanas_json_when_siskaperbapo_returns_403(): void
    {
        $bapanasJson = [
            'status' => 'success',
            'message' => 'Berhasil mendapatkan data',
            'request_data' => [
                ['nasional' => 'Kab. Probolinggo', 'today' => '31 Desember 2026', 'yesterday' => '30 Desember 2026'],
            ],
            'data' => [
                ['id' => 27, 'name' => 'Beras Premium', 'satuan' => 'Rp./Kg', 'today' => 17000, 'yesterday' => 17000],
                ['id' => 28, 'name' => 'Beras Medium', 'satuan' => 'Rp./Kg', 'today' => 13817, 'yesterday' => 13817],
                ['id' => 30, 'name' => 'Bawang Merah', 'satuan' => 'Rp./Kg', 'today' => 41667, 'yesterday' => 35400],
                ['id' => 33, 'name' => 'Cabai Rawit Merah', 'satuan' => 'Rp./Kg', 'today' => 65000, 'yesterday' => 66000],
                ['id' => 35, 'name' => 'Daging Ayam Ras', 'satuan' => 'Rp./Kg', 'today' => 40500, 'yesterday' => 38200],
                ['id' => 36, 'name' => 'Telur Ayam Ras', 'satuan' => 'Rp./Kg', 'today' => 26000, 'yesterday' => 25667],
                ['id' => 37, 'name' => 'Gula Konsumsi', 'satuan' => 'Rp./Kg', 'today' => 19000, 'yesterday' => 19000],
            ],
        ];

        Http::fake([
            'https://siskaperbapo.jatimprov.go.id/*' => Http::response('Forbidden', 403),
            'https://api-panelhargav2.badanpangan.go.id/*' => Http::response($bapanasJson, 200),
        ]);

        $result = app(SembakoSyncService::class)->sync('2026-12-31', 1, 'auto');

        $this->assertTrue($result['success']);
        $this->assertSame(CommodityPrice::SOURCE_BAPANAS, $result['source']);
        $this->assertSame('2026-12-31', $result['effective_date']);
        $this->assertNotNull($result['stale_warning']);

        $monitor = app(SembakoQueryService::class)->getHomepageMonitorData();
        $this->assertTrue($monitor['has_data']);
        $this->assertSame(CommodityPrice::SOURCE_BAPANAS, $monitor['active_source']);
        $this->assertStringContainsString('Bapanas', $monitor['source_label']);
        $this->assertSame('area', $monitor['default_tab']);

        $items = collect($monitor['tabs']['area']['featured'])->keyBy('slug');
        $this->assertSame(41667, $items->get('bawang-merah')['price_today']);
        $this->assertSame(CommodityPrice::TREND_UP, $items->get('bawang-merah')['trend']);
        $this->assertSame(65000, $items->get('cabe-rawit-merah')['price_today']);
        $this->assertSame(CommodityPrice::TREND_DOWN, $items->get('cabe-rawit-merah')['trend']);
    }

    public function test_landing_page_renders_split_one_live_info_and_two_column_sembako_summary(): void
    {
        Http::fake([
            '*/harga/tabel' => Http::response('<input name="csrf_token" value="tok999">', 200),
            '*/harga/tabel.nodesign' => Http::response($this->sampleHtml(), 200),
        ]);

        app(SembakoSyncService::class)->sync('2026-12-31', 0, 'siskaperbapo');
        AppProfile::create([
            'app_name' => 'Kecamatan SAE',
            'region_name' => 'Test',
            'region_level' => 'kecamatan',
            'is_menu_umkm_active' => true,
        ]);
        Cache::forget('app_profile_global');
        $author = User::create([
            'nama_lengkap' => 'Operator Kecamatan',
            'username' => 'operator_info_test',
            'password' => 'secret123',
            'status' => 'aktif',
        ]);

        Announcement::create([
            'title' => 'Pemeliharaan Layanan Dukcapil Terpusat',
            'content' => 'Layanan Dukcapil tutup sementara karena ada pemeliharaan sistem dari pusat.',
            'target_type' => 'public',
            'display_mode' => 'ticker',
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
            'priority' => 'important',
            'is_active' => true,
            'created_by' => $author->id,
        ]);

        Announcement::create([
            'title' => 'Jadwal Pelayanan Keliling Desa',
            'content' => 'Hadir di balai desa pukul 08.30 WIB.',
            'target_type' => 'service',
            'display_mode' => 'ticker',
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
            'priority' => 'normal',
            'is_active' => true,
            'created_by' => $author->id,
        ]);

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Info Hari Ini')
            ->assertSee('Pemeliharaan Layanan Dukcapil Terpusat')
            ->assertSee('Semua Info (2)')
            ->assertSee('Harga Bahan Pokok')
            ->assertSee('Menampilkan', false)
            ->assertSee('6 dari 14', false)
            ->assertSee('Beras Medium')
            ->assertSee('Lihat Semua')
            ->assertSee('allSembakoModal', false)
            ->assertSee('openAllSembakoModal()', false)
            ->assertSee('no-underline', false)
            ->assertDontSee('underline underline-offset-2', false)
            ->assertDontSee('id="sembako-heading"', false)
            ->assertSee('sembako-drawer-empty-', false);

        $this->assertSame(1, substr_count($response->getContent(), 'id="harga-pangan"'));

        $monitor = app(SembakoQueryService::class)->getHomepageMonitorData();
        foreach ($monitor['tabs'] as $tab) {
            $allItems = $tab['all_items'] ?? [];
            $expectedUp = count(array_filter($allItems, fn (array $i) => ($i['trend'] ?? '') === CommodityPrice::TREND_UP));
            $expectedDown = count(array_filter($allItems, fn (array $i) => ($i['trend'] ?? '') === CommodityPrice::TREND_DOWN));
            $this->assertSame($expectedUp, $tab['up_count']);
            $this->assertSame($expectedDown, $tab['down_count']);
        }
    }
}
