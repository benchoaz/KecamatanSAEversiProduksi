<?php

namespace Tests\Unit;

use App\Services\Media\ShortVideoSubtitleService;
use Tests\TestCase;

class ShortVideoSubtitleServiceTest extends TestCase
{
    public function test_builds_ass_with_safe_margins_and_sanitizes_control_chars(): void
    {
        $svc = new ShortVideoSubtitleService;
        $cues = $svc->buildCuesFromScript(
            '{\\an8}Halo warga! Ini adalah contoh narasi berita singkat yang harus terpotong rapi maksimal dua baris saja.',
            12.0
        );

        $this->assertNotEmpty($cues);
        $ass = $svc->buildAssContent($cues);

        $this->assertStringContainsString('PlayResX: 720', $ass);
        $this->assertStringContainsString('PlayResY: 1280', $ass);
        $this->assertStringContainsString(',65,95,210,1', $ass);
        $this->assertStringNotContainsString('{\\an8}', $ass);
    }

    public function test_wrap_limits_to_two_lines_and_42_chars(): void
    {
        $svc = new ShortVideoSubtitleService;
        $wrapped = $svc->wrapAndSanitize('Satu dua tiga empat lima enam tujuh delapan sembilan sepuluh sebelas duabelas tigabelas empatbelas limabelas');
        $lines = explode('\N', $wrapped);

        $this->assertLessThanOrEqual(2, count($lines));
        foreach ($lines as $line) {
            $this->assertLessThanOrEqual(42, mb_strlen($line));
        }
    }
}
