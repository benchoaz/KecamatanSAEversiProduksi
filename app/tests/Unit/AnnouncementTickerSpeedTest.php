<?php

namespace Tests\Unit;

use App\Models\Announcement;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class AnnouncementTickerSpeedTest extends TestCase
{
    public function test_ticker_speed_options_match_expected_labels(): void
    {
        $options = Announcement::tickerSpeedOptions();

        $this->assertSame([
            Announcement::SPEED_SLOW => 'Lambat (Nyaman Dibaca)',
            Announcement::SPEED_NORMAL => 'Normal',
            Announcement::SPEED_FAST => 'Cepat',
        ], $options);
    }

    public function test_normalize_ticker_speed_defaults_to_slow_for_invalid_or_null(): void
    {
        $this->assertSame(Announcement::SPEED_SLOW, Announcement::normalizeTickerSpeed('slow'));
        $this->assertSame(Announcement::SPEED_NORMAL, Announcement::normalizeTickerSpeed('normal'));
        $this->assertSame(Announcement::SPEED_FAST, Announcement::normalizeTickerSpeed('fast'));
        $this->assertSame(Announcement::SPEED_SLOW, Announcement::normalizeTickerSpeed(null));
        $this->assertSame(Announcement::SPEED_SLOW, Announcement::normalizeTickerSpeed(''));
        $this->assertSame(Announcement::SPEED_SLOW, Announcement::normalizeTickerSpeed('turbo'));
    }

    public function test_speed_pixels_per_second_is_strictly_increasing(): void
    {
        $slow = Announcement::speedPixelsPerSecond(Announcement::SPEED_SLOW);
        $normal = Announcement::speedPixelsPerSecond(Announcement::SPEED_NORMAL);
        $fast = Announcement::speedPixelsPerSecond(Announcement::SPEED_FAST);

        $this->assertLessThan($normal, $slow);
        $this->assertLessThan($fast, $normal);
    }

    public function test_estimate_ticker_duration_scales_with_speed_and_text_length(): void
    {
        $text = str_repeat('Pelayanan Kecamatan Besuk berjalan normal. ', 3);

        $slowDuration = Announcement::estimateTickerDurationSeconds($text, Announcement::SPEED_SLOW, 1);
        $normalDuration = Announcement::estimateTickerDurationSeconds($text, Announcement::SPEED_NORMAL, 1);
        $fastDuration = Announcement::estimateTickerDurationSeconds($text, Announcement::SPEED_FAST, 1);

        $this->assertGreaterThan($normalDuration, $slowDuration);
        $this->assertGreaterThan($fastDuration, $normalDuration);

        $longerText = $text.$text.$text;
        $longerSlowDuration = Announcement::estimateTickerDurationSeconds($longerText, Announcement::SPEED_SLOW, 1);

        $this->assertGreaterThan($slowDuration, $longerSlowDuration);
    }

    public function test_resolve_collection_ticker_speed_handles_empty_and_latest_updated(): void
    {
        $this->assertSame(Announcement::SPEED_SLOW, Announcement::resolveCollectionTickerSpeed([]));

        $older = new Announcement;
        $older->forceFill([
            'ticker_speed' => Announcement::SPEED_FAST,
            'updated_at' => Carbon::parse('2026-12-20 08:00:00'),
        ]);

        $latest = new Announcement;
        $latest->forceFill([
            'ticker_speed' => Announcement::SPEED_NORMAL,
            'updated_at' => Carbon::parse('2026-12-26 10:00:00'),
        ]);

        $this->assertSame(
            Announcement::SPEED_NORMAL,
            Announcement::resolveCollectionTickerSpeed([$older, $latest])
        );
    }
}
