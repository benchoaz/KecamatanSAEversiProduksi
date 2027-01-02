<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Models\Berita;
use App\Models\Desa;
use App\Models\Facility;
use App\Models\Loker;
use App\Models\MasterLayanan;
use App\Models\PelayananFaq;
use App\Models\UmkmLocal;
use App\Services\Economy\SembakoQueryService;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class OpenDataController extends Controller
{
    private const CACHE_TTL_SECONDS = 300;

    private function appMeta(): array
    {
        return Cache::remember('open_api:app_profile', 600, function () {
            $profile = appProfile();

            return [
                'base_url' => rtrim((string) ($profile?->public_url ?: config('app.url')), '/'),
                'region_name' => $profile?->region_name ?: config('services.app_defaults.kecamatan_name', 'Kecamatan'),
            ];
        });
    }

    private function baseUrl(): string
    {
        return $this->appMeta()['base_url'];
    }

    private function regionName(): string
    {
        return $this->appMeta()['region_name'];
    }

    private function maskPhone(?string $phone): ?string
    {
        if (empty($phone)) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (strlen($digits) <= 4) {
            return str_repeat('x', strlen($digits));
        }

        if (strlen($digits) < 10) {
            return substr($digits, 0, 2).'xxxx'.substr($digits, -2);
        }

        return substr($digits, 0, 4).'xxxx'.substr($digits, -3);
    }

    private function envelope(mixed $data, ?array $pagination = null, array $extraMeta = []): JsonResponse
    {
        $meta = array_merge([
            'source' => (appProfile()->app_name ?: 'Kecamatan SAE').' - '.$this->regionName(),
            'version' => '1.0',
            'standard' => 'SPBE / Satu Data Indonesia (JSON)',
            'timestamp' => now()->toIso8601String(),
        ], $extraMeta);

        if ($pagination !== null) {
            $meta['pagination'] = $pagination;
        }

        return response()->json([
            'success' => true,
            'meta' => $meta,
            'data' => $data,
        ]);
    }

    /**
     * GET /api/v1/open/berita
     */
    public function beritaIndex(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $kategori = trim((string) $request->query('kategori', ''));
        $perPage = min(50, max(1, (int) $request->query('per_page', 10)));
        $page = max(1, (int) $request->query('page', 1));

        $cacheKey = 'open_api:berita:'.md5("{$q}|{$kategori}|{$perPage}|{$page}");
        $payload = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($q, $kategori, $perPage) {
            $paginator = Berita::published()
                ->when($q !== '', function ($query) use ($q) {
                    $query->where(function ($sub) use ($q) {
                        $sub->where('judul', 'like', "%{$q}%")
                            ->orWhere('ringkasan', 'like', "%{$q}%");
                    });
                })
                ->when($kategori !== '', fn ($query) => $query->where('kategori', $kategori))
                ->orderByDesc('published_at')
                ->paginate($perPage);

            $baseUrl = $this->baseUrl();
            $items = collect($paginator->items())->map(fn (Berita $item) => [
                'id' => $item->id,
                'judul' => $item->judul,
                'slug' => $item->slug,
                'kategori' => $item->kategori,
                'ringkasan' => $item->ringkasan ?: Str::limit(strip_tags((string) $item->konten), 180),
                'thumbnail_url' => $item->thumbnail_url,
                'published_at' => $item->published_at?->toIso8601String(),
                'url' => $baseUrl.'/berita/'.$item->slug,
            ])->values()->all();

            return [
                'items' => $items,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ];
        });

        return $this->envelope($payload['items'], $payload['pagination']);
    }

    /**
     * GET /api/v1/open/berita/{slug}
     */
    public function beritaShow(string $slug): JsonResponse
    {
        $cacheKey = 'open_api:berita_show:'.md5($slug);
        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($slug) {
            $item = Berita::published()->where('slug', $slug)->first();
            if (! $item) {
                return null;
            }

            return [
                'id' => $item->id,
                'judul' => $item->judul,
                'slug' => $item->slug,
                'kategori' => $item->kategori,
                'ringkasan' => $item->ringkasan,
                'konten' => $item->konten,
                'thumbnail_url' => $item->thumbnail_url,
                'youtube_url' => $item->youtube_url,
                'view_count' => (int) ($item->view_count ?? 0),
                'published_at' => $item->published_at?->toIso8601String(),
                'url' => $this->baseUrl().'/berita/'.$item->slug,
            ];
        });

        if (! $data) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'Berita tidak ditemukan atau belum dipublikasikan.',
                ],
            ], 404);
        }

        return $this->envelope($data);
    }

    /**
     * GET /api/v1/open/rss/berita
     */
    public function beritaRss(): Response
    {
        $xml = Cache::remember('open_api:rss:berita', self::CACHE_TTL_SECONDS, function () {
            $baseUrl = $this->baseUrl();
            $region = $this->regionName();
            $items = Berita::published()
                ->orderByDesc('published_at')
                ->limit(20)
                ->get();

            $rssItems = $items->map(function (Berita $item) use ($baseUrl) {
                $link = htmlspecialchars($baseUrl.'/berita/'.$item->slug, ENT_XML1, 'UTF-8');
                $title = htmlspecialchars((string) $item->judul, ENT_XML1, 'UTF-8');
                $desc = htmlspecialchars(
                    (string) ($item->ringkasan ?: Str::limit(strip_tags((string) $item->konten), 220)),
                    ENT_XML1,
                    'UTF-8'
                );
                $pubDate = ($item->published_at ?? $item->created_at)->toRssString();
                $category = htmlspecialchars((string) ($item->kategori ?? 'Berita'), ENT_XML1, 'UTF-8');

                return "<item><title>{$title}</title><link>{$link}</link><guid isPermaLink=\"true\">{$link}</guid><category>{$category}</category><pubDate>{$pubDate}</pubDate><description>{$desc}</description></item>";
            })->implode("\n");

            $appName = appProfile()->app_name ?: 'Kecamatan SAE';
            $channelTitle = htmlspecialchars("Berita Resmi {$region} ({$appName})", ENT_XML1, 'UTF-8');
            $channelLink = htmlspecialchars($baseUrl, ENT_XML1, 'UTF-8');
            $channelDesc = htmlspecialchars("Feed berita dan pengumuman resmi {$region}.", ENT_XML1, 'UTF-8');
            $lastBuild = now()->toRssString();

            return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                ."<rss version=\"2.0\">\n"
                ."<channel>\n"
                ."<title>{$channelTitle}</title>\n"
                ."<link>{$channelLink}</link>\n"
                ."<description>{$channelDesc}</description>\n"
                ."<language>id-ID</language>\n"
                ."<lastBuildDate>{$lastBuild}</lastBuildDate>\n"
                ."{$rssItems}\n"
                ."</channel>\n"
                .'</rss>';
        });

        return response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
        ]);
    }

    /**
     * GET /api/v1/open/layanan
     */
    public function layananIndex(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $cacheKey = 'open_api:layanan:'.md5($q);

        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($q) {
            return MasterLayanan::where('is_active', true)
                ->when($q !== '', fn ($query) => $query->where('nama_layanan', 'like', "%{$q}%"))
                ->orderBy('urutan')
                ->orderBy('nama_layanan')
                ->get()
                ->map(fn (MasterLayanan $item) => [
                    'id' => $item->id,
                    'nama_layanan' => $item->nama_layanan,
                    'slug' => $item->slug,
                    'deskripsi_syarat' => $item->deskripsi_syarat,
                    'persyaratan_berkas' => $item->attachment_requirements ?? [],
                    'estimasi_waktu' => $item->estimasi_waktu,
                    'is_popular' => (bool) $item->is_popular,
                    'perlu_konfirmasi_desa' => (bool) $item->requires_desa_confirmation,
                ])->values()->all();
        });

        return $this->envelope($data, null, ['count' => count($data)]);
    }

    /**
     * GET /api/v1/open/umkm
     */
    public function umkmIndex(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $module = (string) $request->query('module', 'all');
        $perPage = min(50, max(1, (int) $request->query('per_page', 12)));
        $page = max(1, (int) $request->query('page', 1));

        $cacheKey = 'open_api:umkm:'.md5("{$q}|{$module}|{$perPage}|{$page}");
        $payload = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($q, $module, $perPage) {
            $paginator = UmkmLocal::where('is_active', true)
                ->where('is_verified', true)
                ->where('is_flagged', false)
                ->when(in_array($module, [UmkmLocal::MODULE_UMKM, UmkmLocal::MODULE_JASA], true), function ($query) use ($module) {
                    $query->where('module', $module);
                })
                ->when($q !== '', function ($query) use ($q) {
                    $query->where(function ($sub) use ($q) {
                        $sub->where('name', 'like', "%{$q}%")
                            ->orWhere('product', 'like', "%{$q}%")
                            ->orWhere('address', 'like', "%{$q}%");
                    });
                })
                ->latest()
                ->paginate($perPage);

            $region = $this->regionName();
            $portalUrl = $this->baseUrl().'/umkm';
            $items = collect($paginator->items())->map(fn (UmkmLocal $item) => [
                'id' => $item->id,
                'jenis' => $item->module ?? 'umkm',
                'nama_usaha' => $item->name,
                'produk_jasa' => $item->product,
                'alamat' => $item->address ?: $region,
                'kontak_wa_masked' => $this->maskPhone($item->contact_wa),
                'tautan_portal' => $portalUrl,
            ])->values()->all();

            return [
                'items' => $items,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ];
        });

        return $this->envelope($payload['items'], $payload['pagination']);
    }

    /**
     * GET /api/v1/open/loker
     */
    public function lokerIndex(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $perPage = min(50, max(1, (int) $request->query('per_page', 12)));
        $page = max(1, (int) $request->query('page', 1));

        $cacheKey = 'open_api:loker:'.md5("{$q}|{$perPage}|{$page}");
        $payload = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($q, $perPage) {
            $paginator = Loker::with('desa:id,nama_desa')
                ->where('status', Loker::STATUS_AKTIF)
                ->where('is_verified', true)
                ->where('is_flagged', false)
                ->when($q !== '', function ($query) use ($q) {
                    $query->where(function ($sub) use ($q) {
                        $sub->where('title', 'like', "%{$q}%")
                            ->orWhere('job_category', 'like', "%{$q}%")
                            ->orWhere('description', 'like', "%{$q}%");
                    });
                })
                ->latest()
                ->paginate($perPage);

            $region = $this->regionName();
            $portalUrl = $this->baseUrl().'/loker';
            $items = collect($paginator->items())->map(fn (Loker $item) => [
                'id' => $item->id,
                'judul' => $item->title,
                'kategori' => $item->job_category,
                'lokasi' => $item->nama_desa_manual ?: ($item->desa?->nama_desa ?: $region),
                'waktu_kerja' => $item->work_time,
                'ringkasan' => Str::limit(strip_tags((string) $item->description), 160),
                'kontak_wa_masked' => $this->maskPhone($item->contact_wa),
                'tautan_portal' => $portalUrl,
                'dipublikasikan' => $item->created_at?->toIso8601String(),
            ])->values()->all();

            return [
                'items' => $items,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ];
        });

        return $this->envelope($payload['items'], $payload['pagination']);
    }

    /**
     * GET /api/v1/open/desa
     */
    public function desaIndex(): JsonResponse
    {
        $data = Cache::remember('open_api:desa', self::CACHE_TTL_SECONDS, function () {
            return Desa::active()
                ->orderBy('nama_desa')
                ->get(['id', 'kode_desa', 'nama_desa', 'kecamatan', 'kabupaten', 'website_url'])
                ->map(fn (Desa $item) => [
                    'id' => $item->id,
                    'kode_desa' => $item->kode_desa,
                    'nama_desa' => $item->nama_desa,
                    'kecamatan' => $item->kecamatan,
                    'kabupaten' => $item->kabupaten,
                    'website_url' => $item->website_url,
                ])->values()->all();
        });

        return $this->envelope($data, null, ['count' => count($data)]);
    }

    /**
     * GET /api/v1/open/faq
     */
    public function faqIndex(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $module = trim((string) $request->query('module', ''));
        $cacheKey = 'open_api:faq:'.md5("{$q}|{$module}");

        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($q, $module) {
            return PelayananFaq::where('is_active', true)
                ->when($module !== '', fn ($query) => $query->where('module', $module))
                ->when($q !== '', function ($query) use ($q) {
                    $query->where(function ($sub) use ($q) {
                        $sub->where('question', 'like', "%{$q}%")
                            ->orWhere('answer', 'like', "%{$q}%")
                            ->orWhere('category', 'like', "%{$q}%");
                    });
                })
                ->orderByDesc('priority')
                ->orderByDesc('created_at')
                ->limit(50)
                ->get(['id', 'module', 'category', 'question', 'answer'])
                ->values()
                ->all();
        });

        return $this->envelope($data, null, ['count' => count($data)]);
    }

    /**
     * GET /api/v1/open/harga-pangan
     */
    public function hargaPanganIndex(Request $request, SembakoQueryService $sembakoQuery): JsonResponse
    {
        $scope = trim((string) $request->query('scope', ''));
        $category = trim((string) $request->query('kategori', ''));
        $cacheKey = 'open_api:harga_pangan:'.md5("{$scope}|{$category}");

        $payload = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($sembakoQuery, $scope, $category) {
            return $sembakoQuery->getOpenDataPayload(
                $scope !== '' ? $scope : null,
                $category !== '' ? $category : null
            );
        });

        return $this->envelope($payload, null, [
            'count' => count($payload['items'] ?? []),
            'effective_date' => $payload['effective_date'] ?? null,
        ]);
    }

    /**
     * GET /api/v1/open/agenda (Zero-PII Public Agendas)
     */
    public function agendaIndex(Request $request): JsonResponse
    {
        $days = max(1, min(30, (int) $request->query('days', 14)));
        $cacheKey = 'open_api:agenda:'.$days;

        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($days) {
            if (! Schema::hasTable('agendas')) {
                return [];
            }

            return Agenda::public()
                ->activeSchedule()
                ->upcoming($days)
                ->ordered()
                ->limit(50)
                ->get()
                ->map(fn (Agenda $ag) => [
                    'id' => $ag->id,
                    'title' => $ag->title,
                    'category' => $ag->category,
                    'category_label' => $ag->category_label,
                    'date' => $ag->agenda_date?->toDateString(),
                    'start_time' => substr((string) $ag->start_time, 0, 5),
                    'end_time' => $ag->end_time ? substr((string) $ag->end_time, 0, 5) : null,
                    'location' => $ag->location,
                    'organizer' => $ag->organizer,
                    'facility_slug' => $ag->facility_slug,
                    'status' => $ag->status,
                ])
                ->values()
                ->all();
        });

        return $this->envelope($data, null, ['count' => count($data), 'days' => $days]);
    }

    /**
     * GET /api/v1/open/fasilitas (Zero-PII Facility Catalog)
     */
    public function fasilitasIndex(): JsonResponse
    {
        $data = Cache::remember('open_api:fasilitas:catalog', self::CACHE_TTL_SECONDS, function () {
            if (! Schema::hasTable('facilities')) {
                return [];
            }

            $base = $this->baseUrl();

            return Facility::visiblePublic()
                ->get()
                ->map(fn (Facility $f) => [
                    'id' => $f->id,
                    'name' => $f->name,
                    'slug' => $f->slug,
                    'category' => $f->category,
                    'category_label' => $f->category_label,
                    'location_detail' => $f->location_detail,
                    'capacity' => $f->capacity,
                    'open_time' => substr((string) $f->open_time, 0, 5),
                    'close_time' => substr((string) $f->close_time, 0, 5),
                    'buffer_minutes' => $f->buffer_minutes,
                    'min_lead_days' => $f->min_lead_days,
                    'max_duration_days' => $f->max_duration_days,
                    'require_letter' => (bool) $f->require_letter,
                    'amenities' => $f->amenities ?? [],
                    'status' => $f->status,
                    'url' => "{$base}/fasilitas/{$f->slug}",
                ])
                ->values()
                ->all();
        });

        return $this->envelope($data, null, ['count' => count($data)]);
    }

    /**
     * GET /api/v1/open/fasilitas/jadwal (100% Zero-PII Public Schedule)
     */
    public function fasilitasJadwalIndex(Request $request, FacilityScheduleService $scheduleService): JsonResponse
    {
        if (! Schema::hasTable('facilities')) {
            return $this->envelope([], null, ['count' => 0]);
        }

        $now = Carbon::now('Asia/Jakarta');
        $slug = trim((string) $request->query('slug', ''));
        $year = max(2025, min(2035, (int) $request->query('year', $now->year)));
        $month = max(1, min(12, (int) $request->query('month', $now->month)));
        $cacheKey = 'open_api:fasilitas:jadwal:'.md5("{$slug}|{$year}|{$month}");

        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($scheduleService, $slug, $year, $month) {
            $facilities = Facility::visiblePublic()
                ->when($slug !== '', fn ($q) => $q->where('slug', $slug))
                ->get();

            return $facilities->map(fn (Facility $f) => $scheduleService->getPublicMonthCalendar($f, $year, $month))->values()->all();
        });

        return $this->envelope($data, null, [
            'count' => count($data),
            'year' => $year,
            'month' => $month,
        ]);
    }
}
