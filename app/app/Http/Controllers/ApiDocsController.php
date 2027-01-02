<?php

namespace App\Http\Controllers;

use App\Services\ApplicationProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class ApiDocsController extends Controller
{
    /**
     * GET /docs/api — Interactive Scalar API Reference UI.
     */
    public function index(): View
    {
        $region = appProfile()->full_region_name ?: 'Kecamatan';

        return view('docs.api', [
            'region' => $region,
            'specUrl' => route('docs.api.spec'),
        ]);
    }

    /**
     * GET /docs/api.json — OpenAPI 3.1.0 Specification for BesukSAE.
     */
    public function spec(): JsonResponse
    {
        $profile = appProfile();
        $region = $profile->full_region_name ?: 'Kecamatan';
        $appName = $profile->app_name ?: 'Kecamatan SAE';
        $baseUrl = rtrim((string) app(ApplicationProfileService::class)->getPublicUrl(), '/');

        $spec = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => "{$appName} Open & Partner API ({$region})",
                'version' => '1.0.0',
                'description' => "Dokumentasi resmi integrasi data {$region} berstandar RESTful JSON (SPBE / Satu Data Indonesia). Endpoint `/api/v1/open/*` dapat diakses publik tanpa kunci, sedangkan `/api/v1/partner/*` dan `/api/v1/external/*` memerlukan kunci akses (`Authorization: Bearer bsk_live_...`).",
            ],
            'servers' => [
                ['url' => $baseUrl, 'description' => "Server Produksi {$appName}"],
            ],
            'tags' => [
                ['name' => 'Open Data (Publik)', 'description' => 'Data publik terbuka tanpa token (Berita, Layanan, UMKM, Loker, Desa, FAQ, RSS).'],
                ['name' => 'Partner API (Statistik SPBE)', 'description' => 'Statistik agregat non-PII untuk Portal Kabupaten / SPLP / Satu Data. Wajib scope `stats-read`.'],
                ['name' => 'Bot & Integrasi Eksternal', 'description' => 'Endpoint untuk Bot WhatsApp / n8n dengan autentikasi token ber-scope.'],
            ],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'bsk_live_...',
                        'description' => 'Kunci akses dari Pusat Berbagi Data & Integrasi.',
                    ],
                    'apiKeyHeader' => [
                        'type' => 'apiKey',
                        'in' => 'header',
                        'name' => 'X-API-TOKEN',
                        'description' => 'Header alternatif jika proxy menghapus header Authorization.',
                    ],
                ],
            ],
            'paths' => [
                '/api/v1/open/berita' => [
                    'get' => [
                        'tags' => ['Open Data (Publik)'],
                        'summary' => 'Daftar Berita & Pengumuman Publik',
                        'description' => 'Mengambil daftar berita terpublikasi dengan paginasi. Di-cache 5 menit.',
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Kata kunci pencarian judul/ringkasan'],
                            ['name' => 'kategori', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Filter kategori berita'],
                            ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 10, 'maximum' => 50]],
                            ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 1]],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Daftar berita format SPBE JSON'],
                        ],
                    ],
                ],
                '/api/v1/open/berita/{slug}' => [
                    'get' => [
                        'tags' => ['Open Data (Publik)'],
                        'summary' => 'Detail Berita Publik',
                        'parameters' => [
                            ['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Detail artikel berita'],
                            '404' => ['description' => 'Berita tidak ditemukan'],
                        ],
                    ],
                ],
                '/api/v1/open/rss/berita' => [
                    'get' => [
                        'tags' => ['Open Data (Publik)'],
                        'summary' => 'RSS Feed Berita (XML)',
                        'description' => 'Feed RSS 2.0 siap pakai untuk Website Desa dan pembaca berita.',
                        'responses' => [
                            '200' => ['description' => 'Dokumen RSS 2.0 XML'],
                        ],
                    ],
                ],
                '/api/v1/open/layanan' => [
                    'get' => [
                        'tags' => ['Open Data (Publik)'],
                        'summary' => 'Katalog Layanan & Persyaratan',
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Cari nama layanan'],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Daftar layanan aktif beserta syarat dan estimasi waktu'],
                        ],
                    ],
                ],
                '/api/v1/open/umkm' => [
                    'get' => [
                        'tags' => ['Open Data (Publik)'],
                        'summary' => 'Direktori UMKM & Jasa Terverifikasi',
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'module', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['all', 'umkm', 'jasa']]],
                            ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 12, 'maximum' => 50]],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Daftar UMKM/Jasa dengan kontak WA ter-masking (UU PDP)'],
                        ],
                    ],
                ],
                '/api/v1/open/loker' => [
                    'get' => [
                        'tags' => ['Open Data (Publik)'],
                        'summary' => 'Daftar Lowongan Kerja Aktif',
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 12, 'maximum' => 50]],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Daftar lowongan kerja terverifikasi'],
                        ],
                    ],
                ],
                '/api/v1/open/desa' => [
                    'get' => [
                        'tags' => ['Open Data (Publik)'],
                        'summary' => 'Daftar Profil Desa Wilayah Kecamatan',
                        'responses' => [
                            '200' => ['description' => 'Daftar desa aktif beserta kode Kemendagri & website'],
                        ],
                    ],
                ],
                '/api/v1/open/faq' => [
                    'get' => [
                        'tags' => ['Open Data (Publik)'],
                        'summary' => 'FAQ Pelayanan Publik',
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'module', 'in' => 'query', 'schema' => ['type' => 'string']],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Daftar tanya jawab pelayanan'],
                        ],
                    ],
                ],
                '/api/v1/partner/statistik/pelayanan' => [
                    'get' => [
                        'tags' => ['Partner API (Statistik SPBE)'],
                        'summary' => 'Statistik Agregat Pelayanan (Non-PII)',
                        'description' => 'Memerlukan scope `stats-read`. Mengembalikan rekap jumlah layanan selesai, per jenis, per desa, dan tren bulanan tanpa data pribadi.',
                        'security' => [['bearerAuth' => []], ['apiKeyHeader' => []]],
                        'parameters' => [
                            ['name' => 'tahun', 'in' => 'query', 'schema' => ['type' => 'integer', 'example' => 2026]],
                            ['name' => 'bulan', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12]],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Statistik agregat pelayanan'],
                            '401' => ['description' => 'Token tidak valid'],
                            '403' => ['description' => 'Token tidak memiliki izin stats-read'],
                            '429' => ['description' => 'Batas permintaan per menit terlampaui'],
                        ],
                    ],
                ],
                '/api/v1/partner/statistik/pengaduan' => [
                    'get' => [
                        'tags' => ['Partner API (Statistik SPBE)'],
                        'summary' => 'Statistik Agregat Pengaduan (Non-PII)',
                        'description' => 'Memerlukan scope `stats-read`.',
                        'security' => [['bearerAuth' => []], ['apiKeyHeader' => []]],
                        'parameters' => [
                            ['name' => 'tahun', 'in' => 'query', 'schema' => ['type' => 'integer', 'example' => 2026]],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Statistik agregat pengaduan'],
                        ],
                    ],
                ],
                '/api/v1/partner/statistik/umkm' => [
                    'get' => [
                        'tags' => ['Partner API (Statistik SPBE)'],
                        'summary' => 'Statistik Agregat UMKM, Jasa & Loker',
                        'description' => 'Memerlukan scope `stats-read`.',
                        'security' => [['bearerAuth' => []], ['apiKeyHeader' => []]],
                        'responses' => [
                            '200' => ['description' => 'Ringkasan jumlah UMKM, Jasa, dan Loker aktif'],
                        ],
                    ],
                ],
                '/api/v1/external/umkm/search' => [
                    'get' => [
                        'tags' => ['Bot & Integrasi Eksternal'],
                        'summary' => 'Pencarian UMKM (Format Bot WA)',
                        'description' => 'Memerlukan scope `umkm-read`.',
                        'security' => [['bearerAuth' => []], ['apiKeyHeader' => []]],
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'default' => 'semua']],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Hasil pencarian UMKM untuk Bot WhatsApp'],
                        ],
                    ],
                ],
                '/api/v1/external/faq/search' => [
                    'get' => [
                        'tags' => ['Bot & Integrasi Eksternal'],
                        'summary' => 'Pencarian FAQ (Format Bot WA)',
                        'description' => 'Memerlukan scope `faq-read`.',
                        'security' => [['bearerAuth' => []], ['apiKeyHeader' => []]],
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'module', 'in' => 'query', 'schema' => ['type' => 'string', 'default' => 'pelayanan']],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Hasil pencarian FAQ'],
                        ],
                    ],
                ],
            ],
        ];

        return response()->json($spec);
    }
}
