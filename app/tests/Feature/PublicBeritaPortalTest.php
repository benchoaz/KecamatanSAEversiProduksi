<?php

namespace Tests\Feature;

use App\Models\NewsBanner;
use App\Services\News\NewsBannerSlotService;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class PublicBeritaPortalTest extends TestCase
{
    public function test_banner_slot_service_assigns_explicit_and_auto_slots_without_duplication(): void
    {
        $service = new NewsBannerSlotService;

        $explicitTop = new NewsBanner(['title' => 'Top Explicit', 'position' => NewsBanner::POSITION_TOP, 'image_path' => 'berita/banners/top.webp']);
        $explicitSidebar = new NewsBanner(['title' => 'Sidebar Explicit', 'position' => NewsBanner::POSITION_SIDEBAR, 'image_path' => 'berita/banners/side.webp']);
        $autoFirst = new NewsBanner(['title' => 'Auto First', 'position' => NewsBanner::POSITION_AUTO, 'image_path' => 'berita/banners/auto1.webp']);
        $autoNull = new NewsBanner(['title' => 'Auto Null', 'position' => null, 'image_path' => 'berita/banners/auto2.webp']);
        $autoOverflow = new NewsBanner(['title' => 'Auto Overflow', 'position' => NewsBanner::POSITION_AUTO, 'image_path' => 'berita/banners/auto3.webp']);

        $slots = $service->resolve(collect([$explicitTop, $explicitSidebar, $autoFirst, $autoNull, $autoOverflow]));

        $this->assertSame(['Top Explicit'], $slots['top']->pluck('title')->all());
        $this->assertSame(['Auto First'], $slots['in_feed']->pluck('title')->all());
        $this->assertSame(['Sidebar Explicit', 'Auto Overflow'], $slots['sidebar']->pluck('title')->all());
        $this->assertSame(['Auto Null'], $slots['bottom']->pluck('title')->all());
    }

    public function test_safe_url_guards_allow_http_https_and_block_dangerous_schemes(): void
    {
        $validHttps = new NewsBanner(['link_url' => 'https://kecamatanbesuk.web.id/umkm']);
        $validHttp = new NewsBanner(['link_url' => 'http://example.com/promo']);
        $xssJs = new NewsBanner(['link_url' => 'javascript:alert(1)']);
        $xssData = new NewsBanner(['link_url' => 'data:text/html,<script>alert(1)</script>']);
        $empty = new NewsBanner(['link_url' => '   ']);

        $this->assertSame('https://kecamatanbesuk.web.id/umkm', $validHttps->safe_link_url);
        $this->assertSame('http://example.com/promo', $validHttp->safe_link_url);
        $this->assertNull($xssJs->safe_link_url);
        $this->assertNull($xssData->safe_link_url);
        $this->assertNull($empty->safe_link_url);

        $this->assertNull(NewsBannerSlotService::sanitizeExternalUrl('javascript:void(0)'));
        $this->assertNull(NewsBannerSlotService::sanitizeExternalUrl('vbscript:msgbox(1)'));
        $this->assertSame('https://besuk.probolinggokab.go.id', NewsBannerSlotService::sanitizeExternalUrl('https://besuk.probolinggokab.go.id'));
    }

    public function test_custom_berita_pagination_renders_accessible_horizontal_markup(): void
    {
        $items = collect(range(1, 12));
        $paginator = new LengthAwarePaginator(
            $items,
            49,
            12,
            1,
            ['path' => 'https://kecamatanbesuk.web.id/berita']
        );

        $html = $paginator->onEachSide(1)->links('public.berita.partials.pagination')->toHtml();

        $this->assertStringContainsString('warta-pagination', $html);
        $this->assertStringContainsString('Menampilkan', $html);
        $this->assertStringContainsString('49', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('Sebelumnya', $html);
        $this->assertStringContainsString('Berikutnya', $html);
        $this->assertStringNotContainsString('class="page-item"', $html);
        $this->assertStringNotContainsString('Showing 1 to 12', $html);
    }

    public function test_banner_slot_partial_handles_empty_safe_and_unsafe_banners(): void
    {
        $emptyHtml = view('public.berita.partials.banner-slot', [
            'slotKey' => 'top',
            'slotBanners' => collect(),
            'label' => 'Ruang Publikasi Utama',
            'placeholderTitle' => 'Slot Banner Utama',
            'placeholderDesc' => 'Tersedia untuk informasi publik.',
            'placeholderSpec' => '1200×300 px · Rasio 4:1',
        ])->render();

        $this->assertStringContainsString('data-banner-slot="top"', $emptyHtml);
        $this->assertStringContainsString('Slot Banner Utama', $emptyHtml);
        $this->assertStringContainsString('1200×300 px · Rasio 4:1', $emptyHtml);

        $safeBanner = new NewsBanner([
            'title' => 'Promo Kopi Besuk',
            'image_path' => 'berita/banners/kopi.webp',
            'link_url' => 'https://kecamatanbesuk.web.id/umkm',
            'position' => NewsBanner::POSITION_SIDEBAR,
        ]);
        $unsafeBanner = new NewsBanner([
            'title' => 'Banner Tanpa Link Aman',
            'image_path' => 'berita/banners/aman.webp',
            'link_url' => 'javascript:alert(1)',
            'position' => NewsBanner::POSITION_SIDEBAR,
        ]);

        $populatedHtml = view('public.berita.partials.banner-slot', [
            'slotKey' => 'sidebar',
            'slotBanners' => collect([$safeBanner, $unsafeBanner]),
            'label' => 'Slot Iklan Sidebar',
        ])->render();

        $this->assertStringContainsString('https://kecamatanbesuk.web.id/umkm', $populatedHtml);
        $this->assertStringContainsString('rel="noopener noreferrer"', $populatedHtml);
        $this->assertStringContainsString('alt="Promo Kopi Besuk"', $populatedHtml);
        $this->assertStringContainsString('alt="Banner Tanpa Link Aman"', $populatedHtml);
        $this->assertStringNotContainsString('javascript:alert(1)', $populatedHtml);
        $this->assertStringNotContainsString('href="#"', $populatedHtml);
    }

    public function test_news_banner_position_label_falls_back_gracefully(): void
    {
        $nullPos = new NewsBanner(['title' => 'Legacy Banner', 'position' => null]);
        $topPos = new NewsBanner(['title' => 'Top Banner', 'position' => NewsBanner::POSITION_TOP]);

        $this->assertSame(NewsBanner::POSITIONS[NewsBanner::POSITION_AUTO], $nullPos->position_label);
        $this->assertSame(NewsBanner::POSITIONS[NewsBanner::POSITION_TOP], $topPos->position_label);
    }
}
