<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Loker;
use App\Models\PublicService;
use App\Models\UmkmLocal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PartnerStatsController extends Controller
{
    private const CACHE_TTL_SECONDS = 120;

    private function regionName(): string
    {
        return Cache::remember('partner_api:region_name', 600, function () {
            return appProfile()->full_region_name ?: 'Kecamatan';
        });
    }

    /**
     * GET /api/v1/partner/statistik/pelayanan
     * Aggregated service statistics only (zero PII, cached 2 minutes).
     */
    public function pelayanan(Request $request): JsonResponse
    {
        $tahun = max(2020, min(2100, (int) $request->query('tahun', now()->year)));
        $bulan = $request->query('bulan') ? max(1, min(12, (int) $request->query('bulan'))) : null;

        $cacheKey = "partner_stats:pelayanan:{$tahun}:".($bulan ?? 'all');
        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($tahun, $bulan) {
            $baseQuery = PublicService::query()
                ->where(function ($q) {
                    $q->where('category', PublicService::CATEGORY_PELAYANAN)
                        ->orWhereNull('category');
                })
                ->whereYear('public_services.created_at', $tahun)
                ->when($bulan, fn ($q) => $q->whereMonth('public_services.created_at', $bulan));

            $total = (clone $baseQuery)->count();
            $selesai = (clone $baseQuery)->where('status', PublicService::STATUS_SELESAI)->count();
            $diproses = (clone $baseQuery)->where('status', PublicService::STATUS_DIPROSES)->count();
            $ditolak = (clone $baseQuery)->where('status', PublicService::STATUS_DITOLAK)->count();
            $menunggu = max(0, $total - $selesai - $diproses - $ditolak);

            $perJenis = (clone $baseQuery)
                ->select('jenis_layanan', DB::raw('COUNT(*) as total'))
                ->groupBy('jenis_layanan')
                ->orderByDesc('total')
                ->limit(15)
                ->get()
                ->toArray();

            $perDesa = (clone $baseQuery)
                ->leftJoin('desa', 'public_services.desa_id', '=', 'desa.id')
                ->select(
                    DB::raw("COALESCE(desa.nama_desa, public_services.nama_desa_manual, 'Tidak disebutkan') as nama_desa"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy(DB::raw("COALESCE(desa.nama_desa, public_services.nama_desa_manual, 'Tidak disebutkan')"))
                ->orderByDesc('total')
                ->get()
                ->toArray();

            $trenBulanan = PublicService::query()
                ->where(function ($q) {
                    $q->where('category', PublicService::CATEGORY_PELAYANAN)
                        ->orWhereNull('category');
                })
                ->whereYear('created_at', $tahun)
                ->select(DB::raw('MONTH(created_at) as bulan'), DB::raw('COUNT(*) as total'))
                ->groupBy('bulan')
                ->orderBy('bulan')
                ->get()
                ->toArray();

            return [
                'ringkasan' => [
                    'total' => $total,
                    'selesai' => $selesai,
                    'diproses' => $diproses,
                    'menunggu' => $menunggu,
                    'ditolak' => $ditolak,
                    'tingkat_penyelesaian_persen' => $total > 0 ? round(($selesai / $total) * 100, 1) : 0.0,
                ],
                'per_jenis_layanan' => $perJenis,
                'per_desa' => $perDesa,
                'tren_bulanan' => $trenBulanan,
            ];
        });

        return response()->json([
            'success' => true,
            'meta' => [
                'source' => (appProfile()->app_name ?: 'Kecamatan SAE').' - '.$this->regionName(),
                'version' => '1.0',
                'privacy' => 'Agregat Non-PII (UU PDP)',
                'periode' => $bulan ? sprintf('%04d-%02d', $tahun, $bulan) : (string) $tahun,
                'timestamp' => now()->toIso8601String(),
            ],
            'data' => $data,
        ]);
    }

    /**
     * GET /api/v1/partner/statistik/pengaduan
     * Aggregated complaint statistics only (zero PII, cached 2 minutes).
     */
    public function pengaduan(Request $request): JsonResponse
    {
        $tahun = max(2020, min(2100, (int) $request->query('tahun', now()->year)));

        $cacheKey = "partner_stats:pengaduan:{$tahun}";
        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($tahun) {
            $baseQuery = PublicService::query()
                ->where('category', PublicService::CATEGORY_PENGADUAN)
                ->whereYear('public_services.created_at', $tahun);

            $total = (clone $baseQuery)->count();
            $selesai = (clone $baseQuery)->where('status', PublicService::STATUS_SELESAI)->count();
            $diproses = (clone $baseQuery)->where('status', PublicService::STATUS_DIPROSES)->count();
            $ditolak = (clone $baseQuery)->where('status', PublicService::STATUS_DITOLAK)->count();
            $menunggu = max(0, $total - $selesai - $diproses - $ditolak);

            $perDesa = (clone $baseQuery)
                ->leftJoin('desa', 'public_services.desa_id', '=', 'desa.id')
                ->select(
                    DB::raw("COALESCE(desa.nama_desa, public_services.nama_desa_manual, 'Tidak disebutkan') as nama_desa"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy(DB::raw("COALESCE(desa.nama_desa, public_services.nama_desa_manual, 'Tidak disebutkan')"))
                ->orderByDesc('total')
                ->get()
                ->toArray();

            $trenBulanan = (clone $baseQuery)
                ->select(DB::raw('MONTH(public_services.created_at) as bulan'), DB::raw('COUNT(*) as total'))
                ->groupBy('bulan')
                ->orderBy('bulan')
                ->get()
                ->toArray();

            return [
                'ringkasan' => [
                    'total' => $total,
                    'selesai' => $selesai,
                    'diproses' => $diproses,
                    'menunggu' => $menunggu,
                    'ditolak' => $ditolak,
                    'tingkat_penyelesaian_persen' => $total > 0 ? round(($selesai / $total) * 100, 1) : 0.0,
                ],
                'per_desa' => $perDesa,
                'tren_bulanan' => $trenBulanan,
            ];
        });

        return response()->json([
            'success' => true,
            'meta' => [
                'source' => (appProfile()->app_name ?: 'Kecamatan SAE').' - '.$this->regionName(),
                'version' => '1.0',
                'privacy' => 'Agregat Non-PII (UU PDP)',
                'periode' => (string) $tahun,
                'timestamp' => now()->toIso8601String(),
            ],
            'data' => $data,
        ]);
    }

    /**
     * GET /api/v1/partner/statistik/umkm
     * Aggregated UMKM, Jasa, and Loker statistics (zero PII, cached 2 minutes).
     */
    public function umkm(): JsonResponse
    {
        $data = Cache::remember('partner_stats:umkm', self::CACHE_TTL_SECONDS, function () {
            $totalUmkm = UmkmLocal::where('is_active', true)
                ->where('is_verified', true)
                ->where('is_flagged', false)
                ->where('module', UmkmLocal::MODULE_UMKM)
                ->count();

            $totalJasa = UmkmLocal::where('is_active', true)
                ->where('is_verified', true)
                ->where('is_flagged', false)
                ->where('module', UmkmLocal::MODULE_JASA)
                ->count();

            $totalLoker = Loker::where('status', Loker::STATUS_AKTIF)
                ->where('is_verified', true)
                ->where('is_flagged', false)
                ->count();

            return [
                'ringkasan' => [
                    'umkm_terverifikasi' => $totalUmkm,
                    'jasa_terverifikasi' => $totalJasa,
                    'loker_aktif' => $totalLoker,
                ],
            ];
        });

        return response()->json([
            'success' => true,
            'meta' => [
                'source' => (appProfile()->app_name ?: 'Kecamatan SAE').' - '.$this->regionName(),
                'version' => '1.0',
                'privacy' => 'Agregat Non-PII (UU PDP)',
                'timestamp' => now()->toIso8601String(),
            ],
            'data' => $data,
        ]);
    }
}
