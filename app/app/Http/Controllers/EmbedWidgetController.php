<?php

namespace App\Http\Controllers;

use App\Models\AppProfile;
use App\Models\Berita;
use App\Models\MasterLayanan;
use App\Models\UmkmLocal;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class EmbedWidgetController extends Controller
{
    private function baseUrl(): string
    {
        return rtrim(
            AppProfile::first(['public_url'])?->public_url ?: config('app.url'),
            '/'
        );
    }

    private function regionName(): string
    {
        return AppProfile::first(['region_name'])?->region_name ?: 'Kecamatan Besuk';
    }

    private function renderWidget(string $type, string $title, array $items, string $moreUrl): Response
    {
        $html = view('embed.widget', [
            'type' => $type,
            'title' => $title,
            'region' => $this->regionName(),
            'items' => $items,
            'moreUrl' => $moreUrl,
        ])->render();

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => 'frame-ancestors *',
        ])->withoutCookie('XSRF-TOKEN');
    }

    /**
     * GET /embed/berita
     */
    public function berita(Request $request): Response
    {
        $limit = min(15, max(1, (int) $request->query('limit', 5)));
        $baseUrl = $this->baseUrl();

        $items = Berita::published()
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get()
            ->map(fn (Berita $item) => [
                'title' => $item->judul,
                'subtitle' => Str::limit(strip_tags((string) ($item->ringkasan ?: $item->konten)), 110),
                'meta' => trim(($item->kategori ? $item->kategori.' · ' : '').($item->published_at?->format('d M Y') ?? '')),
                'url' => $baseUrl.'/berita/'.$item->slug,
            ])->all();

        return $this->renderWidget(
            'berita',
            'Berita & Pengumuman Terbaru',
            $items,
            $baseUrl.'/berita'
        );
    }

    /**
     * GET /embed/layanan
     */
    public function layanan(Request $request): Response
    {
        $limit = min(20, max(1, (int) $request->query('limit', 8)));
        $baseUrl = $this->baseUrl();

        $items = MasterLayanan::where('is_active', true)
            ->orderBy('urutan')
            ->orderBy('nama_layanan')
            ->limit($limit)
            ->get()
            ->map(fn (MasterLayanan $item) => [
                'title' => $item->nama_layanan,
                'subtitle' => Str::limit(strip_tags((string) $item->deskripsi_syarat), 110),
                'meta' => $item->estimasi_waktu ? 'Estimasi: '.$item->estimasi_waktu : 'Layanan Resmi',
                'url' => $baseUrl,
            ])->all();

        return $this->renderWidget(
            'layanan',
            'Katalog Layanan Kecamatan',
            $items,
            $baseUrl
        );
    }

    /**
     * GET /embed/umkm
     */
    public function umkm(Request $request): Response
    {
        $limit = min(15, max(1, (int) $request->query('limit', 6)));
        $baseUrl = $this->baseUrl();
        $region = $this->regionName();

        $items = UmkmLocal::where('is_active', true)
            ->where('is_verified', true)
            ->where('is_flagged', false)
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (UmkmLocal $item) => [
                'title' => $item->name,
                'subtitle' => $item->product ?: 'Produk & Jasa Lokal',
                'meta' => strtoupper((string) ($item->module ?? 'UMKM')).' · '.($item->address ?: $region),
                'url' => $baseUrl.'/umkm',
            ])->all();

        return $this->renderWidget(
            'umkm',
            'Direktori UMKM & Jasa Lokal',
            $items,
            $baseUrl.'/umkm'
        );
    }
}
