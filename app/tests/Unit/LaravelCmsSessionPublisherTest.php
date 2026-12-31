<?php

namespace Tests\Unit;

use App\Models\Berita;
use App\Models\NewsDistributionTarget;
use App\Services\News\Publishers\LaravelCmsSessionPublisher;
use Tests\TestCase;

class LaravelCmsSessionPublisherTest extends TestCase
{
    protected function makePublisher(): LaravelCmsSessionPublisher
    {
        return new class extends LaravelCmsSessionPublisher
        {
            public function exposeResolvePublishedUrl(
                string $body,
                string $finalUrl,
                Berita $berita,
                NewsDistributionTarget $target,
                string $actionValue,
                array $config = []
            ): string {
                return $this->resolvePublishedUrl($body, $finalUrl, $berita, $target, $actionValue, $config);
            }
        };
    }

    protected function makeTarget(): NewsDistributionTarget
    {
        $target = new NewsDistributionTarget;
        $target->base_url = 'https://besuk.probolinggokab.go.id';
        $target->login_path = '/cms/login';
        $target->create_path = '/cms/berita-create';
        $target->store_path = '/cms/berita-store';

        return $target;
    }

    public function test_resolves_public_article_url_when_cms_redirects_to_cms_berita_index(): void
    {
        $publisher = $this->makePublisher();
        $target = $this->makeTarget();

        $berita = new Berita;
        $berita->judul = 'Pemerintah Kecamatan Besuk Lakukan Verifikasi Lapangan Kios Pupuk';

        $url = $publisher->exposeResolvePublishedUrl(
            '<html><body><h1>Daftar Berita</h1><a href="/cms/berita-edit/99">Edit</a></body></html>',
            'https://besuk.probolinggokab.go.id/cms/berita',
            $berita,
            $target,
            'publish'
        );

        $this->assertSame(
            'https://besuk.probolinggokab.go.id/berita/pemerintah-kecamatan-besuk-lakukan-verifikasi-lapangan-kios-pupuk',
            $url
        );
    }

    public function test_prefers_exact_public_link_found_in_cms_response_html_including_suffix(): void
    {
        $publisher = $this->makePublisher();
        $target = $this->makeTarget();

        $berita = new Berita;
        $berita->judul = 'Pemerintah Kecamatan Besuk Lakukan Verifikasi Lapangan Kios Pupuk';

        $html = '<html><body><a href="/berita/pemerintah-kecamatan-besuk-lakukan-verifikasi-lapangan-kios-pupuk-2">Lihat</a></body></html>';

        $url = $publisher->exposeResolvePublishedUrl(
            $html,
            'https://besuk.probolinggokab.go.id/cms/berita',
            $berita,
            $target,
            'publish'
        );

        $this->assertSame(
            'https://besuk.probolinggokab.go.id/berita/pemerintah-kecamatan-besuk-lakukan-verifikasi-lapangan-kios-pupuk-2',
            $url
        );
    }

    public function test_keeps_cms_url_when_action_is_draft(): void
    {
        $publisher = $this->makePublisher();
        $target = $this->makeTarget();

        $berita = new Berita;
        $berita->judul = 'Draft Berita Kecamatan';

        $url = $publisher->exposeResolvePublishedUrl(
            '<html><body>Draft tersimpan</body></html>',
            'https://besuk.probolinggokab.go.id/cms/berita',
            $berita,
            $target,
            'draft'
        );

        $this->assertSame('https://besuk.probolinggokab.go.id/cms/berita', $url);
    }

    public function test_preserves_direct_non_cms_redirect_url(): void
    {
        $publisher = $this->makePublisher();
        $target = $this->makeTarget();

        $berita = new Berita;
        $berita->judul = 'Berita Lain';

        $url = $publisher->exposeResolvePublishedUrl(
            '<html><body>OK</body></html>',
            'https://besuk.probolinggokab.go.id/artikel/custom-slug-123',
            $berita,
            $target,
            'publish'
        );

        $this->assertSame('https://besuk.probolinggokab.go.id/artikel/custom-slug-123', $url);
    }
}
