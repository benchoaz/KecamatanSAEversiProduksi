<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\AiCommandLog;
use App\Models\AiGlobalMemory;
use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\BmkgAlertLog;
use App\Models\User;
use App\Models\WaBroadcastDelivery;
use App\Models\WaBroadcastGroup;
use App\Models\WahaN8nSetting;
use App\Services\ApplicationProfileService;
use App\Services\DocumentScreeningService;
use App\Services\ProbolinggoOfficialsService;
use App\Services\UmkmMarketingAiService;
use App\Services\WeatherBroadcastService;
use App\Services\WeatherService;
use App\Services\WhatsApp\Providers\GowaProvider;
use App\Services\WhatsApp\TrustedMemoryService;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

class BotSettingsController extends Controller
{
    // ──────────────────────────────────────────────────────────────────────────
    // Bot Number / Enable-Disable (halaman utama — tidak berubah)
    // ──────────────────────────────────────────────────────────────────────────

    public function index(WeatherService $weatherService)
    {
        $settings = WahaN8nSetting::getSettings() ?? new WahaN8nSetting;
        $providers = WhatsAppManager::supportedProviders();
        $broadcastGroups = WaBroadcastGroup::orderBy('group_name')->get();
        $recentAlertLogs = BmkgAlertLog::latest()->limit(5)->get();
        $recentDeliveries = WaBroadcastDelivery::with('group')->latest()->limit(5)->get();
        $targetRegion = $weatherService->getTargetRegionContext();

        $adm4Presets = [
            '35.13.13.2001' => 'Bago',
            '35.13.13.2002' => 'Kecik',
            '35.13.13.2003' => 'Alasnyiur',
            '35.13.13.2004' => 'Sindetlami',
            '35.13.13.2005' => 'Jambangan',
            '35.13.13.2006' => 'Klampokan',
            '35.13.13.2007' => 'Matekan',
            '35.13.13.2008' => 'Krampilan',
            '35.13.13.2009' => 'Besukagung',
            '35.13.13.2010' => 'Besukkidul',
            '35.13.13.2011' => 'Sumurdalam',
            '35.13.13.2012' => 'Sindetanyar',
            '35.13.13.2013' => 'Randujalak',
            '35.13.13.2014' => 'Alastengah',
            '35.13.13.2015' => 'Alaskandang',
            '35.13.13.2016' => 'Alassumurlor',
            '35.13.13.2017' => 'Sumberan',
        ];

        return view('kecamatan.settings.bot', compact(
            'settings',
            'providers',
            'broadcastGroups',
            'recentAlertLogs',
            'recentDeliveries',
            'targetRegion',
            'adm4Presets'
        ));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'bot_number' => 'nullable|string|max:20',
            'bot_enabled' => 'nullable|boolean',
            'public_url' => 'nullable|string|max:500', // Relax from 'url' to allow ports/internal links
            'whatsapp_bot_menu' => 'nullable|array',
            'whatsapp_bot_menu.*.label' => 'nullable|string|max:100',
            'whatsapp_bot_menu.*.description' => 'nullable|string|max:255',
            'whatsapp_bot_menu.*.action' => 'nullable|string|max:100',
            'whatsapp_bot_menu.*.enabled' => 'nullable',
            'operator_number' => 'nullable|string|max:20',
            'is_operator_notification_enabled' => 'nullable|boolean',
            'broadcast_group_ids' => 'nullable|string',
            'manual_group_jids' => 'nullable|string|max:1000',
            'wa_groups' => 'nullable|array',
            'wa_groups.*.group_jid' => 'nullable|string|max:120',
            'wa_groups.*.group_name' => 'nullable|string|max:180',
            'wa_groups.*.category' => 'nullable|in:trantibum,desa,internal,warga',
            'wa_groups.*.participant_count' => 'nullable|integer|min:0',
            'wa_groups.*.is_active' => 'nullable',
            'is_weather_alert_enabled' => 'nullable|boolean',
            'weather_alert_scope' => 'nullable|in:kecamatan,kabupaten',
            'weather_alert_min_severity' => 'nullable|in:Moderate,Severe,Extreme',
            'weather_alert_daily_limit' => 'nullable|integer|min:1|max:20',
            'is_earthquake_alert_enabled' => 'nullable|boolean',
            'earthquake_min_magnitude' => 'nullable|numeric|min:2|max:9.5',
            'earthquake_max_distance_km' => 'nullable|integer|min:50|max:2000',
            'bmkg_adm4_code' => 'nullable|string|max:20',
        ]);

        $validated['bot_enabled'] = $request->has('bot_enabled') ? true : false;
        $validated['is_operator_notification_enabled'] = $request->has('is_operator_notification_enabled') ? true : false;

        if (! empty($validated['bot_number'])) {
            $phone = preg_replace('/[^0-9]/', '', $validated['bot_number']);
            if (str_starts_with($phone, '0')) {
                $phone = '62'.substr($phone, 1);
            } elseif (! str_starts_with($phone, '62')) {
                $phone = '62'.$phone;
            }
            $validated['bot_number'] = $phone;
        }

        if (! empty($validated['operator_number'])) {
            $phone = preg_replace('/[^0-9]/', '', $validated['operator_number']);
            if (str_starts_with($phone, '0')) {
                $phone = '62'.substr($phone, 1);
            } elseif (! str_starts_with($phone, '62')) {
                $phone = '62'.$phone;
            }
            $validated['operator_number'] = $phone;
        }

        // Sync WhatsApp broadcast groups from checkboxes & optional manual JIDs
        $activeJids = [];
        if ($request->has('wa_groups_present') || $request->has('wa_groups')) {
            $submittedGroups = $request->input('wa_groups', []);
            foreach ($submittedGroups as $row) {
                $jid = trim((string) ($row['group_jid'] ?? ''));
                if ($jid === '' || ! str_ends_with(strtolower($jid), '@g.us')) {
                    continue;
                }
                $isActive = ! empty($row['is_active']);
                $name = trim((string) ($row['group_name'] ?? $jid));
                $category = in_array($row['category'] ?? '', ['trantibum', 'desa', 'internal', 'warga'], true)
                    ? $row['category']
                    : 'trantibum';
                $pCount = isset($row['participant_count']) && $row['participant_count'] !== ''
                    ? (int) $row['participant_count']
                    : null;

                WaBroadcastGroup::updateOrCreate(
                    ['group_jid' => $jid],
                    [
                        'group_name' => $name !== '' ? $name : $jid,
                        'category' => $category,
                        'participant_count' => $pCount,
                        'is_active' => $isActive,
                    ]
                );

                if ($isActive) {
                    $activeJids[] = $jid;
                }
            }
        }

        // Handle optional manual JIDs added by admin (fallback)
        if (! empty($validated['manual_group_jids'])) {
            $manualParts = array_filter(array_map('trim', explode(',', $validated['manual_group_jids'])));
            foreach ($manualParts as $jid) {
                if (! str_ends_with(strtolower($jid), '@g.us')) {
                    continue;
                }
                WaBroadcastGroup::firstOrCreate(
                    ['group_jid' => $jid],
                    [
                        'group_name' => $jid,
                        'category' => 'trantibum',
                        'is_active' => true,
                    ]
                );
                if (! in_array($jid, $activeJids, true)) {
                    $activeJids[] = $jid;
                }
            }
        }

        // If structured groups weren't submitted, keep existing active JIDs in sync
        if (! $request->has('wa_groups_present') && ! $request->has('wa_groups') && empty($validated['manual_group_jids'])) {
            $activeJids = WaBroadcastGroup::where('is_active', true)->pluck('group_jid')->all();
            if (empty($activeJids) && ! empty($validated['broadcast_group_ids'])) {
                $activeJids = array_values(array_filter(
                    array_map('trim', explode(',', $validated['broadcast_group_ids'])),
                    fn ($id) => str_ends_with(strtolower($id), '@g.us')
                ));
            }
        }

        $broadcastGroupCsv = ! empty($activeJids) ? implode(', ', array_unique($activeJids)) : null;

        $weatherScope = $validated['weather_alert_scope'] ?? 'kecamatan';
        $weatherMinSeverity = $validated['weather_alert_min_severity'] ?? 'Moderate';
        $weatherDailyLimit = (int) ($validated['weather_alert_daily_limit'] ?? 6);
        $eqEnabled = $request->has('is_earthquake_alert_enabled');
        $eqMinMag = (float) ($validated['earthquake_min_magnitude'] ?? 5.0);
        $eqMaxDist = (int) ($validated['earthquake_max_distance_km'] ?? 300);

        $settings = WahaN8nSetting::first();
        if ($settings) {
            $settings->update([
                'bot_number' => $validated['bot_number'] ?? null,
                'operator_number' => $validated['operator_number'] ?? null,
                'is_operator_notification_enabled' => $validated['is_operator_notification_enabled'],
                'broadcast_group_ids' => $broadcastGroupCsv,
                'is_weather_alert_enabled' => $request->has('is_weather_alert_enabled'),
                'weather_alert_scope' => $weatherScope,
                'weather_alert_min_severity' => $weatherMinSeverity,
                'weather_alert_daily_limit' => $weatherDailyLimit,
                'is_earthquake_alert_enabled' => $eqEnabled,
                'earthquake_min_magnitude' => $eqMinMag,
                'earthquake_max_distance_km' => $eqMaxDist,
                'bot_enabled' => $validated['bot_enabled'],
            ]);
        } else {
            WahaN8nSetting::create([
                'bot_number' => $validated['bot_number'] ?? null,
                'operator_number' => $validated['operator_number'] ?? null,
                'is_operator_notification_enabled' => $validated['is_operator_notification_enabled'],
                'broadcast_group_ids' => $broadcastGroupCsv,
                'is_weather_alert_enabled' => $request->has('is_weather_alert_enabled'),
                'weather_alert_scope' => $weatherScope,
                'weather_alert_min_severity' => $weatherMinSeverity,
                'weather_alert_daily_limit' => $weatherDailyLimit,
                'is_earthquake_alert_enabled' => $eqEnabled,
                'earthquake_min_magnitude' => $eqMinMag,
                'earthquake_max_distance_km' => $eqMaxDist,
                'bot_enabled' => $validated['bot_enabled'],
            ]);
        }

        // Save bot number, URL, and menu to AppProfile
        $profileData = [];

        if (! empty($validated['bot_number'])) {
            $profileData['whatsapp_bot_number'] = $validated['bot_number'];
        }

        $profileData['public_url'] = $validated['public_url'] ?? null;
        $profileData['bmkg_adm4_code'] = $validated['bmkg_adm4_code'] ?? '35.13.13.2012';

        // Save AI Settings to Profile
        if ($request->has('ai_provider')) {
            $botKeyFields = [
                'google_api_key',
                'openai_api_key',
                'anthropic_api_key',
                'deepseek_api_key',
                'xai_api_key',
                'openrouter_api_key',
                'dashscope_api_key',
                'zhipu_api_key',
            ];
            $existingProfile = AppProfile::first();
            $screeningService = app(DocumentScreeningService::class);
            $umkmAiService = app(UmkmMarketingAiService::class);
            foreach ($botKeyFields as $keyField) {
                if ($request->filled($keyField)) {
                    try {
                        $screeningService->assertNotDocumentAiKey((string) $request->input($keyField), $existingProfile);
                        $umkmAiService->assertNotUmkmAiKey((string) $request->input($keyField), $existingProfile);
                    } catch (\RuntimeException $e) {
                        return redirect()->back()
                            ->withErrors([$keyField => $e->getMessage()])
                            ->withInput($request->except($botKeyFields));
                    }
                }
            }

            $profileData['ai_provider'] = $request->input('ai_provider');
            if ($request->has('gemini_api_base_url')) {
                $rawProxy = trim((string) $request->input('gemini_api_base_url', ''));
                if ($rawProxy === '') {
                    $profileData['gemini_api_base_url'] = null;
                } elseif (preg_match('#^https://[a-z0-9.-]+(?::\d+)?(?:/[^\s]*)?$#i', $rawProxy)) {
                    $profileData['gemini_api_base_url'] = rtrim($rawProxy, '/');
                }
            }
            foreach ($botKeyFields as $keyField) {
                if ($request->filled($keyField)) {
                    $profileData[$keyField] = $request->input($keyField);
                }
            }
            $profileData['is_ai_active'] = $request->has('is_ai_active');
            $profileData['is_web_chat_active'] = $request->has('is_web_chat_active');
            $profileData['ai_bot_name'] = $request->input('ai_bot_name');
            $profileData['ai_bot_instruction'] = $request->input('ai_bot_instruction');
            Cache::forget('whatsapp_ai_knowledge_blocks_v2');
        }

        if ($request->has('whatsapp_bot_menu')) {
            $menuItems = $request->input('whatsapp_bot_menu', []);
            foreach ($menuItems as $i => $item) {
                $menuItems[$i]['enabled'] = ! empty($item['enabled']);
                $menuItems[$i]['number'] = (string) ($i + 1);

                // Decode children if they are sent as a JSON string
                if (isset($item['children']) && is_string($item['children'])) {
                    $decoded = json_decode($item['children'], true);
                    $menuItems[$i]['children'] = is_array($decoded) ? $decoded : [];
                }
            }
            $profileData['whatsapp_bot_menu'] = $menuItems;
        }

        $existingAdm4 = AppProfile::first()?->bmkg_adm4_code;
        if (! empty($profileData)) {
            $profile = AppProfile::first();
            if ($profile) {
                // Using model update instead of query update to ensure Eloquent casts are triggered
                $profile->update($profileData);
            }

            // Clear cache using the service to ensure consistency
            app(ApplicationProfileService::class)->clearCache();
            if ($existingAdm4 !== ($profileData['bmkg_adm4_code'] ?? $existingAdm4)) {
                app(WeatherService::class)->clearCache($existingAdm4);
                app(WeatherService::class)->clearCache($profileData['bmkg_adm4_code'] ?? null);
            }
        }

        Cache::forget('bmkg_active_alert_summary');
        WahaN8nSetting::clearCache();

        return redirect()
            ->route('kecamatan.settings.bot.index')
            ->with('success', 'Pengaturan bot berhasil disimpan.');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Provider Settings
    // ──────────────────────────────────────────────────────────────────────────

    public function providerSettings()
    {
        $settings = WahaN8nSetting::getSettings() ?? new WahaN8nSetting;
        $providers = WhatsAppManager::supportedProviders();

        return view('kecamatan.settings.whatsapp-provider', compact('settings', 'providers'));
    }

    public function updateProvider(Request $request)
    {
        $validated = $request->validate([
            'active_provider' => 'required|in:gowa,fonnte,ultramsg,generic_http',

            // GOWA / gateway URL fields
            'waha_api_url' => 'nullable|url|max:255',
            'waha_api_key' => 'nullable|string|max:255',
            'waha_session_name' => 'nullable|string|max:100',

            // Fonnte
            'fonnte_token' => 'nullable|string|max:255',
            'fonnte_device' => 'nullable|string|max:100',

            // UltraMsg
            'ultramsg_instance_id' => 'nullable|string|max:100',
            'ultramsg_token' => 'nullable|string|max:255',

            // Generic HTTP
            'generic_http_url' => 'nullable|url|max:500',
            'generic_http_headers_raw' => 'nullable|string',   // JSON textarea input
            'generic_http_phone_field' => 'nullable|string|max:100',
            'generic_http_message_field' => 'nullable|string|max:100',
            'generic_http_extra_raw' => 'nullable|string',   // JSON textarea input
        ]);

        // Parse JSON textarea fields
        $headers = [];
        if (! empty($validated['generic_http_headers_raw'])) {
            $decoded = json_decode($validated['generic_http_headers_raw'], true);
            $headers = is_array($decoded) ? $decoded : [];
        }

        $extraBody = [];
        if (! empty($validated['generic_http_extra_raw'])) {
            $decoded = json_decode($validated['generic_http_extra_raw'], true);
            $extraBody = is_array($decoded) ? $decoded : [];
        }

        $data = [
            'active_provider' => $validated['active_provider'],
            'waha_api_url' => $validated['waha_api_url'] ?? null,
            'waha_api_key' => $validated['waha_api_key'] ?? null,
            'waha_session_name' => $validated['waha_session_name'] ?? 'default',
            'fonnte_token' => $validated['fonnte_token'] ?? null,
            'fonnte_device' => $validated['fonnte_device'] ?? null,
            'ultramsg_instance_id' => $validated['ultramsg_instance_id'] ?? null,
            'ultramsg_token' => $validated['ultramsg_token'] ?? null,
            'generic_http_url' => $validated['generic_http_url'] ?? null,
            'generic_http_headers' => $headers,
            'generic_http_phone_field' => $validated['generic_http_phone_field'] ?? 'target',
            'generic_http_message_field' => $validated['generic_http_message_field'] ?? 'message',
            'generic_http_extra_body' => $extraBody,
        ];

        $settings = WahaN8nSetting::first();
        if ($settings) {
            $settings->update($data);
        } else {
            WahaN8nSetting::create($data);
        }

        WahaN8nSetting::clearCache();

        return redirect()
            ->route('kecamatan.settings.bot.provider')
            ->with('success', 'Konfigurasi provider WhatsApp berhasil disimpan.');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test Connection (AJAX)
    // ──────────────────────────────────────────────────────────────────────────

    public function testProvider(Request $request)
    {
        $request->validate([
            'provider' => 'required|in:gowa,fonnte,ultramsg,generic_http',
        ]);

        $settings = WahaN8nSetting::getSettings();
        $provider = WhatsAppManager::make($request->provider, $settings);
        $result = $provider->checkConnection();

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'status' => $result['status'] ?? 'unknown',
            'provider_name' => $provider->getName(),
            'data' => $result['data'] ?? null,
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Sync / Clear Memory (AI Refresh)
    // ──────────────────────────────────────────────────────────────────────────

    public function syncMemory(Request $request)
    {
        // 1. Clear Laravel Application & AI Knowledge Cache
        app(ApplicationProfileService::class)->clearCache();
        WahaN8nSetting::clearCache();
        Cache::forget('ai_context_data');
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');
        Cache::forget('whatsapp_ai_knowledge');

        // 2. Sync latest Kabupaten Probolinggo officials from https://probolinggokab.go.id
        $pejabatInfo = '';
        try {
            $syncRes = app(ProbolinggoOfficialsService::class)->sync();
            $pejabatInfo = " Daftar {$syncRes['count']} pejabat Pemkab Probolinggo (update {$syncRes['last_updated']}) tersinkron.";
        } catch (\Throwable $e) {
            $pejabatInfo = ' (Catatan: gagal cek pembaruan probolinggokab.go.id, tetap memakai data lokal terakhir).';
        }

        // 3. Optional legacy n8n webhook notify if configured
        $settings = WahaN8nSetting::getSettings();
        $webhookUrl = $settings?->n8n_webhook_url;

        $n8nStatus = 'not_configured';
        if ($webhookUrl) {
            try {
                $response = Http::timeout(5)->post($webhookUrl, [
                    'type' => 'clear_memory',
                    'action' => 'sync_context',
                    'source' => 'admin_dashboard',
                    'timestamp' => now()->toIso8601String(),
                ]);
                $n8nStatus = $response->successful() ? 'success' : 'failed';
            } catch (\Exception $e) {
                $n8nStatus = 'error: '.$e->getMessage();
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Memori & pengetahuan AI berhasil disegarkan.'.$pejabatInfo,
            'n8n_status' => $n8nStatus,
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Trusted Numbers & Global AI Memory Management
    // ──────────────────────────────────────────────────────────────────────────

    public function trustedMemoryIndex(Request $request)
    {
        $statusFilter = $request->query('status', 'active');
        $memoryQuery = AiGlobalMemory::with(['trustedNumber', 'creator', 'supersedes'])
            ->orderByDesc('priority')
            ->orderByDesc('updated_at');

        if ($statusFilter === 'active') {
            $memoryQuery->activeNow();
        } elseif ($statusFilter !== 'all') {
            $memoryQuery->where('status', $statusFilter);
        }

        $memories = $memoryQuery->paginate(20)->withQueryString();
        $trustedNumbers = AiTrustedNumber::with(['user'])
            ->withCount('memories')
            ->orderByDesc('is_active')
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        $users = User::whereRaw('LOWER(COALESCE(status, ?)) = ?', ['aktif', 'aktif'])
            ->orderBy('nama_lengkap')
            ->get(['id', 'nama_lengkap', 'username']);
        $allScopes = AiTrustedNumber::ALL_SCOPES;
        $profile = appProfile();

        $commandLogs = AiCommandLog::with('trustedNumber')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $metrics = [
            'trusted_active' => AiTrustedNumber::where('is_active', true)->count(),
            'memories_active' => AiGlobalMemory::activeNow()->count(),
            'memories_pending' => AiGlobalMemory::where('status', AiGlobalMemory::STATUS_PENDING)->count(),
            'memories_archived' => AiGlobalMemory::where('status', AiGlobalMemory::STATUS_ARCHIVED)->count(),
            'commands_7d' => AiCommandLog::where('created_at', '>=', now()->subDays(7))->count(),
        ];

        return view('kecamatan.settings.bot-trusted-memory', compact(
            'memories',
            'trustedNumbers',
            'commandLogs',
            'metrics',
            'statusFilter',
            'users',
            'allScopes',
            'profile'
        ));
    }

    public function updateAiManagerSchedule(Request $request)
    {
        $validated = $request->validate([
            'office_hours_mon_thu' => 'required|string|max:60',
            'office_hours_fri' => 'required|string|max:60',
            'wa_morning_digest_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'wa_manager_enabled' => 'nullable|boolean',
            'wa_quiet_hours_enabled' => 'nullable|boolean',
            'wa_closing_digest_enabled' => 'nullable|boolean',
        ]);

        $profile = AppProfile::first() ?? new AppProfile;
        $profile->fill([
            'office_hours_mon_thu' => trim($validated['office_hours_mon_thu']),
            'office_hours_fri' => trim($validated['office_hours_fri']),
            'wa_morning_digest_time' => $validated['wa_morning_digest_time'],
            'wa_manager_enabled' => $request->boolean('wa_manager_enabled'),
            'wa_quiet_hours_enabled' => $request->boolean('wa_quiet_hours_enabled'),
            'wa_closing_digest_enabled' => $request->boolean('wa_closing_digest_enabled'),
        ]);
        $profile->save();

        Cache::forget('app_profile_global');

        return redirect()->route('kecamatan.settings.bot.trusted-memory.index')
            ->with('success', 'Pengaturan jadwal & jam kerja AI Asisten Manager berhasil disimpan.');
    }

    public function storeTrustedNumber(Request $request)
    {
        $validated = $request->validate([
            'phone_number' => 'required|string|max:25',
            'lid_identifier' => 'nullable|string|max:64',
            'telegram_chat_id' => 'nullable|string|max:32',
            'user_id' => 'nullable|exists:users,id',
            'name' => 'required|string|max:120',
            'position' => 'nullable|string|max:120',
            'role' => 'required|in:super_admin,editor,contributor',
            'scopes' => 'nullable|array',
            'scopes.*' => 'string|in:'.implode(',', AiTrustedNumber::ALL_SCOPES),
            'pin' => 'nullable|digits_between:4,6',
            'on_duty' => 'nullable|boolean',
            'can_create_news' => 'nullable|boolean',
            'can_auto_publish_news' => 'nullable|boolean',
        ]);

        $normalized = AiTrustedNumber::normalizePhone($validated['phone_number']);
        if (strlen($normalized) < 10) {
            return redirect()->back()->withErrors(['phone_number' => 'Format nomor WhatsApp tidak valid.'])->withInput();
        }

        if (AiTrustedNumber::where('phone_number', $normalized)->exists()) {
            return redirect()->back()->withErrors(['phone_number' => 'Nomor WhatsApp tersebut sudah terdaftar sebagai nomor khusus.'])->withInput();
        }

        $scopes = ! empty($validated['scopes']) ? array_values(array_unique($validated['scopes'])) : null;

        AiTrustedNumber::create([
            'user_id' => $validated['user_id'] ?? null,
            'phone_number' => $normalized,
            'lid_identifier' => ! empty($validated['lid_identifier']) ? preg_replace('/[^0-9]/', '', $validated['lid_identifier']) : null,
            'telegram_chat_id' => ! empty($validated['telegram_chat_id']) ? trim($validated['telegram_chat_id']) : null,
            'name' => trim($validated['name']),
            'position' => ! empty($validated['position']) ? trim($validated['position']) : null,
            'role' => $validated['role'],
            'scopes' => $scopes,
            'pin_hash' => ! empty($validated['pin']) ? Hash::make($validated['pin']) : null,
            'is_active' => true,
            'on_duty' => $request->boolean('on_duty', true),
            'can_create_news' => $request->boolean('can_create_news', true),
            'can_auto_publish_news' => $request->boolean('can_auto_publish_news', $validated['role'] !== 'contributor'),
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('kecamatan.settings.bot.trusted-memory.index')
            ->with('success', 'Nomor khusus berhasil ditambahkan.');
    }

    public function updateTrustedNumber(Request $request, $id)
    {
        $trusted = AiTrustedNumber::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'position' => 'nullable|string|max:120',
            'role' => 'required|in:super_admin,editor,contributor',
            'user_id' => 'nullable|exists:users,id',
            'lid_identifier' => 'nullable|string|max:64',
            'telegram_chat_id' => 'nullable|string|max:32',
            'scopes' => 'nullable|array',
            'scopes.*' => 'string|in:'.implode(',', AiTrustedNumber::ALL_SCOPES),
            'is_active' => 'nullable|boolean',
            'on_duty' => 'nullable|boolean',
            'can_create_news' => 'nullable|boolean',
            'can_auto_publish_news' => 'nullable|boolean',
            'pin' => 'nullable|digits_between:4,6',
            'clear_pin' => 'nullable|boolean',
        ]);

        $data = [
            'name' => trim($validated['name']),
            'position' => ! empty($validated['position']) ? trim($validated['position']) : null,
            'role' => $validated['role'],
            'lid_identifier' => ! empty($validated['lid_identifier']) ? preg_replace('/[^0-9]/', '', $validated['lid_identifier']) : null,
            'is_active' => $request->has('is_active'),
            'on_duty' => $request->has('on_duty_present') ? $request->boolean('on_duty') : (bool) ($trusted->on_duty ?? true),
            'can_create_news' => $request->boolean('can_create_news', (bool) $trusted->can_create_news),
            'can_auto_publish_news' => $request->boolean('can_auto_publish_news', (bool) $trusted->can_auto_publish_news),
        ];

        if ($request->has('user_id')) {
            $data['user_id'] = $validated['user_id'] ?? null;
        }
        if ($request->has('telegram_chat_id')) {
            $data['telegram_chat_id'] = ! empty($validated['telegram_chat_id']) ? trim($validated['telegram_chat_id']) : null;
        }
        if ($request->has('scopes_present') || $request->has('scopes')) {
            $data['scopes'] = ! empty($validated['scopes']) ? array_values(array_unique($validated['scopes'])) : null;
        }

        if ($request->boolean('clear_pin')) {
            $data['pin_hash'] = null;
        } elseif (! empty($validated['pin'])) {
            $data['pin_hash'] = Hash::make($validated['pin']);
        }

        $trusted->update($data);

        return redirect()->route('kecamatan.settings.bot.trusted-memory.index')
            ->with('success', 'Data nomor khusus "'.$trusted->name.'" berhasil diperbarui.');
    }

    public function destroyTrustedNumber($id)
    {
        $trusted = AiTrustedNumber::findOrFail($id);
        $name = $trusted->name;
        $trusted->delete();

        return redirect()->route('kecamatan.settings.bot.trusted-memory.index')
            ->with('success', 'Nomor khusus "'.$name.'" berhasil dihapus.');
    }

    public function storeGlobalMemory(Request $request, TrustedMemoryService $memoryService)
    {
        $validated = $request->validate([
            'category' => 'required|in:pengumuman,layanan,jadwal,kegiatan,kebijakan,pejabat,instruksi_ai',
            'topic_key' => 'nullable|string|max:100',
            'title' => 'nullable|string|max:180',
            'content' => 'required|string|max:1000',
            'priority' => 'nullable|integer|min:1|max:10',
            'duration' => 'required|in:1h,3h,7h,30h,permanen',
        ]);

        $dur = $memoryService->parseDurationToken($validated['duration']);
        $memory = $memoryService->saveMemory([
            'category' => $validated['category'],
            'topic_key' => $validated['topic_key'] ?? '',
            'title' => $validated['title'] ?? '',
            'content' => $validated['content'],
            'priority' => $validated['priority'] ?? 6,
            'is_permanent' => $dur['is_permanent'],
            'expires_at' => $dur['expires_at']?->toIso8601String(),
            'status' => AiGlobalMemory::STATUS_ACTIVE,
        ], null, auth()->id());

        return redirect()->route('kecamatan.settings.bot.trusted-memory.index')
            ->with('success', "Memori {$memory->code} berhasil disimpan dan langsung aktif di otak AI.");
    }

    public function approveGlobalMemory($id, TrustedMemoryService $memoryService)
    {
        $memory = AiGlobalMemory::findOrFail($id);
        $approver = auth()->user()->nama_lengkap ?? auth()->user()->username ?? 'Admin';
        $memoryService->approveMemory($memory, $approver);

        return redirect()->back()->with('success', "Usulan {$memory->code} berhasil disetujui dan langsung aktif di AI.");
    }

    public function extendGlobalMemory(Request $request, $id, TrustedMemoryService $memoryService)
    {
        $memory = AiGlobalMemory::findOrFail($id);
        $request->validate(['duration' => 'required|in:3h,7h,30h,permanen']);
        $dur = $memoryService->parseDurationToken((string) $request->input('duration'));
        $memoryService->extendMemory($memory, $dur['expires_at'], $dur['is_permanent']);

        return redirect()->back()->with('success', "Masa berlaku {$memory->code} berhasil diperbarui.");
    }

    public function updateGlobalMemory(Request $request, $id, TrustedMemoryService $memoryService)
    {
        $memory = AiGlobalMemory::findOrFail($id);

        $validated = $request->validate([
            'content' => 'required|string|max:1000',
            'category' => 'nullable|in:pengumuman,layanan,jadwal,kegiatan,kebijakan,pejabat,instruksi_ai',
            'priority' => 'nullable|integer|min:1|max:10',
            'duration' => 'nullable|in:keep,1h,3h,7h,30h,permanen',
        ]);

        $memoryService->editMemory($memory, $validated);

        return redirect()->back()->with('success', "Memori {$memory->code} berhasil diperbarui".($memory->status === AiGlobalMemory::STATUS_ACTIVE ? ' dan langsung berlaku di AI.' : ' (masih nonaktif, klik Aktifkan untuk memakainya).'));
    }

    public function destroyGlobalMemory($id, TrustedMemoryService $memoryService)
    {
        $memory = AiGlobalMemory::findOrFail($id);
        $code = $memory->code;

        try {
            $memoryService->deleteMemory($memory);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['content' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', "Memori {$code} dihapus permanen.");
    }

    public function purgeExpiredGlobalMemories(TrustedMemoryService $memoryService)
    {
        $count = $memoryService->purgeExpiredMemories();

        return redirect()->back()->with('success', $count > 0
            ? "{$count} memori kedaluwarsa dihapus permanen."
            : 'Tidak ada memori kedaluwarsa untuk dihapus.');
    }

    public function activateGlobalMemory($id, TrustedMemoryService $memoryService)
    {
        $memory = AiGlobalMemory::findOrFail($id);
        $approver = auth()->user()->nama_lengkap ?? auth()->user()->username ?? 'Admin';
        $memoryService->activateMemory($memory, $approver);

        return redirect()->back()->with('success', "Memori {$memory->code} berhasil diaktifkan kembali dan langsung digunakan AI.");
    }

    public function archiveGlobalMemory($id, TrustedMemoryService $memoryService)
    {
        $memory = AiGlobalMemory::findOrFail($id);
        $memoryService->deactivateMemory($memory);

        return redirect()->back()->with('success', "Memori {$memory->code} dinonaktifkan dan disimpan di tab Nonaktif (bisa diaktifkan lagi kapan saja).");
    }

    // ──────────────────────────────────────────────────────────────────────────
    // BMKG Extreme Weather Broadcast & GOWA Group Picker Endpoints
    // ──────────────────────────────────────────────────────────────────────────

    public function fetchWhatsappGroups()
    {
        $driver = WhatsAppManager::driver();
        if (! $driver instanceof GowaProvider) {
            return response()->json([
                'success' => false,
                'message' => 'Daftar grup otomatis saat ini didukung pada provider GOWA.',
                'groups' => WaBroadcastGroup::orderBy('group_name')->get(),
            ], 422);
        }

        $result = $driver->getGroups();
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal mengambil daftar grup dari GOWA.',
                'groups' => WaBroadcastGroup::orderBy('group_name')->get(),
            ], 502);
        }

        $now = now();
        foreach ($result['groups'] as $g) {
            $existing = WaBroadcastGroup::where('group_jid', $g['jid'])->first();
            if ($existing) {
                $existing->update([
                    'group_name' => $g['name'],
                    'participant_count' => $g['participant_count'],
                    'last_synced_at' => $now,
                ]);
            } else {
                // New groups default to INACTIVE so admin explicitly opts in (prevents accidental broadcasts)
                WaBroadcastGroup::create([
                    'group_jid' => $g['jid'],
                    'group_name' => $g['name'],
                    'category' => 'trantibum',
                    'participant_count' => $g['participant_count'],
                    'is_active' => false,
                    'last_synced_at' => $now,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => count($result['groups']).' grup WhatsApp berhasil disinkronkan dari GOWA.',
            'groups' => WaBroadcastGroup::orderBy('group_name')->get(),
        ]);
    }

    public function testBmkgConnection(Request $request, WeatherService $weatherService)
    {
        $adm4 = $request->input('adm4');
        $scope = $request->input('scope');
        $minSeverity = $request->input('min_severity');

        $forecast = $weatherService->getForecast($adm4 ?: null, true);
        $alerts = $weatherService->checkBmkgAlerts($scope ?: null, $minSeverity ?: null);
        $earthquake = $weatherService->checkBmkgEarthquake();
        $crossCheck = $weatherService->getCrossCheckForecast(null, null, true);

        return response()->json([
            'success' => (bool) (($forecast['success'] ?? false) || ($alerts['success'] ?? false) || ($earthquake['success'] ?? false)),
            'forecast' => $forecast,
            'alerts' => $alerts,
            'earthquake' => $earthquake,
            'cross_check' => $crossCheck,
        ]);
    }

    public function testWeatherBroadcast(Request $request, WeatherBroadcastService $broadcastService)
    {
        $validated = $request->validate([
            'group_jid' => ['required', 'string', 'max:120', 'regex:/@g\.us$/i'],
        ], [
            'group_jid.regex' => 'JID grup wajib berakhiran @g.us.',
        ]);

        $res = $broadcastService->sendTestBroadcast($validated['group_jid']);

        return response()->json($res, ($res['success'] ?? false) ? 200 : 502);
    }
}
