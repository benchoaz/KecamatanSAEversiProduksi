<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Berita;
use App\Models\Desa;
use App\Models\MasterLayanan;
use App\Models\PelayananFaq;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Models\UmkmLocal;
use App\Services\Agenda\AgendaScheduleService;
use App\Services\ApplicationProfileService;
use App\Services\Economy\SembakoQueryService;
use App\Services\Geospatial\GeoJsonLayerService;
use App\Services\Geospatial\MapDatasetService;
use App\Support\ModelCache;
use Illuminate\Support\Facades\Cache;

class LandingController extends Controller
{
    public function index()
    {
        $profileService = app(ApplicationProfileService::class);
        $appProfile = $profileService->getProfile();

        $publicAnnouncements = Announcement::active()
            ->where('target_type', 'public')
            ->orderedByPriority()
            ->get();

        $serviceAnnouncements = Announcement::active()
            ->where('target_type', 'service')
            ->orderedByPriority()
            ->get();

        $infoAgendaBundle = app(AgendaScheduleService::class)->getLandingInfoAndAgenda();

        $heroBg = $profileService->getHeroBg();
        $bgOpacity = $profileService->getHeroBgOpacity();
        $bgBlur = $profileService->getHeroBgBlur();
        $isHeroActive = $profileService->isHeroImageActive();
        $heroImage = $profileService->getHeroImage();
        $heroImageAlt = $profileService->getHeroImageAlt();
        $whatsappUrl = $profileService->getWhatsappBotUrl('MENU');

        // Other required vars for the view
        $latestBerita = Berita::published()->latest()->take(3)->get();
        $faqKeywords = [];
        $featuredLayanan = MasterLayanan::where('is_active', true)
            ->where('is_popular', true)
            ->orderBy('urutan')
            ->get();
        $masterLayanan = MasterLayanan::where('is_active', true)->orderBy('urutan')->get();
        $resolvedComplaints = PublicService::where('status', 'Selesai')->take(5)->get();
        $desas = Desa::all();

        // Data UMKM & Produk untuk Etalase Landing Page
        $officialUmkms = Umkm::where('status', 'aktif')->latest()->take(3)->get();
        $featuredProducts = UmkmLocal::where('is_active', true)
            ->where('is_featured', true)
            ->latest()
            ->take(4)
            ->get();

        // Jika tidak ada featured_product, ambil yang terbaru saja
        if ($featuredProducts->isEmpty()) {
            $featuredProducts = UmkmLocal::where('is_active', true)->latest()->take(4)->get();
        }

        // Data Harga Bahan Pokok Harian (di-cache Redis, non-blocking)
        $sembakoMonitor = app(SembakoQueryService::class)->getHomepageMonitorData();
        $geoLayerUrls = app(GeoJsonLayerService::class)->getPublicLayerUrls();

        return view('landing', compact(
            'publicAnnouncements',
            'serviceAnnouncements',
            'infoAgendaBundle',
            'latestBerita',
            'faqKeywords',
            'featuredLayanan',
            'masterLayanan',
            'resolvedComplaints',
            'desas',
            'officialUmkms',
            'featuredProducts',
            'sembakoMonitor',
            'geoLayerUrls',
            'heroBg',
            'bgOpacity',
            'bgBlur',
            'isHeroActive',
            'heroImage',
            'heroImageAlt',
            'whatsappUrl',
            'appProfile'
        ));
    }

    public function statistik()
    {
        $common = $this->prepareStatistikData();
        $desas = $common['desas'];

        // Calculate Overview Summary Safely
        $summary = [
            'pendidikan_tinggi' => $desas->sum(function ($d) {
                $stat = $d->stat_pendidikan;
                if (is_string($stat)) {
                    $stat = json_decode($stat, true);
                }
                if (! is_array($stat)) {
                    return 0;
                }

                // Cocokkan seluruh label perguruan tinggi resmi dari API TataDesa
                return collect($stat)->filter(function ($item) {
                    $nama = strtolower((string) ($item['nama'] ?? ''));

                    return str_contains($nama, 'diploma')
                        || str_contains($nama, 'strata')
                        || str_contains($nama, 'akademi')
                        || str_contains($nama, 'sarjana')
                        || $nama === 's1' || $nama === 's2' || $nama === 's3';
                })->sum(fn ($item) => (int) ($item['jumlah'] ?? 0));
            }),
            'stunting_cases' => $desas->sum(function ($d) {
                $stat = $d->stat_kesehatan;
                if (is_string($stat)) {
                    $stat = json_decode($stat, true);
                }
                if (! is_array($stat)) {
                    return 0;
                }

                return $stat['totalStunting'] ?? 0;
            }),
            'kk_total' => $desas->sum('jumlah_kk'),
            'poverty_avg' => $desas->avg(function ($d) {
                $stat = $d->stat_desil;
                if (is_string($stat)) {
                    $stat = json_decode($stat, true);
                }
                if (! is_array($stat)) {
                    return 0;
                }

                // Prioritaskan tahun terbaru dari yearlyTrend agar tidak double-counting lintas tahun
                $trend = is_array($stat['yearlyTrend'] ?? null) ? $stat['yearlyTrend'] : [];
                if (! empty($trend)) {
                    usort($trend, fn ($a, $b) => ($b['tahun'] ?? 0) <=> ($a['tahun'] ?? 0));

                    return (int) ($trend[0]['desil1'] ?? ($stat['avgDesil1'] ?? 0));
                }

                return (int) ($stat['avgDesil1'] ?? ($stat['totalDesil1'] ?? 0));
            }),
        ];

        return view('landing.statistik.index', array_merge($common, ['summary' => $summary]));
    }

    public function statPendidikan()
    {
        $common = $this->prepareStatistikData('penduduk');
        $statPendidikan = [];
        foreach ($common['desas'] as $desa) {
            $stats = $desa->stat_pendidikan ?? [];
            foreach ($stats as $item) {
                $nama = $item['nama'] ?? '';
                if ($nama) {
                    $statPendidikan[$nama] = ($statPendidikan[$nama] ?? 0) + ($item['jumlah'] ?? 0);
                }
            }
        }
        arsort($statPendidikan);
        $topPendidikan = array_keys(array_slice($statPendidikan, 0, 8));

        return view('landing.statistik.pendidikan', array_merge($common, compact('statPendidikan', 'topPendidikan')));
    }

    public function statPekerjaan()
    {
        $common = $this->prepareStatistikData('penduduk');
        $statPekerjaan = [];
        foreach ($common['desas'] as $desa) {
            $stats = $desa->stat_pekerjaan ?? [];
            foreach ($stats as $item) {
                $nama = $item['nama'] ?? '';
                if ($nama) {
                    $statPekerjaan[$nama] = ($statPekerjaan[$nama] ?? 0) + ($item['jumlah'] ?? 0);
                }
            }
        }
        arsort($statPekerjaan);
        $topPekerjaan = array_keys(array_slice($statPekerjaan, 0, 8));

        return view('landing.statistik.pekerjaan', array_merge($common, compact('statPekerjaan', 'topPekerjaan')));
    }

    public function statAgama()
    {
        $common = $this->prepareStatistikData('penduduk');
        $statAgama = [];
        foreach ($common['desas'] as $desa) {
            $stats = $desa->stat_agama ?? [];
            foreach ($stats as $item) {
                $nama = $item['nama'] ?? '';
                if ($nama) {
                    $statAgama[$nama] = ($statAgama[$nama] ?? 0) + ($item['jumlah'] ?? 0);
                }
            }
        }
        arsort($statAgama);
        $topAgama = array_keys(array_slice($statAgama, 0, 5));

        return view('landing.statistik.agama', array_merge($common, compact('statAgama', 'topAgama')));
    }

    public function statKesehatan()
    {
        $common = $this->prepareStatistikData('penduduk');

        // Focus only on internal village-level health data
        return view('landing.statistik.kesehatan', $common);
    }

    public function statKesejahteraan()
    {
        $common = $this->prepareStatistikData('rasio_desil1');

        return view('landing.statistik.kesejahteraan', $common);
    }

    /**
     * Helper to prepare common data for all statistik pages
     */
    private function prepareStatistikData(string $defaultMapMetric = 'kepadatan')
    {
        $desas = ModelCache::rememberCollection('landing_statistik_desas', 900, Desa::class, function () {
            return Desa::orderBy('nama_desa', 'asc')->get();
        });

        $totalPenduduk = $desas->sum('jumlah_penduduk');
        $totalLaki = $desas->sum('jumlah_laki_laki');
        $totalPerempuan = $desas->sum('jumlah_perempuan');
        $totalKk = $desas->sum('jumlah_kk');
        $totalLuas = $desas->sum('luas_wilayah');

        $demografiStats = [
            'total_penduduk' => $totalPenduduk,
            'total_laki' => $totalLaki,
            'total_perempuan' => $totalPerempuan,
            'total_kk' => $totalKk,
            'total_luas' => $totalLuas,
        ];

        // Settings for Header/Footer consistency
        $profileService = app(ApplicationProfileService::class);
        $heroBg = $profileService->getHeroBg();
        $bgOpacity = $profileService->getHeroBgOpacity();
        $bgBlur = $profileService->getHeroBgBlur();
        $isHeroActive = $profileService->isHeroImageActive();
        $heroImage = $profileService->getHeroImage();
        $heroImageAlt = $profileService->getHeroImageAlt();

        // FAQ Keywords & Public Announcements di-cache 5 menit agar halaman statistik minim query DB
        $faqKeywords = Cache::remember('landing_stat_faq_keywords', 300, function () {
            return PelayananFaq::where('is_active', true)
                ->pluck('keywords')
                ->filter()
                ->flatMap(function ($k) {
                    return explode(',', $k);
                })
                ->map(function ($k) {
                    return trim(strtolower($k));
                })
                ->unique()
                ->values()
                ->toArray();
        });

        $publicAnnouncements = ModelCache::rememberCollection('landing_stat_announcements', 300, Announcement::class, function () {
            return Announcement::active()
                ->where('target_type', 'public')
                ->orderedByPriority()
                ->get();
        });

        $geoLayerService = app(GeoJsonLayerService::class);
        $mapPayload = app(MapDatasetService::class)->buildPublicPayload($desas, $defaultMapMetric);

        return [
            'desas' => $desas,
            'demografiStats' => $demografiStats,
            'geoLayerUrls' => $geoLayerService->getPublicLayerUrls(),
            'mapPayload' => $mapPayload,
            'publicAnnouncements' => $publicAnnouncements,
            'heroBg' => $heroBg,
            'bgOpacity' => $bgOpacity,
            'bgBlur' => $bgBlur,
            'isHeroActive' => $isHeroActive,
            'heroImage' => $heroImage,
            'heroImageAlt' => $heroImageAlt,
            'faqKeywords' => $faqKeywords,
        ];
    }

    public function berita()
    {
        $profileService = app(ApplicationProfileService::class);
        $appProfile = $profileService->getProfile();
        $berita = Berita::published()->latest()->paginate(9);

        return view('public.berita.index', compact('berita', 'appProfile'));
    }
}
