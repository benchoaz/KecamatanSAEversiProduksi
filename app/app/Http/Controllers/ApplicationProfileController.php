<?php

namespace App\Http\Controllers;

use App\Models\AppProfile;
use App\Services\ApplicationProfileService;
use App\Services\DocumentScreeningService;
use App\Traits\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class ApplicationProfileController extends Controller
{
    use ImageOptimizer;

    protected $profileService;

    public function __construct(ApplicationProfileService $profileService)
    {
        $this->profileService = $profileService;
    }

    public function index()
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berwenang mengakses Pengaturan Profil Aplikasi.');

        $profile = $this->profileService->getProfile();

        $googleDriveClientEmail = null;
        if (! empty($profile->google_drive_json)) {
            $decoded = json_decode((string) $profile->google_drive_json, true);
            $googleDriveClientEmail = is_array($decoded) ? ($decoded['client_email'] ?? 'Tersimpan') : 'Tersimpan';
        }

        return view('kecamatan.settings.profile', compact('profile', 'googleDriveClientEmail'));
    }

    public function update(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berwenang mengubah Pengaturan Profil Aplikasi.');

        $request->validate([
            'app_name' => 'required|string|max:100',
            'region_name' => 'required|string|max:100',
            'region_level' => 'required|in:desa,kecamatan,kabupaten',
            'tagline' => 'nullable|string|max:200',
            'logo_path' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'branding_image_path' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120', // Up to 5MB
            'image_pariwisata' => 'nullable|image|mimes:jpeg,png,jpg|max:10240',
            'image_festival' => 'nullable|image|mimes:jpeg,png,jpg|max:10240',
            'hero_image_path' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:2048', // Limit 2MB, support JPG/JPEG/PNG/WebP
            'hero_image_alt' => 'nullable|string|max:100',
            'hero_image_active' => 'nullable|in:0,1,on',
            'hero_bg_path' => 'nullable|image|mimes:jpeg,png,jpg|max:3072', // Max 3MB for background
            'hero_bg_opacity' => 'nullable|integer|min:0|max:100',
            'hero_bg_blur' => 'nullable|integer|min:0|max:20',
            'is_menu_pengaduan_active' => 'nullable|in:0,1,on',
            'is_menu_umkm_active' => 'nullable|in:0,1,on',
            'is_menu_berita_active' => 'nullable|in:0,1,on',
            'is_menu_pelayanan_active' => 'nullable|in:0,1,on',
            'is_menu_statistik_active' => 'nullable|in:0,1,on',
            'address' => 'nullable|string|max:1000',
            'phone' => 'nullable|string|max:50',
            'whatsapp_complaint' => 'nullable|string|max:50',
            'whatsapp_complaint_backup' => 'nullable|string|max:120',
            'whatsapp_service' => 'nullable|string|max:50',
            'facebook_url' => 'nullable|url|max:255',
            'instagram_url' => 'nullable|url|max:255',
            'youtube_url' => 'nullable|url|max:255',
            'x_url' => 'nullable|url|max:255',
            'leader_name' => 'nullable|string|max:255',
            'leader_title' => 'nullable|string|max:255',
            'office_hours_mon_thu' => 'nullable|string|max:100',
            'office_hours_fri' => 'nullable|string|max:100',
            'map_latitude' => 'nullable|numeric|between:-90,90',
            'map_longitude' => 'nullable|numeric|between:-180,180',
            'public_url' => 'nullable|url|max:500',
            'is_operator_notification_enabled' => 'nullable|in:0,1,on',
            'is_branding_active' => 'nullable|in:0,1,on',
            'google_drive_json' => 'nullable|string',
            'clear_google_drive_json' => 'nullable|in:0,1,on',
            'google_drive_folder_id' => 'nullable|string|max:100',
            'is_backup_active' => 'nullable|in:0,1,on',
            'backup_frequency' => 'nullable|in:daily,weekly,monthly',
        ]);

        $profile = AppProfile::first() ?? new AppProfile;

        $data = $request->only([
            'app_name',
            'region_name',
            'region_level',
            'tagline',
            'hero_image_alt',
            'hero_bg_opacity',
            'hero_bg_blur',
            'address',
            'phone',
            'whatsapp_complaint',
            'whatsapp_complaint_backup',
            'whatsapp_service',
            'facebook_url',
            'instagram_url',
            'youtube_url',
            'x_url',
            'leader_name',
            'leader_title',
            'office_hours_mon_thu',
            'office_hours_fri',
            'map_latitude',
            'map_longitude',
            'public_url',
            'google_drive_folder_id',
            'backup_frequency',
        ]);
        $data['hero_bg_opacity'] = $data['hero_bg_opacity'] ?? $profile->hero_bg_opacity ?? 30;
        $data['hero_bg_blur'] = $data['hero_bg_blur'] ?? $profile->hero_bg_blur ?? 0;
        $data['backup_frequency'] = $data['backup_frequency'] ?? $profile->backup_frequency ?? 'daily';
        $data['hero_image_active'] = $request->has('hero_image_active');
        $data['is_branding_active'] = $request->has('is_branding_active');
        $data['is_menu_pengaduan_active'] = $request->has('is_menu_pengaduan_active');
        $data['is_menu_umkm_active'] = $request->has('is_menu_umkm_active');
        $data['is_menu_berita_active'] = $request->has('is_menu_berita_active');
        $data['is_menu_pelayanan_active'] = $request->has('is_menu_pelayanan_active');
        $data['is_menu_statistik_active'] = $request->has('is_menu_statistik_active');
        $data['is_operator_notification_enabled'] = $request->has('is_operator_notification_enabled');
        $data['is_backup_active'] = $request->has('is_backup_active');
        $data['updated_by'] = auth()->id();

        // Handle File Uploads
        $fileFields = [
            'logo_path' => 'logo_path',
            'branding_image_path' => 'branding_image_path',
            'image_pariwisata' => 'image_pariwisata',
            'image_festival' => 'image_festival',
            'hero_image_path' => 'hero_image_path',
            'hero_bg_path' => 'hero_bg_path',
        ];

        foreach ($fileFields as $requestKey => $dbColumn) {
            if ($request->hasFile($requestKey)) {
                // Delete old file if exists
                if ($profile->$dbColumn) {
                    Storage::disk('public')->delete($profile->$dbColumn);
                }

                $path = 'app';
                if ($requestKey === 'logo_path' || $requestKey === 'branding_image_path') {
                    $path = 'logos';
                } elseif ($requestKey === 'hero_image_path') {
                    $path = 'media';
                } elseif ($requestKey === 'hero_bg_path') {
                    $path = 'backgrounds';
                }

                $data[$dbColumn] = $this->optimizeAndStore($request->file($requestKey), $path);
            }
        }

        // Google Drive JSON: hanya update jika diisi baru atau eksplisit dihapus (cegah timpa kosong)
        if ($request->boolean('clear_google_drive_json')) {
            $data['google_drive_json'] = null;
        } elseif ($request->filled('google_drive_json')) {
            $jsonContent = trim((string) $request->input('google_drive_json'));
            $decoded = json_decode($jsonContent, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $cleaned = str_replace(["\r", "\n"], ['', '\\n'], $jsonContent);
                $cleaned = str_replace('\\\\n', '\\n', $cleaned);
                $decoded = json_decode($cleaned, true);
            }
            if (! is_array($decoded) || empty($decoded['private_key']) || empty($decoded['client_email'])) {
                return redirect()->back()
                    ->withErrors(['google_drive_json' => 'Format JSON Google Service Account tidak valid (wajib memuat client_email dan private_key).'])
                    ->withInput($request->except('google_drive_json'));
            }
            $data['google_drive_json'] = json_encode($decoded);
        }

        $profile->fill($data);
        $profile->save();

        $this->profileService->clearCache();

        return redirect()->back()->with('success', 'Identitas aplikasi berhasil diperbarui.');
    }

    public function testApiKey(Request $request)
    {
        $provider = $request->input('provider');
        $apiKey = $request->input('api_key');

        if (empty($apiKey)) {
            return response()->json(['success' => false, 'message' => 'API Key kosong.']);
        }

        // Reverse isolation guard: Bot AI test must not accept or persist the Document AI key
        try {
            app(DocumentScreeningService::class)->assertNotDocumentAiKey((string) $apiKey);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        try {
            if ($provider === 'gemini') {
                $apiKey = trim($apiKey);
                $profile = AppProfile::first();
                $customBaseUrl = trim((string) $request->input('gemini_api_base_url', ''));
                $baseUrl = $profile ? $profile->getGeminiBaseUrl() : 'https://generativelanguage.googleapis.com';

                if ($customBaseUrl !== '') {
                    $parsed = parse_url($customBaseUrl);
                    $host = strtolower((string) ($parsed['host'] ?? ''));
                    if (($parsed['scheme'] ?? '') !== 'https' || $host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
                        return response()->json(['success' => false, 'message' => 'Gemini Proxy URL harus menggunakan HTTPS publik (contoh: https://gemini-proxy.akun.workers.dev).'], 422);
                    }
                    $resolvedIp = gethostbyname($host);
                    if (filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                        return response()->json(['success' => false, 'message' => 'Host Gemini Proxy URL tidak diizinkan (IP privat/lokal).'], 422);
                    }
                    $baseUrl = rtrim($customBaseUrl, '/');
                }

                // Validate API key directly via /v1beta/models (~0.25s, unaffected by per-model 503 GPU spikes)
                $listResp = Http::timeout(10)
                    ->connectTimeout(5)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->get("{$baseUrl}/v1beta/models?pageSize=20");

                if ($listResp->successful()) {
                    $available = collect($listResp->json('models', []))
                        ->pluck('name')
                        ->first(fn ($n) => str_contains((string) $n, 'flash')) ?? 'gemini-flash';

                    // Auto-save validated Gemini key & optional proxy URL so it takes effect immediately
                    if ($profile) {
                        $updateData = [
                            'google_api_key' => $apiKey,
                            'ai_provider' => 'gemini',
                            'is_ai_active' => true,
                        ];
                        if ($request->has('gemini_api_base_url')) {
                            $updateData['gemini_api_base_url'] = $customBaseUrl !== '' ? rtrim($customBaseUrl, '/') : null;
                        }
                        $profile->update($updateData);
                        app(ApplicationProfileService::class)->clearCache();
                    }

                    return response()->json([
                        'success' => true,
                        'saved' => true,
                        'model' => str_replace('models/', '', $available),
                    ]);
                }

                $errMsg = $listResp->json('error.message');
                $lastMsg = $errMsg ? "({$listResp->status()}) {$errMsg}" : "HTTP {$listResp->status()}";

                return response()->json(['success' => false, 'message' => $lastMsg]);
            } elseif (in_array($provider, ['zai', 'zhipu'], true)) {
                $apiKey = trim($apiKey);
                $models = ['glm-4.5-flash', 'glm-4.7', 'glm-4.6', 'glm-4.5'];
                $lastMsg = 'Kunci Z.AI tidak valid.';

                foreach ($models as $model) {
                    $response = Http::withHeaders([
                        'Authorization' => "Bearer {$apiKey}",
                        'Accept-Language' => 'en-US,en',
                    ])->timeout(12)->post('https://api.z.ai/api/paas/v4/chat/completions', [
                        'model' => $model,
                        'messages' => [['role' => 'user', 'content' => 'Balas singkat: OK']],
                        'max_tokens' => 16,
                        'stream' => false,
                    ]);

                    if ($response->successful()) {
                        if ($profile = AppProfile::first()) {
                            $profile->update([
                                'zhipu_api_key' => $apiKey,
                                'is_ai_active' => true,
                            ]);
                            app(ApplicationProfileService::class)->clearCache();
                        }

                        return response()->json([
                            'success' => true,
                            'saved' => true,
                            'model' => $model,
                            'message' => "Koneksi Z.AI ({$model}) sukses dan otomatis disimpan sebagai cadangan/provider AI.",
                        ]);
                    }

                    $errMsg = $response->json('error.message') ?? $response->json('msg');
                    $lastMsg = $errMsg ? "({$response->status()}) {$errMsg}" : "HTTP {$response->status()} ({$model})";
                    if (in_array($response->status(), [401, 403], true)) {
                        break;
                    }
                }

                return response()->json(['success' => false, 'message' => $lastMsg]);
            } elseif ($provider === 'openai') {
                $apiKey = trim((string) $apiKey);
                $models = ['gpt-4o-mini', 'gpt-4.1-mini'];
                $lastMsg = 'Kunci OpenAI tidak valid.';

                foreach ($models as $model) {
                    $response = Http::withHeaders([
                        'Authorization' => "Bearer {$apiKey}",
                    ])
                        ->connectTimeout(5)
                        ->timeout(12)
                        ->withOptions(['force_ip_resolve' => 'v4'])
                        ->post('https://api.openai.com/v1/chat/completions', [
                            'model' => $model,
                            'messages' => [['role' => 'user', 'content' => 'OK']],
                            'max_tokens' => 8,
                        ]);

                    if ($response->successful()) {
                        if ($profile = AppProfile::first()) {
                            $profile->update([
                                'openai_api_key' => $apiKey,
                                'is_ai_active' => true,
                            ]);
                            app(ApplicationProfileService::class)->clearCache();
                        }

                        return response()->json([
                            'success' => true,
                            'saved' => true,
                            'model' => $model,
                            'message' => "Koneksi OpenAI ({$model}) sukses dan API Key berhasil disimpan.",
                        ]);
                    }

                    $errMsg = $response->json('error.message');
                    $lastMsg = $errMsg ? "({$response->status()}) {$errMsg}" : "HTTP {$response->status()} ({$model})";

                    // Do not retry other models on auth, permission, or quota errors
                    if (in_array($response->status(), [401, 403, 429], true)) {
                        break;
                    }
                }

                return response()->json(['success' => false, 'message' => $lastMsg]);
            }
            // For Deepseek, xAI, OpenRouter, DashScope
            else {
                $baseUrl = '';
                if ($provider === 'deepseek') {
                    $baseUrl = 'https://api.deepseek.com/chat/completions';
                } elseif ($provider === 'xai') {
                    $baseUrl = 'https://api.x.ai/v1/chat/completions';
                } elseif ($provider === 'openrouter') {
                    $baseUrl = 'https://openrouter.ai/api/v1/chat/completions';
                } elseif ($provider === 'dashscope') {
                    $baseUrl = 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions';
                }

                if (! $baseUrl) {
                    return response()->json(['success' => false, 'message' => 'Provider tidak valid.']);
                }

                $modelMap = [
                    'deepseek' => 'deepseek-chat',
                    'xai' => 'grok-beta',
                    'openrouter' => 'openrouter/free',
                    'dashscope' => 'qwen-turbo',
                ];

                $response = Http::withHeaders(['Authorization' => "Bearer {$apiKey}"])
                    ->timeout(10)->post($baseUrl, [
                        'model' => $modelMap[$provider] ?? 'gpt-3.5-turbo',
                        'messages' => [['role' => 'user', 'content' => 'Test']],
                    ]);
                if ($response->successful()) {
                    return response()->json(['success' => true]);
                }

                return response()->json(['success' => false, 'message' => "Kunci {$provider} tidak valid."]);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Gagal menghubungi server: '.$e->getMessage()]);
        }
    }

    public function pelayananSettings()
    {
        $profile = $this->profileService->getProfile();
        $rawKey = trim((string) ($profile->document_ai_key ?? ''));
        $hasDocumentAiKey = $rawKey !== '';
        $maskedDocumentAiKey = null;

        if ($hasDocumentAiKey) {
            $len = strlen($rawKey);
            if ($len <= 10) {
                $maskedDocumentAiKey = str_repeat('•', max(4, $len - 2)).substr($rawKey, -2);
            } else {
                $maskedDocumentAiKey = substr($rawKey, 0, 6).str_repeat('•', 8).substr($rawKey, -4);
            }
        }

        $rawConsensusKey = trim((string) ($profile->document_ai_consensus_key ?? ''));
        $hasConsensusKey = $rawConsensusKey !== '';
        $maskedConsensusKey = $hasConsensusKey
            ? (strlen($rawConsensusKey) <= 10
                ? str_repeat('•', max(4, strlen($rawConsensusKey) - 2)).substr($rawConsensusKey, -2)
                : substr($rawConsensusKey, 0, 6).str_repeat('•', 8).substr($rawConsensusKey, -4))
            : null;

        return view('kecamatan.settings.pelayanan', compact(
            'profile',
            'hasDocumentAiKey',
            'maskedDocumentAiKey',
            'hasConsensusKey',
            'maskedConsensusKey'
        ));
    }

    public function updatePelayananSettings(Request $request, DocumentScreeningService $screeningService)
    {
        $request->validate([
            'document_ai_provider' => 'required|in:none,gemini,openai,anthropic',
            'document_ai_key' => 'nullable|string|max:500',
            'clear_document_ai_key' => 'nullable|in:0,1,on',
            'is_document_ai_active' => 'nullable|in:0,1,on',
            'validation_sop_text' => 'nullable|string|max:5000',
            'document_ai_extra_modes' => 'nullable|string|max:4000',
            'document_ai_consensus_provider' => 'nullable|in:none,zai,groq,openrouter',
            'document_ai_consensus_key' => 'nullable|string|max:500',
            'clear_document_ai_consensus_key' => 'nullable|in:0,1,on',
        ]);

        $profile = AppProfile::first() ?? new AppProfile;

        $data = [
            'document_ai_provider' => $request->input('document_ai_provider'),
            'validation_sop_text' => $request->input('validation_sop_text'),
            'document_ai_extra_modes' => $request->input('document_ai_extra_modes'),
            'document_ai_consensus_provider' => $request->input('document_ai_consensus_provider', 'none'),
            'is_document_ai_active' => $request->has('is_document_ai_active'),
            'updated_by' => auth()->id(),
        ];

        $clearConsensusKey = $request->boolean('clear_document_ai_consensus_key');
        $newConsensusKey = trim((string) $request->input('document_ai_consensus_key', ''));
        if ($clearConsensusKey) {
            $data['document_ai_consensus_key'] = null;
            $data['document_ai_consensus_provider'] = 'none';
        } elseif ($newConsensusKey !== '') {
            try {
                $screeningService->assertKeyIsolated($newConsensusKey, $profile);
            } catch (\RuntimeException $e) {
                return redirect()->back()
                    ->withErrors(['document_ai_consensus_key' => $e->getMessage()])
                    ->withInput($request->except(['document_ai_key', 'document_ai_consensus_key']));
            }
            $data['document_ai_consensus_key'] = $newConsensusKey;
        }

        $clearKey = $request->boolean('clear_document_ai_key');
        $newKey = trim((string) $request->input('document_ai_key', ''));

        if ($clearKey) {
            $data['document_ai_key'] = null;
            $data['is_document_ai_active'] = false;
        } elseif ($newKey !== '') {
            try {
                $screeningService->assertKeyIsolated($newKey, $profile);
            } catch (\RuntimeException $e) {
                return redirect()->back()
                    ->withErrors(['document_ai_key' => $e->getMessage()])
                    ->withInput($request->except('document_ai_key'));
            }
            $data['document_ai_key'] = $newKey;
        }
        // When blank and clear checkbox is unchecked, existing document_ai_key is preserved untouched.

        if ($data['document_ai_provider'] === 'none') {
            $data['is_document_ai_active'] = false;
        }

        $profile->fill($data);
        $profile->save();

        $this->profileService->clearCache();

        return redirect()->back()->with('success', 'Pengaturan layanan publik & Pemeriksa Dokumen berhasil diperbarui.');
    }

    public function testDocumentAiKey(Request $request, DocumentScreeningService $screeningService)
    {
        $request->validate([
            'provider' => 'required|in:gemini,openai,anthropic',
            'api_key' => 'nullable|string|max:500',
        ]);

        $profile = AppProfile::first();
        $candidateKey = trim((string) $request->input('api_key', ''));

        if ($candidateKey === '') {
            $candidateKey = trim((string) ($profile?->document_ai_key ?? ''));
        }

        if ($candidateKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'Masukkan API Key khusus Pemeriksa Dokumen atau simpan terlebih dahulu.',
            ], 422);
        }

        $result = $screeningService->testConnection((string) $request->input('provider'), $candidateKey);

        return response()->json($result, $result['success'] ? 200 : 422);
    }
}
