<?php

namespace App\Http\Controllers;

use App\Models\AppProfile;
use App\Services\ApplicationProfileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ApplicationProfileController extends Controller
{
    use \App\Traits\ImageOptimizer;

    protected $profileService;

    public function __construct(ApplicationProfileService $profileService)
    {
        $this->profileService = $profileService;
    }

    public function index()
    {
        $profile = $this->profileService->getProfile();

        return view('kecamatan.settings.profile', compact('profile'));
    }

    public function update(Request $request)
    {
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
            'whatsapp_service' => 'nullable|string|max:50',
            'is_ai_active' => 'nullable|boolean',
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
            'whatsapp_bot_menu' => 'nullable|array',
            'whatsapp_bot_menu.*.label' => 'nullable|string|max:100',
            'whatsapp_bot_menu.*.description' => 'nullable|string|max:255',
            'whatsapp_bot_menu.*.action' => 'nullable|string|max:100',
            'whatsapp_bot_menu.*.enabled' => 'nullable',
            'is_operator_notification_enabled' => 'nullable|in:0,1,on',
            'ai_provider' => 'nullable|string',
            'openai_api_key' => 'nullable|string',
            'google_api_key' => 'nullable|string',
            'anthropic_api_key' => 'nullable|string',
            'xai_api_key' => 'nullable|string',
            'deepseek_api_key' => 'nullable|string',
            'dashscope_api_key' => 'nullable|string',
            'zhipu_api_key' => 'nullable|string',
            'openrouter_api_key' => 'nullable|string',
            'alpha_vantage_api_key' => 'nullable|string',
            'is_branding_active' => 'nullable|in:0,1,on',
            'google_drive_json' => 'nullable|string',
            'google_drive_folder_id' => 'nullable|string|max:100',
            'is_backup_active' => 'nullable|in:0,1,on',
            'backup_frequency' => 'nullable|in:daily,weekly,monthly',
        ]);

        $profile = AppProfile::first() ?? new AppProfile;

        // Reverse isolation guard: prevent Bot AI keys from reusing the dedicated Document AI key
        $botKeyFields = [
            'openai_api_key',
            'google_api_key',
            'anthropic_api_key',
            'xai_api_key',
            'deepseek_api_key',
            'dashscope_api_key',
            'zhipu_api_key',
            'openrouter_api_key',
        ];
        $screeningService = app(\App\Services\DocumentScreeningService::class);
        foreach ($botKeyFields as $keyField) {
            if ($request->filled($keyField)) {
                try {
                    $screeningService->assertNotDocumentAiKey((string) $request->input($keyField), $profile);
                } catch (\RuntimeException $e) {
                    return redirect()->back()
                        ->withErrors([$keyField => $e->getMessage()])
                        ->withInput($request->except($botKeyFields));
                }
            }
        }

        $data = $request->only([
            'app_name',
            'region_name',
            'region_level',
            'tagline',
            'branding_image_path',
            'hero_image_alt',
            'hero_bg_opacity',
            'hero_bg_blur',
            'address',
            'phone',
            'whatsapp_complaint',
            'whatsapp_service',
            'is_ai_active',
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
            'is_operator_notification_enabled',
            'ai_provider',
            'openai_api_key',
            'google_api_key',
            'anthropic_api_key',
            'xai_api_key',
            'deepseek_api_key',
            'dashscope_api_key',
            'zhipu_api_key',
            'openrouter_api_key',
            'alpha_vantage_api_key',
            'is_branding_active',
            'google_drive_json',
            'google_drive_folder_id',
            'backup_frequency',
        ]);
        $data['hero_image_active'] = $request->has('hero_image_active') ? true : false;
        $data['is_branding_active'] = $request->has('is_branding_active') ? true : false;
        $data['is_menu_pengaduan_active'] = $request->has('is_menu_pengaduan_active') ? true : false;
        $data['is_menu_umkm_active'] = $request->has('is_menu_umkm_active') ? true : false;
        $data['is_menu_berita_active'] = $request->has('is_menu_berita_active') ? true : false;
        $data['is_menu_pelayanan_active'] = $request->has('is_menu_pelayanan_active') ? true : false;
        $data['is_menu_statistik_active'] = $request->has('is_menu_statistik_active') ? true : false;
        $data['is_operator_notification_enabled'] = $request->has('is_operator_notification_enabled') ? true : false;
        $data['is_backup_active'] = $request->has('is_backup_active') ? true : false;
        $data['updated_by'] = auth()->id();

        // Process whatsapp_bot_menu: normalize enabled field (checkbox only sends when checked)
        if ($request->has('whatsapp_bot_menu')) {
            $menuItems = $request->input('whatsapp_bot_menu', []);
            foreach ($menuItems as $i => $item) {
                $menuItems[$i]['enabled'] = ! empty($item['enabled']);
                $menuItems[$i]['number'] = (string) ($i + 1);
            }
            $data['whatsapp_bot_menu'] = $menuItems;
        }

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

        // Clean Google Drive JSON before filling
        if (isset($data['google_drive_json']) && ! empty($data['google_drive_json'])) {
            $jsonContent = $data['google_drive_json'];
            $decoded = json_decode($jsonContent, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $cleaned = str_replace(["\r", "\n"], ['', '\\n'], $jsonContent);
                $cleaned = str_replace('\\\\n', '\\n', $cleaned);
                $decoded = json_decode($cleaned, true);
            }
            if ($decoded && isset($decoded['private_key'])) {
                $data['google_drive_json'] = json_encode($decoded);
            }
        }

        $profile->fill($data);
        $profile->save();

        $this->profileService->clearCache();

        return redirect()->back()->with('success', 'Identitas aplikasi berhasil diperbarui.');
    }

    public function features()
    {
        $menus = \App\Models\Menu::orderBy('urutan')->get();

        return view('kecamatan.settings.features', compact('menus'));
    }

    public function toggleFeature(Request $request)
    {
        $request->validate([
            'kode_menu' => 'required|string|exists:menu,kode_menu',
            'is_active' => 'required|boolean',
        ]);

        $menu = \App\Models\Menu::where('kode_menu', $request->kode_menu)->first();
        $menu->is_active = $request->is_active;
        $menu->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Status fitur '.$menu->nama_menu.' berhasil diperbarui.',
        ]);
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
            app(\App\Services\DocumentScreeningService::class)->assertNotDocumentAiKey((string) $apiKey);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        try {
            if ($provider === 'gemini') {
                $apiKey = trim($apiKey);
                // Validate API key directly via /v1beta/models (~0.25s, unaffected by per-model 503 GPU spikes)
                $listResp = \Illuminate\Support\Facades\Http::timeout(10)
                    ->connectTimeout(5)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->get('https://generativelanguage.googleapis.com/v1beta/models?pageSize=20');

                if ($listResp->successful()) {
                    $available = collect($listResp->json('models', []))
                        ->pluck('name')
                        ->first(fn ($n) => str_contains((string) $n, 'flash')) ?? 'gemini-flash';

                    // Auto-save validated Gemini key so it takes effect immediately
                    if ($profile = \App\Models\AppProfile::first()) {
                        $profile->update([
                            'google_api_key' => $apiKey,
                            'ai_provider' => 'gemini',
                            'is_ai_active' => true,
                        ]);
                        app(\App\Services\ApplicationProfileService::class)->clearCache();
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
            } elseif ($provider === 'openai') {
                $response = \Illuminate\Support\Facades\Http::withHeaders(['Authorization' => "Bearer {$apiKey}"])
                    ->timeout(10)->post('https://api.openai.com/v1/chat/completions', [
                        'model' => 'gpt-3.5-turbo',
                        'messages' => [['role' => 'user', 'content' => 'Test']],
                    ]);
                if ($response->successful()) {
                    return response()->json(['success' => true]);
                }

                return response()->json(['success' => false, 'message' => 'Kunci OpenAI tidak valid.']);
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

                $response = \Illuminate\Support\Facades\Http::withHeaders(['Authorization' => "Bearer {$apiKey}"])
                    ->timeout(10)->post($baseUrl, [
                        'model' => $provider === 'deepseek' ? 'deepseek-chat' : 'grok-beta',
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

        return view('kecamatan.settings.pelayanan', compact('profile', 'hasDocumentAiKey', 'maskedDocumentAiKey'));
    }

    public function updatePelayananSettings(Request $request, \App\Services\DocumentScreeningService $screeningService)
    {
        $request->validate([
            'document_ai_provider' => 'required|in:none,gemini,openai,anthropic',
            'document_ai_key' => 'nullable|string|max:500',
            'clear_document_ai_key' => 'nullable|in:0,1,on',
            'is_document_ai_active' => 'nullable|in:0,1,on',
            'validation_sop_text' => 'nullable|string|max:5000',
            'document_ai_extra_modes' => 'nullable|string|max:4000',
        ]);

        $profile = AppProfile::first() ?? new AppProfile;

        $data = [
            'document_ai_provider' => $request->input('document_ai_provider'),
            'validation_sop_text' => $request->input('validation_sop_text'),
            'document_ai_extra_modes' => $request->input('document_ai_extra_modes'),
            'is_document_ai_active' => $request->has('is_document_ai_active'),
            'updated_by' => auth()->id(),
        ];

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

    public function testDocumentAiKey(Request $request, \App\Services\DocumentScreeningService $screeningService)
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
