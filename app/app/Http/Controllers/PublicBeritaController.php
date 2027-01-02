<?php

namespace App\Http\Controllers;

use App\Models\Berita;
use App\Models\Desa;
use App\Models\NewsBanner;
use App\Models\NewsSocialClick;
use App\Services\News\NewsBannerSlotService;
use Illuminate\Http\Request;

class PublicBeritaController extends Controller
{
    public function __construct(
        private readonly NewsBannerSlotService $bannerSlotService
    ) {}

    /**
     * Menampilkan daftar berita yang sudah dipublikasikan.
     * Tidak memerlukan login.
     */
    public function index(Request $request)
    {
        $query = Berita::published()
            ->with(['author:id,nama_lengkap', 'desa:id,nama_desa']);

        // Guard against array/malformed query parameters (e.g. ?desa_id[]=1)
        $rawDesaId = $request->query('desa_id');
        $desaId = is_scalar($rawDesaId) ? (int) $rawDesaId : 0;
        $desaId = $desaId > 0 ? $desaId : null;

        if ($desaId !== null) {
            $query->where('desa_id', $desaId);
        }

        // Guard against array/oversized search input and escape SQL LIKE wildcards
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 100) : '';

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(function ($q) use ($like) {
                $q->where('judul', 'like', $like)
                    ->orWhere('ringkasan', 'like', $like)
                    ->orWhere('kategori', 'like', $like);
            });
        }

        $berita = $query->latest('published_at')->paginate(12)->withQueryString();

        // Fetch popular news for sidebar
        $popularBerita = Berita::published()
            ->orderBy('view_count', 'desc')
            ->take(5)
            ->get();

        // Fetch active banners and map into dedicated editorial slots
        $banners = NewsBanner::active()->get();
        $bannerSlots = $this->bannerSlotService->resolve($banners);

        // Fetch villages for the switcher
        $desas = Desa::where('status', 'aktif')
            ->orderBy('nama_desa', 'asc')
            ->get();

        $selectedDesa = $desaId !== null ? $desas->firstWhere('id', $desaId) : null;

        // Count published news in last 24h per village
        $counts = Berita::published()
            ->where('published_at', '>=', now()->subDay())
            ->whereNotNull('desa_id')
            ->groupBy('desa_id')
            ->selectRaw('desa_id, count(*) as total')
            ->pluck('total', 'desa_id');

        return view('public.berita.index', compact(
            'berita',
            'desas',
            'counts',
            'popularBerita',
            'banners',
            'bannerSlots',
            'search',
            'desaId',
            'selectedDesa'
        ));
    }

    /**
     * Menampilkan detail berita berdasarkan slug.
     */
    public function show($slug)
    {
        $berita = Berita::published()
            ->with(['author:id,nama_lengkap', 'desa:id,nama_desa'])
            ->where('slug', $slug)
            ->firstOrFail();

        $berita->increment('view_count');

        // Catat klik agregasi harian per kanal sumber (Zero-PII: tanpa IP/UA)
        $src = request()->query('src');
        if (is_string($src) && trim($src) !== '') {
            try {
                NewsSocialClick::record($berita->id, $src);
            } catch (\Throwable) {
                // Non-blocking analytics
            }
        }

        // Fetch popular news and banners for sidebar consistency
        $popularBerita = Berita::published()->orderBy('view_count', 'desc')->take(5)->get();
        $banners = NewsBanner::active()->get();
        $bannerSlots = $this->bannerSlotService->resolve($banners);

        return view('public.berita.show', compact('berita', 'popularBerita', 'banners', 'bannerSlots'));
    }
}
