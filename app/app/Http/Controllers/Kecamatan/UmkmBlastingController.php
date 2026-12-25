<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\AppProfile;
use App\Models\SocialMediaAccount;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmBlastClick;
use App\Models\UmkmProduct;
use App\Services\SocialMedia\MetaGraphService;
use App\Services\SocialMedia\TikTokPostingService;
use App\Services\UmkmBlastingService;
use App\Services\UmkmMarketingAiService;
use App\Services\UmkmPhotoStudioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class UmkmBlastingController extends Controller
{
    public function index(UmkmBlastingService $blastingService)
    {
        $profile = AppProfile::first();
        $candidates = $blastingService->getFairRotationCandidates(10);
        $allUmkms = Umkm::where('status', Umkm::STATUS_AKTIF)->orderBy('nama_usaha')->get();
        $campaigns = UmkmBlastCampaign::with(['umkm', 'product', 'targets'])
            ->withCount([
                'clicks as view_clicks_count' => fn ($q) => $q->where('event_type', 'view_product'),
                'clicks as wa_clicks_count' => fn ($q) => $q->where('event_type', 'click_whatsapp'),
            ])
            ->latest()
            ->paginate(12);

        $stats = [
            'ready_queue' => $candidates->count(),
            'published_month' => UmkmBlastCampaign::where('status', 'published')->whereMonth('updated_at', now()->month)->count(),
            'total_views' => UmkmBlastClick::where('event_type', 'view_product')->count(),
            'total_wa_clicks' => UmkmBlastClick::where('event_type', 'click_whatsapp')->count(),
        ];

        $platformClicks = UmkmBlastClick::selectRaw('source_platform, event_type, COUNT(*) as total')
            ->groupBy('source_platform', 'event_type')
            ->get();

        $socialAccounts = SocialMediaAccount::orderBy('platform')->get()->keyBy('platform');
        $posterPresets = UmkmPhotoStudioService::presetOptions();

        return view('kecamatan.layanan.umkm.blasting', compact(
            'profile',
            'candidates',
            'allUmkms',
            'campaigns',
            'stats',
            'platformClicks',
            'socialAccounts',
            'posterPresets'
        ));
    }

    public function generate(Request $request, UmkmBlastingService $blastingService)
    {
        $presetKeys = implode(',', array_keys(UmkmPhotoStudioService::presetOptions()));
        $validated = $request->validate([
            'umkm_id' => 'nullable|string|exists:umkm,id',
            'platforms' => 'nullable|array',
            'platforms.*' => 'in:facebook,instagram,tiktok,whatsapp_group',
            'poster_style' => "nullable|in:{$presetKeys}",
            'youtube_url' => 'nullable|url|max:255',
            'social_video' => 'nullable|file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:20480',
        ]);

        if (! empty($validated['youtube_url']) && ! \App\Helpers\YoutubeHelper::extractId($validated['youtube_url'])) {
            return redirect()->back()->withErrors(['youtube_url' => 'Tautan YouTube tidak valid.']);
        }

        if (! empty($validated['umkm_id'])) {
            $umkm = Umkm::findOrFail($validated['umkm_id']);
        } else {
            $umkm = $blastingService->getFairRotationCandidates(1)->first()
                ?? Umkm::where('status', Umkm::STATUS_AKTIF)->orderBy('last_blasted_at')->first();
        }

        if (! $umkm) {
            return redirect()->back()->with('error', 'Tidak ada UMKM aktif yang siap dibuatkan kampanye.');
        }

        $platforms = ! empty($validated['platforms']) ? $validated['platforms'] : ['facebook', 'instagram', 'tiktok'];
        $posterStyle = (string) ($validated['poster_style'] ?? UmkmPhotoStudioService::PRESET_AUTO);
        $campaign = $blastingService->createDraftCampaign($umkm, null, $platforms, $posterStyle);
        $extraVideo = [];
        if (! empty($validated['youtube_url'])) {
            $extraVideo['youtube_url'] = $validated['youtube_url'];
        }
        if ($request->hasFile('social_video')) {
            $vFile = $request->file('social_video');
            $vExt = strtolower($vFile->extension() ?: 'mp4');
            if (! in_array($vExt, ['mp4', 'mov'], true)) {
                $vExt = 'mp4';
            }
            $extraVideo['social_video_path'] = $vFile->storeAs('social_videos/umkm', \Illuminate\Support\Str::uuid().'.'.$vExt, 'public');
        }
        if (! empty($extraVideo)) {
            $campaign->update($extraVideo);
        }
        $engine = (string) (($campaign->captions ?? [])['_image_engine'] ?? 'local_enhanced');
        $engineLabel = match ($engine) {
            'ai_pollinations_kontext' => 'AI Studio (Pollinations FLUX Kontext)',
            'original' => 'Gambar Asli User',
            default => 'Banner Studio Lokal',
        };

        return redirect()->route('kecamatan.umkm.blasting.index')
            ->with('success', "Draf kampanye & poster 1:1 / 9:16 untuk \"{$campaign->title}\" berhasil dibuat (visual: {$engineLabel}, copy: {$campaign->ai_source}).");
    }

    public function update(Request $request, int $id)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $validated = $request->validate([
            'caption_facebook' => 'nullable|string|max:3000',
            'caption_instagram' => 'nullable|string|max:2200',
            'caption_tiktok' => 'nullable|string|max:1000',
            'caption_whatsapp' => 'nullable|string|max:2000',
            'tiktok_video_script' => 'nullable|string|max:2000',
            'scheduled_at' => 'nullable|date',
        ]);

        $prevCaps = $campaign->captions ?? [];
        $newCaps = [
            'facebook' => $validated['caption_facebook'] ?? '',
            'instagram' => $validated['caption_instagram'] ?? '',
            'tiktok' => $validated['caption_tiktok'] ?? '',
            'whatsapp' => $validated['caption_whatsapp'] ?? '',
        ];
        if (isset($prevCaps['_poster_style'])) {
            $newCaps['_poster_style'] = $prevCaps['_poster_style'];
        }
        if (isset($prevCaps['_image_engine'])) {
            $newCaps['_image_engine'] = $prevCaps['_image_engine'];
        }

        $campaign->update([
            'captions' => $newCaps,
            'tiktok_video_script' => $validated['tiktok_video_script'] ?? '',
            'scheduled_at' => $validated['scheduled_at'] ?: null,
            'status' => $validated['scheduled_at'] ? 'scheduled' : $campaign->status,
        ]);

        return redirect()->back()->with('success', "Perubahan caption & jadwal untuk \"{$campaign->title}\" disimpan.");
    }

    public function regenerate(Request $request, int $id, UmkmBlastingService $blastingService)
    {
        $presetKeys = implode(',', array_keys(UmkmPhotoStudioService::presetOptions()));
        $validated = $request->validate([
            'poster_style' => "nullable|in:{$presetKeys}",
            'youtube_url' => 'nullable|url|max:255',
            'social_video' => 'nullable|file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:20480',
        ]);

        if (! empty($validated['youtube_url']) && ! \App\Helpers\YoutubeHelper::extractId($validated['youtube_url'])) {
            return redirect()->back()->withErrors(['youtube_url' => 'Tautan YouTube tidak valid.']);
        }

        $campaign = UmkmBlastCampaign::findOrFail($id);
        $updated = $blastingService->regenerateCampaign($campaign, $validated['poster_style'] ?? null);
        $engine = (string) (($updated->captions ?? [])['_image_engine'] ?? 'local_enhanced');
        $engineLabel = match ($engine) {
            'ai_pollinations_kontext' => 'AI Studio (Pollinations FLUX Kontext)',
            'original' => 'Gambar Asli User',
            default => 'Banner Studio Lokal',
        };

        return redirect()->back()->with('success', "Poster & caption untuk \"{$updated->title}\" berhasil dibuat ulang ({$engineLabel}).");
    }

    public function sendWaPack(Request $request, int $id, UmkmBlastingService $blastingService)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $res = $blastingService->sendManualPackToAdminWa($campaign, $request->input('phone'));

        return redirect()->back()->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function sendTikTokInbox(int $id, TikTokPostingService $tiktok)
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'targets'])->findOrFail($id);
        $account = SocialMediaAccount::where('platform', 'tiktok')->first();

        if (! $account || empty($account->access_token)) {
            return redirect()->back()->with('error', 'Akun TikTok belum terhubung via OAuth. Klik "Hubungkan TikTok via OAuth" terlebih dahulu.');
        }

        $baseUrl = rtrim((string) (AppProfile::first()?->public_url ?: config('app.url')), '/');
        $posterRel = $campaign->poster_vertical_path ?: $campaign->poster_square_path;
        if (! $posterRel) {
            return redirect()->back()->with('error', 'Poster kampanye belum tersedia. Klik tombol Regenerasi terlebih dahulu.');
        }

        $imageUrl = "{$baseUrl}/storage/{$posterRel}";
        $res = $tiktok->uploadPhotoToInbox($account, [$imageUrl], $campaign->title);

        if ($res['success'] ?? false) {
            $campaign->targets()->updateOrCreate(
                ['platform' => 'tiktok'],
                [
                    'mode' => 'inbox_draft',
                    'status' => 'ready_manual',
                    'external_post_id' => $res['external_post_id'] ?? null,
                    'error_message' => null,
                ]
            );
            $campaign->update(['status' => 'ready_manual']);

            return redirect()->back()->with('success', $res['message'].' (ID Draf: '.($res['external_post_id'] ?: '-').')');
        }

        $campaign->targets()->updateOrCreate(
            ['platform' => 'tiktok'],
            [
                'mode' => 'inbox_draft',
                'status' => 'failed',
                'error_message' => mb_substr((string) ($res['message'] ?? 'TikTok error'), 0, 500),
            ]
        );

        return redirect()->back()->with('error', $res['message'] ?? 'Gagal mengirim draf ke TikTok Inbox.');
    }

    public function publishMetaNow(int $id, MetaGraphService $meta)
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'targets'])->findOrFail($id);
        $baseUrl = rtrim((string) (AppProfile::first()?->public_url ?: config('app.url')), '/');
        $posterRel = $campaign->poster_square_path ?: $campaign->poster_vertical_path;

        if (! $posterRel) {
            return redirect()->back()->with('error', 'Poster kampanye belum tersedia. Klik tombol Regenerasi terlebih dahulu.');
        }

        $imageUrl = "{$baseUrl}/storage/{$posterRel}";
        $caps = $campaign->captions ?? [];
        $accounts = SocialMediaAccount::whereIn('platform', ['facebook', 'instagram'])->get()->keyBy('platform');

        $okList = [];
        $errList = [];

        foreach (['facebook', 'instagram'] as $platform) {
            $acc = $accounts->get($platform);
            if (! $acc || ! $acc->is_active || empty($acc->access_token) || empty($acc->external_account_id)) {
                continue;
            }

            $caption = (string) ($caps[$platform] ?? $campaign->title);
            $res = $platform === 'facebook'
                ? $meta->publishFacebookPhoto((string) $acc->external_account_id, (string) $acc->access_token, $imageUrl, $caption)
                : $meta->publishInstagramPhoto((string) $acc->external_account_id, (string) $acc->access_token, $imageUrl, $caption);

            if ($res['success'] ?? false) {
                $campaign->targets()->updateOrCreate(
                    ['platform' => $platform],
                    [
                        'mode' => 'auto_api',
                        'status' => 'published',
                        'external_post_id' => $res['external_post_id'] ?? null,
                        'permalink_url' => $res['permalink_url'] ?? null,
                        'error_message' => null,
                        'published_at' => now(),
                    ]
                );
                $okList[] = strtoupper($platform);
            } else {
                $msg = (string) ($res['message'] ?? 'Gagal publish');
                $campaign->targets()->updateOrCreate(
                    ['platform' => $platform],
                    [
                        'mode' => 'auto_api',
                        'status' => 'failed',
                        'error_message' => mb_substr($msg, 0, 500),
                    ]
                );
                $errList[] = strtoupper($platform).': '.$msg;
            }
        }

        if (empty($okList) && empty($errList)) {
            return redirect()->back()->with('error', 'Belum ada akun Facebook Page atau Instagram yang aktif & memiliki System User Token. Simpan token dan aktifkan switch Auto-Post terlebih dahulu.');
        }

        if (! empty($okList)) {
            $campaign->update([
                'status' => 'published',
                'approved_by' => $campaign->approved_by ?: auth()->id(),
                'approved_at' => $campaign->approved_at ?: now(),
            ]);
            if ($campaign->umkm) {
                $umkmUpdates = [];
                if ($campaign->umkm->status === Umkm::STATUS_PENDING) {
                    $umkmUpdates['status'] = Umkm::STATUS_AKTIF;
                }
                if (! $campaign->umkm->last_blasted_at?->isToday()) {
                    $umkmUpdates['last_blasted_at'] = now();
                    $umkmUpdates['blast_count'] = (int) ($campaign->umkm->blast_count ?? 0) + 1;
                }
                if (! empty($umkmUpdates)) {
                    $campaign->umkm->update($umkmUpdates);
                }
            }
        }

        if (! empty($okList) && empty($errList)) {
            return redirect()->back()->with('success', 'Berhasil tayang langsung ke '.implode(' & ', $okList).'!');
        }
        if (! empty($okList)) {
            return redirect()->back()->with('success', 'Tayang ke '.implode(' & ', $okList).'. Catatan gagal: '.implode(' | ', $errList));
        }

        return redirect()->back()->with('error', 'Gagal publish: '.implode(' | ', $errList));
    }

    public function markPublished(Request $request, int $id, UmkmBlastingService $blastingService)
    {
        $request->validate(['permalink_url' => 'nullable|url|max:500']);
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $blastingService->markPublished($campaign, $request->input('permalink_url'));

        return redirect()->back()->with('success', "Kampanye \"{$campaign->title}\" ditandai sudah tayang.");
    }

    public function updateSettings(Request $request, UmkmMarketingAiService $aiService)
    {
        $validated = $request->validate([
            'umkm_ai_provider' => 'required|in:gemini,openai,deepseek',
            'umkm_ai_key' => 'nullable|string|max:255',
            'umkm_blast_cooldown_days' => 'required|integer|min:1|max:60',
            'umkm_blast_admin_wa' => 'nullable|string|max:25',
            'social_default_hashtags' => 'nullable|string|max:500',
            'social_default_mentions' => 'nullable|string|max:500',
        ]);

        $profile = AppProfile::first();
        if (! $profile) {
            return redirect()->back()->with('error', 'Profil aplikasi belum tersedia.');
        }

        if ($request->filled('umkm_ai_key')) {
            try {
                $aiService->assertIsolatedUmkmAiKey((string) $request->input('umkm_ai_key'), $profile);
            } catch (\RuntimeException $e) {
                return redirect()->back()->withErrors(['umkm_ai_key' => $e->getMessage()]);
            }
        }

        $data = [
            'umkm_ai_provider' => $validated['umkm_ai_provider'],
            'is_umkm_ai_active' => $request->has('is_umkm_ai_active'),
            'umkm_blast_cooldown_days' => $validated['umkm_blast_cooldown_days'],
            'umkm_blast_admin_wa' => $validated['umkm_blast_admin_wa'] ?: null,
            'social_default_hashtags' => trim((string) ($validated['social_default_hashtags'] ?? '')) ?: null,
            'social_default_mentions' => trim((string) ($validated['social_default_mentions'] ?? '')) ?: null,
        ];
        if ($request->filled('umkm_ai_key')) {
            $data['umkm_ai_key'] = trim((string) $request->input('umkm_ai_key'));
        }

        $profile->update($data);
        app(\App\Services\ApplicationProfileService::class)->clearCache();

        return redirect()->back()->with('success', 'Pengaturan AI Promosi UMKM khusus & rotasi berhasil disimpan.');
    }

    public function updateSocialAccounts(Request $request)
    {
        $validated = $request->validate([
            'accounts' => 'required|array',
            'accounts.*.external_account_id' => 'nullable|string|max:120',
            'accounts.*.access_token' => 'nullable|string|max:1000',
            'accounts.*.client_key' => 'nullable|string|max:200',
            'accounts.*.client_secret' => 'nullable|string|max:300',
            'accounts.*.is_active' => 'nullable|boolean',
            'accounts.*.audit_status' => 'nullable|in:ready,manual_pack,inbox_draft,pending,approved',
        ]);

        $defaults = [
            'facebook' => [
                'account_name' => 'Pemerintah Kecamatan Besuk',
                'url' => 'https://www.facebook.com/profile.php?id=61597927284187',
                'default_id' => '1584280064762430',
                'default_audit' => 'ready',
            ],
            'instagram' => [
                'account_name' => '@kecamatanbesukofficial',
                'url' => 'https://www.instagram.com/kecamatanbesukofficial/',
                'default_id' => '17841431194164264',
                'default_audit' => 'ready',
            ],
            'tiktok' => [
                'account_name' => '@officialkecamatanbesuk',
                'url' => 'https://www.tiktok.com/@officialkecamatanbesuk',
                'default_id' => 'officialkecamatanbesuk',
                'default_audit' => 'manual_pack',
            ],
        ];

        foreach ($defaults as $platform => $def) {
            if (! isset($validated['accounts'][$platform])) {
                continue;
            }
            $input = $validated['accounts'][$platform];
            $account = SocialMediaAccount::firstOrNew(['platform' => $platform]);

            $meta = array_merge($account->meta ?? [], ['url' => $account->meta['url'] ?? $def['url']]);
            if ($platform === 'tiktok') {
                $ck = trim((string) ($input['client_key'] ?? ''));
                if ($ck !== '') {
                    $meta['client_key'] = $ck;
                }
                $cs = trim((string) ($input['client_secret'] ?? ''));
                if ($cs !== '') {
                    $meta['client_secret_enc'] = Crypt::encryptString($cs);
                }
            }
            $account->meta = $meta;

            $extId = trim((string) ($input['external_account_id'] ?? ''));
            $account->external_account_id = $extId !== '' ? $extId : $account->external_account_id;
            $account->is_active = ! empty($input['is_active']);
            $account->audit_status = $input['audit_status'] ?? ($account->audit_status ?: $def['default_audit']);

            // Only overwrite encrypted token when admin explicitly fills a new value
            $newToken = trim((string) ($input['access_token'] ?? ''));
            if ($newToken !== '') {
                $account->access_token = $newToken;
            }

            $account->account_name = $account->account_name ?: $def['account_name'];
            $account->save();
        }

        return redirect()->back()->with('success', 'Konfigurasi akun media sosial resmi Kecamatan Besuk berhasil disimpan.');
    }

    public function testSocialAccount(
        Request $request,
        string $platform,
        MetaGraphService $meta,
        TikTokPostingService $tiktok
    ) {
        if (! in_array($platform, ['facebook', 'instagram', 'tiktok'], true)) {
            return response()->json(['success' => false, 'message' => 'Platform tidak valid.'], 422);
        }

        $validated = $request->validate([
            'external_account_id' => 'nullable|string|max:120',
            'access_token' => 'nullable|string|max:1000',
            'audit_status' => 'nullable|in:ready,manual_pack,inbox_draft,pending,approved',
        ]);

        $account = SocialMediaAccount::where('platform', $platform)->first();

        // Probe current form inputs in-memory even if account row hasn't been saved yet
        $probe = $account ? clone $account : new SocialMediaAccount(['platform' => $platform]);
        if ($request->filled('external_account_id')) {
            $probe->external_account_id = trim((string) $validated['external_account_id']);
        }
        if ($request->filled('access_token')) {
            $probe->access_token = trim((string) $validated['access_token']);
        }
        if ($request->filled('audit_status')) {
            $probe->audit_status = $validated['audit_status'];
        }

        $saveReminder = $request->filled('access_token')
            ? ' — Jangan lupa klik "Simpan Konfigurasi Akun" untuk menyimpan permanen.'
            : '';

        if ($platform === 'tiktok') {
            $mode = $probe->audit_status;
            if ($mode === 'manual_pack') {
                return response()->json([
                    'success' => true,
                    'message' => 'Mode aktif: Paket 1-Klik WA Admin. Siap dipakai tanpa menunggu audit TikTok.',
                ]);
            }
            if (empty($probe->access_token)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Token OAuth TikTok belum terhubung. Isi Client Key & Client Secret lalu klik "Hubungkan TikTok (OAuth)".',
                ], 422);
            }

            $userRes = $tiktok->fetchUserInfo($probe);
            if (! ($userRes['success'] ?? false)) {
                return response()->json($userRes, 422);
            }

            $direct = $tiktok->canDirectPost($probe) ? 'Direct Post Aktif (Approved)' : 'Upload ke Draf Inbox (video.upload)';

            return response()->json([
                'success' => true,
                'message' => ($userRes['message'] ?? 'TikTok terhubung.')." — {$direct}.{$saveReminder}",
            ]);
        }

        $result = $meta->testConnection($probe);
        if (($result['success'] ?? false) && $saveReminder !== '') {
            $result['message'] = ($result['message'] ?? 'Terhubung.').$saveReminder;
        }

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function tiktokConnect(Request $request, TikTokPostingService $tiktok)
    {
        $account = SocialMediaAccount::firstOrNew(['platform' => 'tiktok']);
        $creds = $tiktok->getClientCredentials($account);

        if ($creds['client_key'] === '' || $creds['client_secret'] === '') {
            return redirect()->route('kecamatan.umkm.blasting.index')
                ->with('error', 'Isi dan simpan TikTok Client Key serta Client Secret (Sandbox/Production) terlebih dahulu sebelum menghubungkan akun.');
        }

        $state = Str::random(40);
        $request->session()->put('tiktok_oauth_state', $state);

        $redirectUri = route('kecamatan.umkm.blasting.tiktok.callback');
        $scopes = ['user.info.basic', 'video.upload'];
        if (($account->audit_status ?? '') === 'approved') {
            $scopes[] = 'video.publish';
        }

        return redirect()->away($tiktok->buildAuthorizeUrl($creds['client_key'], $redirectUri, $state, $scopes));
    }

    public function tiktokCallback(Request $request, TikTokPostingService $tiktok)
    {
        if ($request->filled('error')) {
            $desc = (string) ($request->query('error_description') ?: $request->query('error'));

            return redirect()->route('kecamatan.umkm.blasting.index')
                ->with('error', 'Otorisasi TikTok dibatalkan atau gagal: '.$desc);
        }

        $expectedState = (string) $request->session()->pull('tiktok_oauth_state', '');
        $incomingState = (string) $request->query('state', '');
        if ($expectedState === '' || ! hash_equals($expectedState, $incomingState)) {
            return redirect()->route('kecamatan.umkm.blasting.index')
                ->with('error', 'Sesi otorisasi TikTok tidak valid (state mismatch). Silakan ulangi klik "Hubungkan TikTok".');
        }

        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return redirect()->route('kecamatan.umkm.blasting.index')
                ->with('error', 'Kode otorisasi TikTok tidak diterima.');
        }

        $account = SocialMediaAccount::firstOrNew(['platform' => 'tiktok']);
        if (! $account->exists) {
            $account->account_name = '@officialkecamatanbesuk';
            $account->meta = ['url' => 'https://www.tiktok.com/@officialkecamatanbesuk'];
        }

        $creds = $tiktok->getClientCredentials($account);
        $redirectUri = route('kecamatan.umkm.blasting.tiktok.callback');
        $tokRes = $tiktok->exchangeCodeForToken($creds['client_key'], $creds['client_secret'], $code, $redirectUri);

        if (! ($tokRes['success'] ?? false)) {
            return redirect()->route('kecamatan.umkm.blasting.index')
                ->with('error', $tokRes['message'] ?? 'Gagal menukar token TikTok.');
        }

        $account->access_token = $tokRes['access_token'];
        if (! empty($tokRes['refresh_token'])) {
            $account->refresh_token = $tokRes['refresh_token'];
        }
        $account->token_expires_at = now()->addSeconds(max(300, (int) ($tokRes['expires_in'] ?? 86400)));
        if (empty($account->audit_status) || $account->audit_status === 'manual_pack') {
            $account->audit_status = 'inbox_draft';
        }
        $account->is_active = true;

        $meta = is_array($account->meta) ? $account->meta : [];
        $meta['open_id'] = $tokRes['open_id'] ?? ($meta['open_id'] ?? null);
        $meta['oauth_scope'] = $tokRes['scope'] ?? null;
        $meta['connected_at'] = now()->toIso8601String();
        $account->meta = $meta;
        $account->save();

        // Fetch display name for confirmation
        $profileRes = $tiktok->fetchUserInfo($account);
        if (($profileRes['success'] ?? false) && ! empty($profileRes['display_name'])) {
            $account->update(['account_name' => $profileRes['display_name']]);
        }

        return redirect()->route('kecamatan.umkm.blasting.index')
            ->with('success', 'Akun TikTok berhasil terhubung melalui OAuth Login Kit ('.($account->account_name ?: 'TikTok').'). Mode draf Inbox aktif.');
    }

    public function destroy(int $id, UmkmBlastingService $blastingService)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $title = $campaign->title;
        $blastingService->deleteCampaign($campaign);

        return redirect()->back()->with('success', "Kampanye \"{$title}\" beserta file posternya dihapus.");
    }
}
