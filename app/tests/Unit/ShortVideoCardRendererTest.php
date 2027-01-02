<?php

namespace Tests\Unit;

use App\Services\Media\ShortVideoCardRenderer;
use Tests\TestCase;

class ShortVideoCardRendererTest extends TestCase
{
    public function test_renders_intro_teaser_overlay_and_closing_cards_720x1280(): void
    {
        $dir = sys_get_temp_dir().'/svr_cards_'.uniqid();
        @mkdir($dir, 0775, true);

        try {
            // Siapkan 2 gambar dummy untuk teaser 3-strip
            $photo = "{$dir}/sample.jpg";
            $im = imagecreatetruecolor(800, 600);
            imagefill($im, 0, 0, imagecolorallocate($im, 20, 90, 70));
            imagejpeg($im, $photo);
            imagedestroy($im);

            $theme = ['primary_hex' => '#0B3B2E', 'accent_hex' => '#D4A72C', 'dark_hex' => '#101816'];
            $renderer = new ShortVideoCardRenderer;

            $intro = $renderer->renderIntroCard('2 JANUARI 2027', $theme, "{$dir}/intro.png");
            $teaser = $renderer->renderThreeRowTeaser([$photo], 'CEK LAPANGAN', $theme, "{$dir}/teaser.png");
            $overlay = $renderer->renderSlideOverlay('TITIK 1/8', 'Peninjauan Pasar Rakyat', 'Lokasi Terpadu', $theme, "{$dir}/ov.png");
            $closing = $renderer->renderClosingCard([
                'badge' => '8 / 8 TITIK SELESAI',
                'title_lines' => ['Monitoring Lapangan', 'Layanan Terpadu'],
                'leader_label' => 'Tim Monitoring Kecamatan',
                'contact_label' => 'HOTLINE INFORMASI',
                'contact_value' => '0812-0000-0000',
                'footer' => '2 JANUARI 2027 · WILAYAH TEST',
            ], $theme, "{$dir}/closing.png");

            foreach ([$intro, $teaser, $overlay, $closing] as $path) {
                $this->assertFileExists($path);
                $info = getimagesize($path);
                $this->assertSame(720, $info[0]);
                $this->assertSame(1280, $info[1]);
                $this->assertSame(IMAGETYPE_PNG, $info[2]);
            }
        } finally {
            foreach (glob("{$dir}/*") ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
        }
    }
}
