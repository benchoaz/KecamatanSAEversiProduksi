<?php

namespace App\Http\Controllers;

use App\Models\ApiAccessLog;
use App\Models\ApiToken;
use App\Models\AppProfile;
use App\Models\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ApiTokenController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (! auth()->user()->isSuperAdmin()) {
                abort(403, 'Unauthorized. Only Super Admin can manage API tokens.');
            }

            return $next($request);
        });
    }

    /**
     * Display the Data Sharing & Integration Center.
     */
    public function index()
    {
        $tokens = ApiToken::with('user')
            ->orderByDesc('created_at')
            ->paginate(10);

        $hasWebhooks = Schema::hasTable('webhook_endpoints');
        $hasAccessLogs = Schema::hasTable('api_access_logs');

        $webhooks = $hasWebhooks
            ? WebhookEndpoint::with(['deliveries' => fn ($q) => $q->limit(3)])->orderByDesc('created_at')->get()
            : collect();

        $accessLogs = $hasAccessLogs
            ? ApiAccessLog::with('apiToken:id,name,token_prefix,token_last4')
                ->orderByDesc('created_at')
                ->limit(50)
                ->get()
            : collect();

        $stats = [
            'active_tokens' => ApiToken::valid()->count(),
            'active_webhooks' => $hasWebhooks ? WebhookEndpoint::where('is_active', true)->count() : 0,
            'requests_last_24h' => $hasAccessLogs
                ? ApiAccessLog::where('created_at', '>=', now()->subDay())->count()
                : ApiToken::where('last_used_at', '>=', now()->subDay())->count(),
        ];

        $baseUrl = rtrim(
            AppProfile::first(['public_url'])?->public_url ?: config('app.url'),
            '/'
        );

        $catalog = $this->buildDataCatalog($baseUrl);
        $presets = ApiToken::PRESETS;
        $abilities = ApiToken::ABILITIES;
        $webhookEvents = WebhookEndpoint::EVENTS;
        $activeTab = request()->query('tab', 'keys');

        return view('kecamatan.settings.api-tokens.index', compact(
            'tokens',
            'stats',
            'catalog',
            'presets',
            'abilities',
            'webhooks',
            'webhookEvents',
            'accessLogs',
            'activeTab',
            'baseUrl'
        ));
    }

    /**
     * Show the form for creating a new token.
     */
    public function create()
    {
        $abilities = ApiToken::ABILITIES;
        $presets = ApiToken::PRESETS;

        return view('kecamatan.settings.api-tokens.create', compact('abilities', 'presets'));
    }

    /**
     * Store a newly created token in storage (hashed SHA-256 only, shown once).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
            'preset' => 'nullable|string|in:'.implode(',', array_merge(array_keys(ApiToken::PRESETS), ['custom'])),
            'abilities' => 'required_if:preset,custom|nullable|array|min:1',
            'abilities.*' => 'string|in:'.implode(',', array_keys(ApiToken::ABILITIES)),
            'expires_at' => 'nullable|date|after:now',
            'rate_limit_per_minute' => 'nullable|integer|min:10|max:600',
        ], [
            'name.required' => 'Nama aplikasi mitra wajib diisi.',
            'abilities.required_if' => 'Pilih minimal 1 izin akses untuk mode kustom.',
            'abilities.min' => 'Pilih minimal 1 izin akses agar prinsip keamanan tetap terjaga.',
        ]);

        $presetKey = $validated['preset'] ?? 'custom';
        if ($presetKey !== 'custom' && isset(ApiToken::PRESETS[$presetKey])) {
            $resolvedAbilities = ApiToken::PRESETS[$presetKey]['abilities'];
        } else {
            $resolvedAbilities = array_values(array_unique($validated['abilities'] ?? []));
        }

        if (empty($resolvedAbilities)) {
            return back()
                ->withInput()
                ->withErrors(['abilities' => 'Pilih minimal satu preset peran atau satu izin akses.']);
        }

        // Generate prefixed cryptographically secure plain token (never stored in DB)
        $plainToken = ApiToken::generateTokenString();

        $token = ApiToken::create([
            'user_id' => auth()->id(),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'token' => ApiToken::hashToken($plainToken),
            'token_prefix' => ApiToken::extractPrefix($plainToken),
            'token_last4' => ApiToken::extractLast4($plainToken),
            'abilities' => $resolvedAbilities,
            'rate_limit_per_minute' => $validated['rate_limit_per_minute'] ?? 60,
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        return redirect()
            ->route('kecamatan.settings.api-tokens.show', $token)
            ->with('plain_token', $plainToken)
            ->with('success', 'Kunci akses berhasil dibuat. Salin sekarang karena tidak akan ditampilkan lagi.');
    }

    /**
     * Display the specified token (plain token only visible immediately after create/rotate via session flash).
     */
    public function show(ApiToken $apiToken)
    {
        $plainToken = session('plain_token');
        $baseUrl = rtrim(
            AppProfile::first(['public_url'])?->public_url ?: config('app.url'),
            '/'
        );

        return view('kecamatan.settings.api-tokens.show', compact('apiToken', 'plainToken', 'baseUrl'));
    }

    /**
     * Rotate an active token with a 24-hour grace period on the previous key.
     */
    public function rotate(ApiToken $apiToken)
    {
        if ($apiToken->isRevoked()) {
            return redirect()
                ->route('kecamatan.settings.api-tokens.index')
                ->with('error', 'Token yang sudah dicabut tidak dapat diputar. Buat kunci akses baru.');
        }

        $plainToken = ApiToken::generateTokenString();

        $newToken = ApiToken::create([
            'user_id' => auth()->id(),
            'name' => $apiToken->name,
            'description' => $apiToken->description,
            'token' => ApiToken::hashToken($plainToken),
            'token_prefix' => ApiToken::extractPrefix($plainToken),
            'token_last4' => ApiToken::extractLast4($plainToken),
            'abilities' => $apiToken->abilities ?? array_keys(ApiToken::ABILITIES),
            'rate_limit_per_minute' => $apiToken->rate_limit_per_minute ?? 60,
            'rotated_from_id' => $apiToken->id,
            'expires_at' => $apiToken->expires_at && $apiToken->expires_at->isFuture() ? $apiToken->expires_at : null,
        ]);

        // Give the old token a 24-hour grace window for zero-downtime migration
        $graceUntil = now()->addHours(24);
        if (is_null($apiToken->expires_at) || $apiToken->expires_at->gt($graceUntil)) {
            $apiToken->update(['expires_at' => $graceUntil]);
        }

        return redirect()
            ->route('kecamatan.settings.api-tokens.show', $newToken)
            ->with('plain_token', $plainToken)
            ->with('success', 'Kunci akses berhasil diputar. Kunci lama tetap aktif selama 24 jam masa transisi.');
    }

    /**
     * Revoke the specified token immediately.
     */
    public function revoke(ApiToken $apiToken)
    {
        $apiToken->revoke();

        return redirect()
            ->route('kecamatan.settings.api-tokens.index')
            ->with('success', 'Kunci akses "'.$apiToken->name.'" berhasil dicabut dan langsung tidak berlaku.');
    }

    /**
     * Remove the specified token from storage.
     */
    public function destroy(ApiToken $apiToken)
    {
        $name = $apiToken->name;
        $apiToken->delete();

        return redirect()
            ->route('kecamatan.settings.api-tokens.index')
            ->with('success', 'Kunci akses "'.$name.'" berhasil dihapus permanen.');
    }

    /**
     * Build the Data Catalog displayed in Tab 2 (Katalog Data).
     */
    private function buildDataCatalog(string $baseUrl): array
    {
        return [
            [
                'id' => 'open-berita',
                'name' => 'Berita & Pengumuman Resmi',
                'access' => 'public',
                'scope' => null,
                'status' => 'ready',
                'method' => 'GET',
                'endpoint' => $baseUrl.'/api/v1/open/berita',
                'rss_url' => $baseUrl.'/api/v1/open/rss/berita',
                'embed_code' => '<iframe src="'.$baseUrl.'/embed/berita?limit=5" width="100%" height="460" style="border:0;" loading="lazy"></iframe>',
                'description' => 'Feed berita & pengumuman resmi kecamatan format JSON/RSS + Widget Embed siap tempel untuk Website Desa.',
                'privacy_note' => 'Informasi publik terbuka (Standar Satu Data Indonesia).',
                'sample_json' => json_encode([
                    'success' => true,
                    'meta' => ['source' => appProfile()->app_name ?: 'Kecamatan SAE', 'version' => '1.0', 'standard' => 'SPBE / Satu Data Indonesia (JSON)'],
                    'data' => [[
                        'id' => 1,
                        'judul' => 'Jadwal Pelayanan Keliling Bulan Ini',
                        'slug' => 'jadwal-pelayanan-keliling',
                        'kategori' => 'Pengumuman',
                        'published_at' => '2026-12-27T08:00:00+07:00',
                        'url' => $baseUrl.'/berita/jadwal-pelayanan-keliling',
                    ]],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            ],
            [
                'id' => 'open-layanan',
                'name' => 'Katalog Layanan & Persyaratan (SOP)',
                'access' => 'public',
                'scope' => null,
                'status' => 'ready',
                'method' => 'GET',
                'endpoint' => $baseUrl.'/api/v1/open/layanan',
                'embed_code' => '<iframe src="'.$baseUrl.'/embed/layanan?limit=8" width="100%" height="480" style="border:0;" loading="lazy"></iframe>',
                'description' => 'Daftar layanan kecamatan aktif lengkap dengan syarat berkas dan estimasi waktu pengerjaan.',
                'privacy_note' => 'Informasi publik murni, tanpa data pribadi.',
                'sample_json' => json_encode([
                    'success' => true,
                    'meta' => ['source' => appProfile()->app_name ?: 'Kecamatan SAE', 'version' => '1.0'],
                    'data' => [[
                        'nama_layanan' => 'Surat Pengantar KTP & KK',
                        'estimasi_waktu' => '1 Hari Kerja',
                        'perlu_konfirmasi_desa' => true,
                    ]],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            ],
            [
                'id' => 'open-umkm',
                'name' => 'Direktori UMKM & Jasa Lokal',
                'access' => 'public',
                'scope' => null,
                'status' => 'ready',
                'method' => 'GET',
                'endpoint' => $baseUrl.'/api/v1/open/umkm',
                'embed_code' => '<iframe src="'.$baseUrl.'/embed/umkm?limit=6" width="100%" height="460" style="border:0;" loading="lazy"></iframe>',
                'description' => 'Daftar pelaku UMKM & penyedia jasa lokal terverifikasi beserta produk, alamat, dan tautan portal.',
                'privacy_note' => 'Nomor WA disamarkan (UU PDP) tanpa tautan wa.me mentah. Hanya menampilkan data terverifikasi.',
                'sample_json' => json_encode([
                    'success' => true,
                    'meta' => ['source' => appProfile()->app_name ?: 'Kecamatan SAE', 'version' => '1.0'],
                    'data' => [[
                        'jenis' => 'umkm',
                        'nama_usaha' => 'Kopi Robusta '.appProfile()->short_region_name,
                        'produk_jasa' => 'Kopi Bubuk 250g',
                        'alamat' => 'Desa '.(appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju'),
                        'kontak_wa_masked' => '0812xxxx890',
                        'tautan_portal' => $baseUrl.'/umkm',
                    ]],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            ],
            [
                'id' => 'open-loker',
                'name' => 'Lowongan Kerja & Daftar Desa',
                'access' => 'public',
                'scope' => null,
                'status' => 'ready',
                'method' => 'GET',
                'endpoint' => $baseUrl.'/api/v1/open/loker',
                'description' => 'Informasi lowongan kerja aktif & terverifikasi. Profil desa tersedia di /api/v1/open/desa dan FAQ di /api/v1/open/faq.',
                'privacy_note' => 'Kontak disamarkan otomatis; bebas data pribadi perangkat desa.',
                'sample_json' => json_encode([
                    'success' => true,
                    'meta' => ['source' => appProfile()->app_name ?: 'Kecamatan SAE', 'version' => '1.0'],
                    'data' => [[
                        'judul' => 'Admin Toko & Gudang',
                        'kategori' => 'Administrasi',
                        'lokasi' => 'Desa '.(appProfile()->sampleDesaNames(2)[1] ?? appProfile()->sampleDesaNames(1)[0] ?? 'Mekarjaya'),
                        'waktu_kerja' => 'Penuh Waktu',
                    ]],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            ],
            [
                'id' => 'partner-stats',
                'name' => 'Statistik Agregat Pelayanan & Pengaduan (SPBE)',
                'access' => 'token',
                'scope' => 'stats-read',
                'status' => 'ready',
                'method' => 'GET',
                'endpoint' => $baseUrl.'/api/v1/partner/statistik/pelayanan',
                'description' => 'Rekap jumlah layanan selesai, tren bulanan, dan kinerja per desa untuk Portal Kabupaten / SPLP. Tersedia juga /statistik/pengaduan & /statistik/umkm.',
                'privacy_note' => 'Hanya angka agregat. Tidak mengandung NIK, nama, atau nomor HP warga.',
                'sample_json' => json_encode([
                    'success' => true,
                    'meta' => ['source' => appProfile()->app_name ?: 'Kecamatan SAE', 'privacy' => 'Agregat Non-PII (UU PDP)', 'periode' => (string) date('Y')],
                    'data' => [
                        'ringkasan' => [
                            'total' => 148,
                            'selesai' => 141,
                            'diproses' => 5,
                            'tingkat_penyelesaian_persen' => 95.3,
                        ],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            ],
        ];
    }
}
