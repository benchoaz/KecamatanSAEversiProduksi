<?php

namespace Tests\Unit;

use App\Models\Umkm;
use App\Models\UmkmProduct;
use App\Services\SocialMedia\MetaGraphService;
use App\Services\UmkmPhotoStudioService;
use App\Services\UmkmPosterService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UmkmCarouselPosterTest extends TestCase
{
    public function test_generate_carousel_slides_creates_three_valid_4_5_jpegs(): void
    {
        Storage::fake('public');

        $posterService = new UmkmPosterService(new UmkmPhotoStudioService);
        $umkm = new Umkm([
            'id' => 'umkm-car-1',
            'nama_usaha' => 'Cangkarok Bu Sri',
            'jenis_usaha' => 'Kuliner',
            'desa' => 'Alas Kandang',
            'no_wa' => '6282231203765',
        ]);
        $product = new UmkmProduct([
            'nama_produk' => 'Cangkarok Gurih',
            'harga' => 12000,
            'deskripsi' => 'Renyah buatan rumahan warga Desa Alas Kandang.',
        ]);

        $slides = $posterService->generateCarouselSlides(
            $umkm,
            $product,
            99901,
            'https://kecamatanbesuk.web.id/go/umkm/cangkarok?c=99901&src=instagram'
        );

        $this->assertCount(3, $slides);
        foreach ($slides as $rel) {
            Storage::disk('public')->assertExists($rel);
            $info = @getimagesize(Storage::disk('public')->path($rel));
            $this->assertIsArray($info);
            $this->assertSame(1080, $info[0]);
            $this->assertSame(1350, $info[1]);
        }
    }

    public function test_generate_compilation_slides_creates_cover_and_three_item_slides(): void
    {
        Storage::fake('public');

        $posterService = new UmkmPosterService(new UmkmPhotoStudioService);
        $items = [];
        foreach (['Alas Kandang', 'Bago', 'Sindetanyar'] as $idx => $desa) {
            $u = new Umkm([
                'id' => 'umkm-comp-'.$idx,
                'nama_usaha' => 'Usaha '.$desa,
                'jenis_usaha' => 'Kuliner',
                'desa' => $desa,
                'no_wa' => '62812345678'.$idx,
            ]);
            $p = new UmkmProduct([
                'nama_produk' => 'Produk '.$desa,
                'harga' => 15000 + ($idx * 5000),
            ]);
            $items[] = [
                'umkm' => $u,
                'product' => $p,
                'smart_url' => 'https://kecamatanbesuk.web.id/go/umkm/test-'.$idx,
            ];
        }

        $res = $posterService->generateCompilationSlides($items, 99902, 'Besuk');

        $this->assertCount(4, $res['slides']);
        foreach ($res['slides'] as $rel) {
            Storage::disk('public')->assertExists($rel);
        }
        Storage::disk('public')->assertExists($res['square']);
        Storage::disk('public')->assertExists($res['vertical']);
    }

    public function test_meta_graph_publish_instagram_carousel_orchestrates_children_parent_and_publish(): void
    {
        $meta = new MetaGraphService;

        $tooFew = $meta->publishInstagramCarousel('1784', 'tok', ['https://example.com/1.jpg'], 'cap');
        $this->assertFalse($tooFew['success']);

        Http::fake([
            'graph.facebook.com/*/1784/media' => Http::sequence()
                ->push(['id' => 'child_1'], 200)
                ->push(['id' => 'child_2'], 200)
                ->push(['id' => 'child_3'], 200)
                ->push(['id' => 'parent_carousel'], 200),
            'graph.facebook.com/*/1784/media_publish' => Http::response(['id' => 'published_media_99'], 200),
        ]);

        $res = $meta->publishInstagramCarousel('1784', 'tok', [
            'https://kecamatanbesuk.web.id/storage/s1.jpg',
            'https://kecamatanbesuk.web.id/storage/s2.jpg',
            'https://kecamatanbesuk.web.id/storage/s3.jpg',
        ], 'Caption Carousel');

        $this->assertTrue($res['success']);
        $this->assertSame('published_media_99', $res['external_post_id']);
    }
}
