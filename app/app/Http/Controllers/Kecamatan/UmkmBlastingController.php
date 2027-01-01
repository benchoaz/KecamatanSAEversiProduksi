<?php

namespace App\Http\Controllers\Kecamatan;

use App\Helpers\YoutubeHelper;
use App\Http\Controllers\Controller;
use App\Jobs\RenderUmkmPromoVideoJob;
use App\Models\AppProfile;
use App\Models\SocialMediaAccount;
use App\Models\Umkm;
use App\Models\UmkmAdminLog;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmBlastClick;
use App\Models\UmkmBlastTarget;
use App\Models\UmkmProduct;
use App\Services\ApplicationProfileService;
use App\Services\ModuleSettingsService;
use App\Services\SocialMedia\AttractiveCopyStyleService;
use App\Services\SocialMedia\MetaGraphService;
use App\Services\SocialMedia\TikTokPostingService;
use App\Services\UmkmBlastingService;
use App\Services\UmkmFiveAnglePromptService;
use App\Services\UmkmHashtagService;
use App\Services\UmkmMarketingAiService;
use App\Services\UmkmPhotoStudioService;
use App\Services\UmkmPosterService;
use App\Services\UmkmPromptGeneratorService;
use App\Services\UmkmTakedownService;
use App\Services\UmkmVoiceOverService;
use App\Services\WhatsApp\AiManagerDispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UmkmBlastingController extends Controller
{
    public function index(Request $request, UmkmBlastingService $blastingService, TikTokPostingService $tiktokService)
    {
        $profile = AppProfile::first();
        $candidates = $blastingService->getFairRotationCandidates(10);
        $allUmkms = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->select('id', 'umkm_id', 'nama_produk', 'foto_produk')])
            ->where('status', Umkm::STATUS_AKTIF)
            ->orderBy('nama_usaha')
            ->get();

        $filterStatus = (string) $request->query('status', 'all');
        $filterSearch = trim((string) $request->query('q', ''));
        $allowedStatuses = ['draft', 'scheduled', 'published', 'ready_manual', 'withdrawn', 'takedown_pending'];

        $campaignsQuery = UmkmBlastCampaign::with(['umkm', 'product', 'targets'])
            ->withCount([
                'clicks as view_clicks_count' => fn ($q) => $q->where('event_type', 'view_product'),
                'clicks as wa_clicks_count' => fn ($q) => $q->where('event_type', 'click_whatsapp'),
            ]);

        if ($filterStatus === 'takedown_pending') {
            $campaignsQuery->whereHas('targets', fn ($q) => $q->where('status', 'manual_takedown_required'));
        } elseif (in_array($filterStatus, $allowedStatuses, true)) {
            $campaignsQuery->where('status', $filterStatus);
        } else {
            $filterStatus = 'all';
        }

        if ($filterSearch !== '') {
            $like = '%'.addcslashes($filterSearch, '%_\\').'%';
            $campaignsQuery->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhereHas('umkm', function ($uq) use ($like) {
                        $uq->where('nama_usaha', 'like', $like)
                            ->orWhere('desa', 'like', $like);
                    });
            });
        }

        $campaigns = $campaignsQuery->latest()->paginate(12)->withQueryString();

        $rawStatusCounts = UmkmBlastCampaign::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $statusCounts = [
            'all' => (int) $rawStatusCounts->sum(),
            'draft' => (int) ($rawStatusCounts['draft'] ?? 0),
            'scheduled' => (int) ($rawStatusCounts['scheduled'] ?? 0),
            'published' => (int) ($rawStatusCounts['published'] ?? 0),
            'ready_manual' => (int) ($rawStatusCounts['ready_manual'] ?? 0),
            'withdrawn' => (int) ($rawStatusCounts['withdrawn'] ?? 0),
            'takedown_pending' => UmkmBlastCampaign::whereHas('targets', fn ($q) => $q->where('status', 'manual_takedown_required'))->count(),
        ];

        $stats = [
            'ready_queue' => $candidates->count(),
            'published_month' => UmkmBlastCampaign::where('status', 'published')->whereMonth('updated_at', now()->month)->count(),
            'total_views' => UmkmBlastClick::where('event_type', 'view_product')->count(),
            'total_wa_clicks' => UmkmBlastClick::where('event_type', 'click_whatsapp')->count(),
        ];

        $platformClicks = UmkmBlastClick::selectRaw('source_platform, event_type, COUNT(*) as total')
            ->groupBy('source_platform', 'event_type')
            ->get();
        $platformBreakdown = [
            'facebook' => ['label' => 'Facebook', 'icon' => 'fab fa-facebook', 'color' => '#1877f2', 'views' => 0, 'wa' => 0],
            'instagram' => ['label' => 'Instagram', 'icon' => 'fab fa-instagram', 'color' => '#c13584', 'views' => 0, 'wa' => 0],
            'tiktok' => ['label' => 'TikTok', 'icon' => 'fab fa-tiktok', 'color' => '#0f172a', 'views' => 0, 'wa' => 0],
            'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'fab fa-whatsapp', 'color' => '#15803d', 'views' => 0, 'wa' => 0],
        ];
        foreach ($platformClicks as $pc) {
            $key = strtolower((string) ($pc->source_platform ?? ''));
            if ($key === 'whatsapp_group') {
                $key = 'whatsapp';
            }
            if (! isset($platformBreakdown[$key])) {
                continue;
            }
            if ($pc->event_type === 'view_product') {
                $platformBreakdown[$key]['views'] += (int) $pc->total;
            } elseif ($pc->event_type === 'click_whatsapp') {
                $platformBreakdown[$key]['wa'] += (int) $pc->total;
            }
        }

        $socialAccounts = SocialMediaAccount::orderBy('platform')->get()->keyBy('platform');
        $ttAccount = $socialAccounts->get('tiktok');
        if ($ttAccount instanceof SocialMediaAccount) {
            $tiktokService->proactiveRefreshIfNeeded($ttAccount);
        }
        $tiktokClientEnv = $tiktokService->detectClientEnvironment($ttAccount instanceof SocialMediaAccount ? $ttAccount : null);
        $posterPresets = UmkmPhotoStudioService::presetOptions();
        $campaignUmkmIds = UmkmBlastCampaign::whereNotNull('umkm_id')->distinct()->pluck('umkm_id');
        $promptUmkms = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->select('id', 'umkm_id', 'nama_produk', 'foto_produk')])
            ->where(function ($q) use ($campaignUmkmIds) {
                $q->where('status', Umkm::STATUS_AKTIF);
                if ($campaignUmkmIds->isNotEmpty()) {
                    $q->orWhereIn('id', $campaignUmkmIds);
                }
            })
            ->orderBy('nama_usaha')
            ->get();
        $promptStudio = [
            'enabled' => (bool) config('umkm_prompt.enabled', true),
            'engines' => UmkmPromptGeneratorService::engineOptions(),
            'styles' => UmkmPromptGeneratorService::STYLES,
            'motions' => UmkmPromptGeneratorService::motionOptions(),
            'goals' => UmkmPromptGeneratorService::GOALS,
            'audio_modes' => UmkmPromptGeneratorService::AUDIO_MODES,
            'production_modes' => UmkmPromptGeneratorService::PRODUCTION_MODES,
            'categories' => UmkmPromptGeneratorService::categoryOptions(),
            'ai_ready' => (bool) ($profile?->is_umkm_ai_active && ! empty($profile?->umkm_ai_key)),
            'umkms' => $promptUmkms->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->nama_usaha,
                'desa' => $u->desa,
                'has_photo' => ! empty($u->foto_usaha),
                'photo_url' => ! empty($u->foto_usaha) ? asset('storage/'.ltrim((string) $u->foto_usaha, '/')) : null,
                'products' => $u->products->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->nama_produk,
                    'has_photo' => ! empty($p->foto_produk),
                    'photo_url' => ! empty($p->foto_produk) ? asset('storage/'.ltrim((string) $p->foto_produk, '/')) : null,
                ])->values(),
            ])->values(),
        ];

        $moduleSettings = app(ModuleSettingsService::class);
        $seasonalHashtags = (string) $moduleSettings->get('umkm', 'seasonal_hashtags', '');
        $fbFirstCommentEnabled = (bool) $moduleSettings->get('umkm', 'fb_first_comment_enabled', true);

        return view('kecamatan.layanan.umkm.blasting', compact(
            'profile',
            'candidates',
            'allUmkms',
            'campaigns',
            'statusCounts',
            'filterStatus',
            'filterSearch',
            'stats',
            'platformClicks',
            'platformBreakdown',
            'socialAccounts',
            'tiktokClientEnv',
            'posterPresets',
            'promptStudio',
            'seasonalHashtags',
            'fbFirstCommentEnabled'
        ));
    }

    public function generate(Request $request, UmkmBlastingService $blastingService)
    {
        $validated = $request->validate([
            'umkm_id' => 'nullable|string|exists:umkm,id',
            'platforms' => 'nullable|array',
            'platforms.*' => 'in:facebook,instagram,tiktok,whatsapp_group',
            'custom_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
            'custom_photos' => 'nullable|array|max:5',
            'custom_photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192',
            'youtube_url' => 'nullable|url|max:255',
            'social_video' => 'nullable|file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:20480',
            'copy_style' => 'nullable|in:atraktif,cepat_video,cerita,resmi',
        ]);

        if (! empty($validated['youtube_url']) && ! YoutubeHelper::extractId($validated['youtube_url'])) {
            return redirect()->back()->withErrors(['youtube_url' => 'Tautan YouTube tidak valid.']);
        }

        $uploadedPhotos = [];
        if ($request->hasFile('custom_photos')) {
            foreach (array_slice((array) $request->file('custom_photos'), 0, 5) as $f) {
                if ($f && $f->isValid()) {
                    $uploadedPhotos[] = $f;
                }
            }
        } elseif ($request->hasFile('custom_photo')) {
            $uploadedPhotos[] = $request->file('custom_photo');
        }

        $photoAbsList = [];
        foreach ($uploadedPhotos as $f) {
            $realPath = $f->getRealPath();
            $dim = @getimagesize($realPath);
            if (! $dim || ($dim[0] ?? 0) <= 0 || ($dim[1] ?? 0) <= 0 || ($dim[0] ?? 0) > 6000 || ($dim[1] ?? 0) > 6000) {
                return redirect()->back()->withErrors(['custom_photos' => 'Dimensi setiap foto maksimal 6000×6000 piksel.']);
            }
            $photoAbsList[] = $realPath;
        }
        $customPhotoAbs = $photoAbsList[0] ?? null;
        $extraPhotoAbs = array_slice($photoAbsList, 1);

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
        $styleSvc = app(AttractiveCopyStyleService::class);
        $mediaType = $styleSvc->detectMediaType($request->hasFile('social_video'), count($photoAbsList));
        $copyStyle = $styleSvc->normalizeStyle($validated['copy_style'] ?? null, $mediaType);
        $campaign = $blastingService->createDraftCampaign(
            $umkm,
            null,
            $platforms,
            UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
            $customPhotoAbs,
            $extraPhotoAbs,
            null,
            $copyStyle,
            $mediaType
        );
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
            $storedVid = $vFile->storeAs('social_videos/umkm', Str::uuid().'.'.$vExt, 'public');
            $extraVideo['social_video_path'] = $storedVid;
            $caps = is_array($campaign->captions) ? $campaign->captions : [];
            $caps['_video_studio'] = array_merge(is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [], [
                'raw_video_path' => $storedVid,
                'render_status' => 'idle',
            ]);
            $extraVideo['captions'] = $caps;
        }
        if (! empty($extraVideo)) {
            $campaign->update($extraVideo);
        }
        $engine = (string) (($campaign->captions ?? [])['_image_engine'] ?? 'original');
        $engineLabel = match ($engine) {
            'custom_upload' => 'Foto Custom / Hasil Prompt Studio',
            'no_photo' => 'Belum Ada Foto (unggah atau buat via Prompt Studio)',
            default => 'Foto Asli Polos',
        };

        try {
            $dispatcher = app(AiManagerDispatcher::class);
            if ($dispatcher->isEnabled()) {
                $dispatcher->dispatchBlastPreviewCard($campaign);
            }
        } catch (\Throwable) {
        }

        return redirect()->route('kecamatan.umkm.blasting.index')
            ->with('success', "Draf kampanye & caption untuk \"{$campaign->title}\" berhasil dibuat (media: {$engineLabel}).");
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
        // Pertahankan semua metadata internal (_poster_style, _image_engine, _media_prompts, _ai_media, ...)
        foreach ($prevCaps as $key => $value) {
            if (is_string($key) && str_starts_with($key, '_')) {
                $newCaps[$key] = $value;
            }
        }

        $campaign->update([
            'captions' => $newCaps,
            'tiktok_video_script' => $validated['tiktok_video_script'] ?? '',
            'scheduled_at' => ($validated['scheduled_at'] ?? null) ?: null,
            'status' => ! empty($validated['scheduled_at']) ? 'scheduled' : $campaign->status,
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
            'copy_style' => 'nullable|in:atraktif,cepat_video,cerita,resmi',
        ]);

        if (! empty($validated['youtube_url']) && ! YoutubeHelper::extractId($validated['youtube_url'])) {
            return redirect()->back()->withErrors(['youtube_url' => 'Tautan YouTube tidak valid.']);
        }

        $campaign = UmkmBlastCampaign::with('umkm')->findOrFail($id);
        if (in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return redirect()->back()->with('error', 'Kampanye yang sudah ditarik/dibatalkan tidak dapat diregenerasi.');
        }

        try {
            $updated = $blastingService->regenerateCampaign($campaign, $validated['poster_style'] ?? null);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        // Simpan video/YouTube yang ikut dikirim (sebelumnya divalidasi tetapi tidak disimpan)
        $extraVideo = [];
        if (! empty($validated['youtube_url'])) {
            $extraVideo['youtube_url'] = $validated['youtube_url'];
        }
        if ($request->hasFile('social_video')) {
            $this->safeDeleteStagingVideo($updated->social_video_path);
            $extraVideo['social_video_path'] = $this->storeSocialVideo($request->file('social_video'));
            $extraVideo['social_video_delete_at'] = null;
        }
        if (! empty($extraVideo)) {
            $updated->update($extraVideo);
        }
        $engine = (string) (($updated->captions ?? [])['_image_engine'] ?? 'local_enhanced');
        $engineLabel = match ($engine) {
            'ai_pollinations_kontext' => 'AI Studio (Pollinations FLUX Kontext)',
            'original' => 'Gambar Asli User',
            default => 'Banner Studio Lokal',
        };

        return redirect()->back()->with('success', "Poster & caption untuk \"{$updated->title}\" berhasil dibuat ulang ({$engineLabel}).");
    }

    public function generateCompilation(UmkmBlastingService $blastingService)
    {
        $campaign = $blastingService->createWeeklyCompilationCampaign(3);
        if (! $campaign) {
            return redirect()->back()->with('error', 'Minimal diperlukan 2 UMKM aktif dengan izin promosi untuk membuat Kompilasi Mingguan.');
        }

        return redirect()->route('kecamatan.umkm.blasting.index')
            ->with('success', "Draf \"{$campaign->title}\" (Carousel 4 slide) berhasil dibuat dan siap ditinjau.");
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
        if (in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return redirect()->back()->with('error', 'Kampanye yang sudah ditarik/dibatalkan tidak dapat dipublikasikan.');
        }
        $account = SocialMediaAccount::where('platform', 'tiktok')->first();

        if (! $account || empty($account->access_token)) {
            return redirect()->back()->with('error', 'Akun TikTok belum terhubung via OAuth. Klik "Hubungkan TikTok via OAuth" terlebih dahulu.');
        }

        $baseUrl = rtrim((string) (AppProfile::first()?->public_url ?: config('app.url')), '/');
        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        $videoRel = (string) ($campaign->social_video_path ?? '');
        $videoUrl = ($videoRel !== '' && ! str_contains($videoRel, '..') && Storage::disk('public')->exists($videoRel))
            ? "{$baseUrl}/storage/{$videoRel}"
            : null;
        $carouselRels = array_values(array_filter(
            is_array($caps['_carousel_slides'] ?? null) ? $caps['_carousel_slides'] : [],
            fn ($rel) => is_string($rel) && ! str_contains($rel, '..') && Storage::disk('public')->exists($rel)
        ));

        $ttDesc = (string) ($caps['tiktok'] ?? '');
        if ($videoUrl) {
            $res = $tiktok->uploadVideoToInbox($account, $videoUrl, $campaign->title);
        } elseif (count($carouselRels) >= 2) {
            $imageUrls = array_map(fn ($rel) => "{$baseUrl}/storage/{$rel}", $carouselRels);
            $res = $tiktok->uploadPhotoToInbox($account, $imageUrls, $campaign->title, $ttDesc);
        } else {
            $posterRel = $campaign->poster_vertical_path ?: $campaign->poster_square_path;
            if (! $posterRel) {
                return redirect()->back()->with('error', 'Poster kampanye belum tersedia. Klik tombol Regenerasi terlebih dahulu.');
            }
            $imageUrl = "{$baseUrl}/storage/{$posterRel}";
            $res = $tiktok->uploadPhotoToInbox($account, [$imageUrl], $campaign->title, $ttDesc);
        }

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
            $campUpdates = [];
            if ($campaign->status !== 'published') {
                $campUpdates['status'] = 'ready_manual';
            }
            if ($videoUrl && empty($campaign->social_video_delete_at)) {
                $campUpdates['social_video_delete_at'] = now()->addMinutes(30);
            }
            if (! empty($campUpdates)) {
                $campaign->update($campUpdates);
            }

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

    public function publishMetaNow(Request $request, int $id, MetaGraphService $meta)
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'targets'])->findOrFail($id);
        if (in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return redirect()->back()->with('error', 'Kampanye yang sudah ditarik/dibatalkan tidak dapat dipublikasikan.');
        }

        $requestedPlatform = strtolower(trim((string) $request->input('platform', 'all')));
        if (in_array($requestedPlatform, ['facebook', 'instagram'], true)) {
            $metaPlatforms = [$requestedPlatform];
        } else {
            $targetMeta = $campaign->targets
                ->pluck('platform')
                ->map(fn ($p) => strtolower((string) $p))
                ->filter(fn ($p) => in_array($p, ['facebook', 'instagram'], true))
                ->unique()
                ->values()
                ->all();
            $metaPlatforms = ! empty($targetMeta) ? $targetMeta : ['facebook', 'instagram'];
        }
        $baseUrl = rtrim((string) (AppProfile::first()?->public_url ?: config('app.url')), '/');
        $posterRel = $campaign->poster_square_path ?: $campaign->poster_vertical_path;
        $videoRel = (string) ($campaign->social_video_path ?? '');
        $videoUrl = ($videoRel !== '' && ! str_contains($videoRel, '..') && Storage::disk('public')->exists($videoRel))
            ? "{$baseUrl}/storage/{$videoRel}"
            : null;

        if (! $videoUrl && ! $posterRel) {
            return redirect()->back()->with('error', 'Kampanye ini belum memiliki foto atau video. Unggah foto produk atau buat dulu lewat Prompt Studio sebelum mempublikasikan.');
        }

        $imageUrl = $posterRel ? "{$baseUrl}/storage/{$posterRel}" : null;
        $caps = $campaign->captions ?? [];
        $accounts = SocialMediaAccount::whereIn('platform', ['facebook', 'instagram'])->get()->keyBy('platform');

        $okList = [];
        $errList = [];

        $fbFirstCommentEnabled = (bool) app(ModuleSettingsService::class)->get('umkm', 'fb_first_comment_enabled', true);
        $hashtagSvc = app(UmkmHashtagService::class);
        $blastingSvc = app(UmkmBlastingService::class);
        $carouselUrls = array_values(array_map(
            fn ($rel) => "{$baseUrl}/storage/{$rel}",
            array_filter(
                is_array($caps['_carousel_slides'] ?? null) ? $caps['_carousel_slides'] : [],
                fn ($rel) => is_string($rel) && ! str_contains($rel, '..') && Storage::disk('public')->exists($rel)
            )
        ));

        foreach ($metaPlatforms as $platform) {
            $acc = $accounts->get($platform);
            if (! $acc || ! $acc->is_active || empty($acc->access_token) || empty($acc->external_account_id)) {
                continue;
            }

            $caption = (string) ($caps[$platform] ?? $campaign->title);
            $fbFirstCommentText = null;
            if ($platform === 'facebook' && $fbFirstCommentEnabled && $campaign->umkm) {
                $smartUrl = $blastingSvc->buildSmartUrl($campaign->umkm, $campaign->id, 'facebook');
                $prepared = $hashtagSvc->prepareFacebookFirstComment($caption, $smartUrl, $campaign->umkm);
                $caption = $prepared['caption'];
                $fbFirstCommentText = $prepared['first_comment'];
            }

            if ($platform === 'facebook') {
                $res = $videoUrl
                    ? $meta->publishFacebookVideo((string) $acc->external_account_id, (string) $acc->access_token, $videoUrl, $caption)
                    : $meta->publishFacebookPhoto((string) $acc->external_account_id, (string) $acc->access_token, (string) $imageUrl, $caption);
            } elseif ($videoUrl) {
                $res = $meta->publishInstagramReel((string) $acc->external_account_id, (string) $acc->access_token, $videoUrl, $caption);
            } elseif (count($carouselUrls) >= 2) {
                $res = $meta->publishInstagramCarousel((string) $acc->external_account_id, (string) $acc->access_token, $carouselUrls, $caption);
            } else {
                $res = $meta->publishInstagramPhoto((string) $acc->external_account_id, (string) $acc->access_token, (string) $imageUrl, $caption);
            }

            if ($res['success'] ?? false) {
                if ($platform === 'facebook' && $fbFirstCommentText && ! empty($res['external_post_id'])) {
                    $cmtRes = $meta->postFacebookComment((string) $acc->external_account_id, (string) $acc->access_token, (string) $res['external_post_id'], $fbFirstCommentText);
                    if ($cmtRes['success'] ?? false) {
                        $caps['_fb_first_comment_id'] = $cmtRes['comment_id'] ?? 'ok';
                        $campaign->update(['captions' => $caps]);
                    }
                }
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
            $campUpdates = [
                'status' => 'published',
                'approved_by' => $campaign->approved_by ?: auth()->id(),
                'approved_at' => $campaign->approved_at ?: now(),
            ];
            if ($videoUrl) {
                $campUpdates['social_video_delete_at'] = now()->addMinutes(30);
            }
            $campaign->update($campUpdates);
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
            app(UmkmBlastingService::class)->notifyOwnerPublished($campaign);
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

    public function activateUmkm(int $id)
    {
        $campaign = UmkmBlastCampaign::with('umkm')->findOrFail($id);
        $umkm = $campaign->umkm;
        if (! $umkm) {
            return redirect()->back()->with('error', 'Data UMKM untuk kampanye ini tidak ditemukan.');
        }

        $umkm->update([
            'status' => Umkm::STATUS_AKTIF,
            'is_verified' => true,
            'allow_social_promo' => true,
        ]);

        UmkmAdminLog::create([
            'umkm_id' => $umkm->id,
            'action' => 'activate',
            'actor' => auth()->user()?->name ?? 'admin',
            'notes' => "Diaktifkan 1-klik dari kartu kampanye Blasting #{$campaign->id}.",
        ]);

        return redirect()->back()->with('success', "UMKM \"{$umkm->nama_usaha}\" berhasil diaktifkan dan masuk antrean Giliran Adil.");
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
            'seasonal_hashtags' => 'nullable|string|max:255',
            'fb_first_comment_enabled' => 'nullable|boolean',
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
            'umkm_blast_admin_wa' => ($validated['umkm_blast_admin_wa'] ?? null) ?: null,
            'social_default_hashtags' => trim((string) ($validated['social_default_hashtags'] ?? '')) ?: null,
            'social_default_mentions' => trim((string) ($validated['social_default_mentions'] ?? '')) ?: null,
        ];
        if ($request->filled('umkm_ai_key')) {
            $data['umkm_ai_key'] = trim((string) $request->input('umkm_ai_key'));
        }

        $profile->update($data);
        app(ApplicationProfileService::class)->clearCache();

        $moduleSettings = app(ModuleSettingsService::class);
        $moduleSettings->set('umkm', 'seasonal_hashtags', trim((string) ($validated['seasonal_hashtags'] ?? '')), 'string', 'Tagar musiman/event aktif untuk Blasting UMKM');
        $moduleSettings->set('umkm', 'fb_first_comment_enabled', $request->boolean('fb_first_comment_enabled'), 'boolean', 'Taruh link FB di komentar pertama (anti link-penalty)');

        return redirect()->back()->with('success', 'Pengaturan AI Promosi UMKM, Tagar 4-Lapis & Komentar Pertama FB berhasil disimpan.');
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

        $tiktokKeyChanged = false;
        $tiktokMissingNewSecret = false;

        foreach ($defaults as $platform => $def) {
            if (! isset($validated['accounts'][$platform])) {
                continue;
            }
            $input = $validated['accounts'][$platform];
            $account = SocialMediaAccount::firstOrNew(['platform' => $platform]);

            $meta = array_merge($account->meta ?? [], ['url' => $account->meta['url'] ?? $def['url']]);
            if ($platform === 'tiktok') {
                $oldCk = trim((string) ($meta['client_key'] ?? ''));
                $ck = trim((string) ($input['client_key'] ?? ''));
                $cs = trim((string) ($input['client_secret'] ?? ''));

                if ($ck !== '' && $oldCk !== '' && $ck !== $oldCk) {
                    $tiktokKeyChanged = true;
                    if ($cs === '') {
                        $tiktokMissingNewSecret = true;
                    }
                    // Reset stale OAuth tokens from previous Sandbox/Production app to prevent client mismatch
                    $account->access_token = null;
                    $account->refresh_token = null;
                    $account->token_expires_at = null;
                    unset($meta['open_id'], $meta['oauth_scope'], $meta['connected_at']);
                    if ($account->id) {
                        Cache::forget('tiktok_proactive_refresh_fail:'.$account->id);
                    }
                }

                if ($ck !== '') {
                    $meta['client_key'] = $ck;
                }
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

        if ($tiktokKeyChanged) {
            $note = $tiktokMissingNewSecret
                ? 'Client Key TikTok diperbarui & token OAuth lama direset. Pastikan Anda juga mengisi Client Secret pasangan barunya lalu klik "Hubungkan TikTok via OAuth".'
                : 'Client Key & Secret TikTok diperbarui, token OAuth lama direset. Silakan klik "Hubungkan TikTok via OAuth" untuk mengaktifkan sesi Production.';

            return redirect()->back()->with('success', $note);
        }

        return redirect()->back()->with('success', 'Konfigurasi akun media sosial resmi berhasil disimpan.');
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
        $hasOverrides = $request->filled('external_account_id')
            || $request->filled('access_token')
            || $request->filled('audit_status');

        // Use real Eloquent model when no unsaved form overrides are supplied so auto-refreshed OAuth tokens persist cleanly
        $probe = (! $hasOverrides && $account)
            ? $account
            : ($account ? clone $account : new SocialMediaAccount(['platform' => $platform]));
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
                    'health' => $this->computeAccountTokenHealth($probe),
                ]);
            }
            if (empty($probe->access_token)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Token OAuth TikTok belum terhubung. Isi Client Key & Client Secret lalu klik "Hubungkan TikTok (OAuth)".',
                    'health' => $this->computeAccountTokenHealth($probe),
                ], 422);
            }

            $userRes = $tiktok->fetchUserInfo($probe);
            $freshProbe = (! $hasOverrides && $account) ? ($account->fresh() ?? $probe) : $probe;
            if (! ($userRes['success'] ?? false)) {
                $userRes['health'] = $this->computeAccountTokenHealth($freshProbe);

                return response()->json($userRes, 422);
            }

            $direct = $tiktok->canDirectPost($freshProbe) ? 'Direct Post Aktif (Approved)' : 'Upload ke Draf Inbox (video.upload)';

            return response()->json([
                'success' => true,
                'message' => ($userRes['message'] ?? 'TikTok terhubung.')." — {$direct}.{$saveReminder}",
                'health' => $this->computeAccountTokenHealth($freshProbe),
                'client_env' => $tiktok->detectClientEnvironment($freshProbe),
            ]);
        }

        $result = $meta->testConnection($probe);
        if (($result['success'] ?? false) && $saveReminder !== '') {
            $result['message'] = ($result['message'] ?? 'Terhubung.').$saveReminder;
        }
        $result['health'] = $this->computeAccountTokenHealth((! $hasOverrides && $account) ? ($account->fresh() ?? $probe) : $probe);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    /**
     * Compute consistent UI token health badge & metadata (Carbon 3 safe, TikTok refresh_token aware).
     *
     * @return array{state: string, label: string, top_label: string, bg: string, color: string, warn: ?string, meta_note: string}
     */
    protected function computeAccountTokenHealth(?SocialMediaAccount $acc): array
    {
        $isTikTok = ($acc?->platform ?? '') === 'tiktok';
        $ttModeLabel = match ($acc?->audit_status ?? 'manual_pack') {
            'approved' => 'Direct Post',
            'inbox_draft' => 'Draf Inbox',
            default => 'Mode WA',
        };

        if ($isTikTok && ($acc?->audit_status ?? 'manual_pack') === 'manual_pack') {
            return [
                'state' => 'manual',
                'label' => 'Mode WA',
                'top_label' => 'Mode WA',
                'bg' => '#f1f5f9',
                'color' => '#334155',
                'warn' => null,
                'meta_note' => $acc?->updated_at ? 'Diperbarui: '.$acc->updated_at->format('d M Y H:i') : 'Mode Paket WA Admin',
            ];
        }

        if (! $acc || empty($acc->access_token)) {
            return [
                'state' => 'missing',
                'label' => 'Belum Konek',
                'top_label' => 'Belum Konek',
                'bg' => '#f1f5f9',
                'color' => '#475569',
                'warn' => null,
                'meta_note' => 'Token belum dihubungkan',
            ];
        }

        $exp = $acc->token_expires_at ?? null;
        $hasRefresh = $isTikTok && ! empty($acc->refresh_token);

        if ($exp && $exp->isPast()) {
            return [
                'state' => 'expired',
                'label' => 'Token Kedaluwarsa',
                'top_label' => $isTikTok ? $ttModeLabel.' (Perlu Refresh)' : 'Token Kedaluwarsa',
                'bg' => '#fef2f2',
                'color' => '#991b1b',
                'warn' => $hasRefresh ? 'Sesi perlu disegarkan — klik Uji Koneksi' : 'Kedaluwarsa '.$exp->diffForHumans(),
                'meta_note' => 'Kedaluwarsa '.$exp->diffForHumans(),
            ];
        }

        // TikTok access_token lives 2-24h by design and auto-renews via 365-day refresh_token
        if (! $hasRefresh && $exp && (int) now()->diffInDays($exp, false) <= 7) {
            return [
                'state' => 'expiring',
                'label' => 'Segera Habis',
                'top_label' => 'Segera Habis',
                'bg' => '#fffbeb',
                'color' => '#92400e',
                'warn' => 'Berakhir '.$exp->format('d M Y'),
                'meta_note' => 'Berakhir '.$exp->format('d M Y'),
            ];
        }

        if ($acc->is_active) {
            $note = $hasRefresh
                ? 'OAuth aktif (Auto-refresh)'.($acc->updated_at ? ' · '.$acc->updated_at->format('d M H:i') : '')
                : ($acc->updated_at ? 'Diperbarui: '.$acc->updated_at->format('d M Y H:i') : 'Aktif');

            return [
                'state' => 'active',
                'label' => 'Aktif',
                'top_label' => $isTikTok ? $ttModeLabel : 'Aktif',
                'bg' => '#dcfce7',
                'color' => '#166534',
                'warn' => null,
                'meta_note' => $note,
            ];
        }

        return [
            'state' => 'ready',
            'label' => 'Token Siap',
            'top_label' => $isTikTok ? $ttModeLabel : 'Token Siap',
            'bg' => '#e0f2fe',
            'color' => '#075985',
            'warn' => null,
            'meta_note' => $acc->updated_at ? 'Diperbarui: '.$acc->updated_at->format('d M Y H:i') : 'Token tersimpan',
        ];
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

    /**
     * Prompt Studio: rakit prompt foto/video produk untuk aplikasi AI di luar sistem (JSON).
     */
    public function generatePrompt(Request $request, UmkmPromptGeneratorService $generator)
    {
        if (! config('umkm_prompt.enabled', true)) {
            return response()->json(['success' => false, 'message' => 'Prompt Studio sedang dinonaktifkan.'], 403);
        }

        $validated = $request->validate([
            'input_mode' => 'nullable|in:etalase,manual',
            'umkm_id' => 'nullable|string|exists:umkm,id',
            'umkm_product_id' => 'nullable|integer|exists:umkm_products,id',
            'campaign_id' => 'nullable|integer|exists:umkm_blast_campaigns,id',
            'manual_product_name' => 'required_if:input_mode,manual|nullable|string|max:80',
            'manual_business_name' => 'nullable|string|max:80',
            'manual_category' => 'nullable|in:'.implode(',', array_keys(UmkmPromptGeneratorService::categoryOptions())),
            'manual_description' => 'nullable|string|max:240',
            'manual_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'media_type' => 'required|in:image,video',
            'engine' => 'required|in:'.implode(',', array_keys((array) config('umkm_prompt.engines', []))),
            'aspect_ratio' => 'nullable|in:'.implode(',', UmkmPromptGeneratorService::ASPECTS),
            'style' => 'nullable|in:'.implode(',', array_keys(UmkmPromptGeneratorService::STYLES)),
            'camera_motion' => 'nullable|in:'.implode(',', array_keys(UmkmPromptGeneratorService::MOTIONS)),
            'duration' => 'nullable|in:5,8,10',
            'goal' => 'nullable|in:'.implode(',', array_keys(UmkmPromptGeneratorService::GOALS)),
            'audio_mode' => 'nullable|in:'.implode(',', array_keys(UmkmPromptGeneratorService::AUDIO_MODES)),
            'production_mode' => 'nullable|in:'.implode(',', array_keys(UmkmPromptGeneratorService::PRODUCTION_MODES)),
            'label_text' => 'nullable|string|max:60',
            'include_human' => 'nullable|boolean',
            'extra_notes' => 'nullable|string|max:300',
            'variants' => 'nullable|integer|min:1|max:3',
            'refine_with_ai' => 'nullable|boolean',
        ], [
            'manual_product_name.required_if' => 'Isi nama produk terlebih dahulu pada mode Input Manual.',
        ]);

        $isManual = ($validated['input_mode'] ?? 'etalase') === 'manual';
        $campaign = null;
        $product = null;

        if ($isManual) {
            $umkm = new Umkm([
                'id' => 'manual',
                'nama_usaha' => trim((string) ($validated['manual_business_name'] ?? '')) ?: 'UMKM Kecamatan Besuk',
                'jenis_usaha' => (string) ($validated['manual_category'] ?? 'lainnya'),
                'desa' => '',
                'deskripsi' => trim((string) ($validated['manual_description'] ?? '')),
            ]);
            $product = new UmkmProduct([
                'nama_produk' => trim((string) $validated['manual_product_name']),
                'deskripsi' => trim((string) ($validated['manual_description'] ?? '')),
            ]);
            if (! empty($validated['manual_category'])) {
                $validated['category_override'] = $validated['manual_category'];
            }
            if ($request->hasFile('manual_photo')) {
                $validated['manual_photo_abs'] = $request->file('manual_photo')->getRealPath();
                // Automatically enable AI Vision refinement when operator attaches a reference photo
                if (empty($validated['refine_with_ai'])) {
                    $validated['refine_with_ai'] = true;
                }
            }
        } else {
            $campaign = ! empty($validated['campaign_id'])
                ? UmkmBlastCampaign::with(['umkm', 'product'])->find($validated['campaign_id'])
                : null;
            $umkm = $campaign?->umkm ?? (! empty($validated['umkm_id']) ? Umkm::find($validated['umkm_id']) : null);
            if (! $umkm) {
                return response()->json(['success' => false, 'message' => 'Pilih UMKM terlebih dahulu atau gunakan mode Input Manual Cepat.'], 422);
            }

            if (! empty($validated['umkm_product_id'])) {
                $product = UmkmProduct::find($validated['umkm_product_id']);
                if (! $product || (string) $product->umkm_id !== (string) $umkm->id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Produk tidak sesuai dengan UMKM terpilih.',
                        'errors' => ['umkm_product_id' => ['Produk tidak sesuai dengan UMKM terpilih.']],
                    ], 422);
                }
            } elseif ($campaign?->product) {
                $product = $campaign->product;
            } else {
                $product = $umkm->products()->where('is_available', true)->first();
            }
        }

        $result = $generator->generate($validated, $umkm, $product, $campaign);
        if (is_array($result['reference_image'] ?? null)) {
            unset($result['reference_image']['path']);
        }

        $result['campaign'] = $campaign ? [
            'id' => $campaign->id,
            'title' => $campaign->title,
            'attach_url' => route('kecamatan.umkm.blasting.attach-media', $campaign->id),
        ] : null;
        $result['umkm'] = ['id' => $umkm->id, 'name' => $umkm->nama_usaha, 'desa' => $umkm->desa];

        if ($campaign) {
            $this->rememberPrompt($campaign, $result);
        }

        return response()->json($result);
    }

    /**
     * 5-Angle Product Image & Video Prompt Generator (5 scenes x 3s = 15s promo pack).
     */
    public function generateFiveAnglePrompt(Request $request, UmkmFiveAnglePromptService $service)
    {
        if (! config('umkm_prompt.enabled', true)) {
            return response()->json(['success' => false, 'message' => 'Prompt Studio sedang dinonaktifkan.'], 403);
        }

        $validated = $request->validate([
            'product_name' => 'required|string|max:80',
            'category' => 'required|in:'.implode(',', array_keys(UmkmFiveAnglePromptService::CATEGORIES)),
            'advantage' => 'nullable|string|max:140',
            'theme' => 'required|in:'.implode(',', array_keys(UmkmFiveAnglePromptService::THEMES)),
        ], [
            'product_name.required' => 'Isi nama produk terlebih dahulu.',
        ]);

        return response()->json($service->generate($validated));
    }

    /**
     * Langkah 3 Prompt Studio: unggah hasil dari aplikasi AI (video MP4 atau gambar poster) ke kampanye
     * tanpa membuat ulang caption.
     */
    public function attachMedia(Request $request, int $id)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $validated = $request->validate([
            'social_video' => 'nullable|file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:20480',
            'poster_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
            'poster_slot' => 'nullable|in:square,vertical',
            'ai_generated' => 'nullable|boolean',
        ], [
            'social_video.max' => 'Ukuran video maksimal 20 MB.',
            'poster_image.max' => 'Ukuran gambar maksimal 8 MB.',
        ]);

        if (! $request->hasFile('social_video') && ! $request->hasFile('poster_image')) {
            return redirect()->back()->with('error', 'Pilih file video atau gambar hasil aplikasi AI terlebih dahulu.');
        }

        $updates = [];
        $done = [];
        if ($request->hasFile('social_video')) {
            $this->safeDeleteStagingVideo($campaign->social_video_path);
            $storedVid = $this->storeSocialVideo($request->file('social_video'));
            $updates['social_video_path'] = $storedVid;
            $updates['social_video_delete_at'] = null;
            $caps = is_array($campaign->captions) ? $campaign->captions : [];
            $caps['_video_studio'] = array_merge(is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [], [
                'raw_video_path' => $storedVid,
                'render_status' => 'idle',
            ]);
            $updates['captions'] = $caps;
            $done[] = 'video medsos';
        }

        if ($request->hasFile('poster_image')) {
            $slot = ($validated['poster_slot'] ?? 'square') === 'vertical' ? 'vertical' : 'square';
            $realPath = $request->file('poster_image')->getRealPath();
            $imgInfo = @getimagesize($realPath);
            if (! $imgInfo || ($imgInfo[0] ?? 0) > 6000 || ($imgInfo[1] ?? 0) > 6000) {
                return redirect()->back()->with('error', 'Dimensi gambar terlalu besar (maksimal 6000x6000 piksel) atau file gambar tidak valid.');
            }
            $bytes = (string) file_get_contents($realPath);
            $img = @imagecreatefromstring($bytes);
            if (! $img) {
                return redirect()->back()->with('error', 'Gambar tidak dapat dibaca. Gunakan format JPG/PNG/WEBP.');
            }
            // Instagram API hanya menerima JPEG: konversi semua gambar ke JPEG.
            $canvas = imagecreatetruecolor(imagesx($img), imagesy($img));
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            imagecopy($canvas, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
            ob_start();
            imagejpeg($canvas, null, 90);
            $jpeg = (string) ob_get_clean();
            imagedestroy($img);
            imagedestroy($canvas);

            $rel = "umkm_blasts/{$campaign->id}/manual_{$slot}_".now()->format('YmdHis').'.jpg';
            Storage::disk('public')->makeDirectory("umkm_blasts/{$campaign->id}");
            Storage::disk('public')->put($rel, $jpeg);
            $updates[$slot === 'vertical' ? 'poster_vertical_path' : 'poster_square_path'] = $rel;
            $done[] = $slot === 'vertical' ? 'poster 9:16' : 'poster 1:1';
        }

        $caps = is_array($updates['captions'] ?? null) ? $updates['captions'] : ($campaign->captions ?? []);
        if ($request->boolean('ai_generated')) {
            $caps['_ai_media'] = true;
            $updates['captions'] = $caps;
        }

        $campaign->update($updates);

        $msg = 'Hasil aplikasi AI ('.implode(' & ', $done).') tersimpan di kampanye "'.$campaign->title.'".';
        if ($request->boolean('ai_generated')) {
            $msg .= ' Ingat aktifkan label "Konten AI" saat memposting di Instagram/TikTok.';
        }

        return redirect()->back()->with('success', $msg);
    }

    protected function safeDeleteStagingVideo(?string $path): void
    {
        if (! $path) {
            return;
        }
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        if (! str_starts_with($normalized, 'social_videos/') || str_contains($normalized, '..')) {
            return;
        }
        if (Storage::disk('public')->exists($normalized)) {
            Storage::disk('public')->delete($normalized);
        }
    }

    protected function storeSocialVideo(UploadedFile $file): string
    {
        $ext = strtolower($file->extension() ?: 'mp4');
        if (! in_array($ext, ['mp4', 'mov'], true)) {
            $ext = 'mp4';
        }

        return $file->storeAs('social_videos/umkm', Str::uuid().'.'.$ext, 'public');
    }

    /**
     * Simpan ringkasan prompt terakhir (maks N) di captions._media_prompts kampanye.
     *
     * @param  array<string, mixed>  $result
     */
    protected function rememberPrompt(UmkmBlastCampaign $campaign, array $result): void
    {
        $first = $result['variants'][0] ?? null;
        if (! $first) {
            return;
        }
        $caps = $campaign->captions ?? [];
        $history = is_array($caps['_media_prompts'] ?? null) ? $caps['_media_prompts'] : [];
        array_unshift($history, [
            'engine' => $result['engine'],
            'engine_label' => $result['engine_label'],
            'media_type' => $result['media_type'],
            'aspect_ratio' => $result['aspect_ratio'],
            'tier' => $result['tier'],
            'label' => $first['label'],
            'prompt' => $first['prompt'],
            'negative_prompt' => $first['negative_prompt'],
            'created_at' => now()->toIso8601String(),
            'user_id' => auth()->id(),
        ]);
        $caps['_media_prompts'] = array_slice($history, 0, max(1, (int) config('umkm_prompt.history_limit', 5)));
        $campaign->captions = $caps;
        $campaign->saveQuietly();
    }

    public function withdraw(Request $request, int $id, UmkmTakedownService $takedown)
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'product', 'targets'])->findOrFail($id);
        $validated = $request->validate([
            'reason_preset' => 'nullable|in:owner_request,out_of_stock,wrong_info,moderation,custom',
            'reason_note' => 'nullable|string|max:200',
            'attempt_api_delete' => 'nullable|boolean',
            'opt_out_umkm' => 'nullable|boolean',
            'deactivate_product' => 'nullable|boolean',
        ]);

        $presetText = UmkmTakedownService::REASON_PRESETS[$validated['reason_preset'] ?? ''] ?? '';
        $noteText = trim((string) ($validated['reason_note'] ?? ''));
        $reason = trim($presetText.($presetText !== '' && $noteText !== '' ? ' — ' : '').$noteText)
            ?: 'Penarikan promosi oleh Admin Kecamatan';

        $res = $takedown->withdrawCampaign(
            $campaign,
            'admin:'.(auth()->user()?->name ?? 'admin'),
            $reason,
            [
                'attempt_api_delete' => $request->boolean('attempt_api_delete', true),
                'opt_out_umkm' => $request->boolean('opt_out_umkm', false),
                'deactivate_product' => $request->boolean('deactivate_product', false),
                'notify_admin' => true,
            ]
        );

        $parts = ['Smart Link & tombol WA dimatikan'];
        if (! empty($res['auto_deleted'])) {
            $parts[] = 'Dihapus otomatis: '.implode(', ', $res['auto_deleted']);
        }
        if (! empty($res['manual_required'])) {
            $parts[] = 'Perlu hapus manual: '.implode(', ', array_column($res['manual_required'], 'platform'));
        }

        return redirect()->back()->with('success', "Promosi \"{$campaign->title}\" ditarik. ".implode(' · ', $parts).'.');
    }

    public function confirmManualTakedown(int $id, int $targetId, UmkmTakedownService $takedown)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $target = UmkmBlastTarget::where('campaign_id', $campaign->id)->findOrFail($targetId);

        $res = $takedown->confirmManualTargetDeleted(
            $campaign,
            $target,
            'admin:'.(auth()->user()?->name ?? 'admin')
        );

        $msg = $res['completed']
            ? "Penarikan manual {$target->platform} dikonfirmasi. Seluruh kanal kampanye \"{$campaign->title}\" tuntas 100%."
            : "Penarikan manual {$target->platform} dikonfirmasi. Masih tersisa {$res['remaining']} kanal manual.";

        return redirect()->back()->with('success', $msg);
    }

    public function destroy(int $id, UmkmBlastingService $blastingService)
    {
        $campaign = UmkmBlastCampaign::with('targets')->findOrFail($id);
        if (in_array($campaign->status, ['published', 'partial'], true)) {
            return redirect()->back()->with('error', 'Kampanye yang masih tayang tidak boleh dihapus permanen. Gunakan tombol "Tarik Promosi" terlebih dahulu.');
        }
        if ($campaign->status === 'withdrawn' && $campaign->hasPendingManualTakedown()) {
            return redirect()->back()->with('error', 'Selesaikan dulu konfirmasi hapus manual pada semua kanal sebelum menghapus riwayat kampanye.');
        }

        $title = $campaign->title;
        $blastingService->deleteCampaign($campaign);

        return redirect()->back()->with('success', "Riwayat & file kampanye \"{$title}\" berhasil dihapus permanen.");
    }

    /**
     * Studio Video (Tahap 1): Generate Gemini TTS WAV preview or store mic/uploaded audio.
     */
    public function videoStudioVoPreview(Request $request, int $id, UmkmVoiceOverService $voService)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $validated = $request->validate([
            'vo_source' => 'required|in:gemini_tts,mic_record,upload',
            'vo_script' => 'nullable|string|max:450',
            'vo_style' => 'nullable|in:ceria_kuliner,ramah_jelas,tegas_percaya',
            'vo_audio' => 'nullable|file|mimes:mp3,wav,m4a,webm,ogg,mp4|max:5120',
        ]);

        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        $studio = is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [];

        if ($validated['vo_source'] === 'gemini_tts') {
            $script = trim((string) ($validated['vo_script'] ?? ''));
            if ($script === '') {
                $script = $voService->buildDefaultScript($campaign, 10);
            }
            $res = $voService->synthesizeGeminiTts($script, (string) ($validated['vo_style'] ?? 'ceria_kuliner'), $campaign->id);
            if (! ($res['success'] ?? false)) {
                return response()->json($res, 422);
            }
            $this->safeDeleteStagingVideo($studio['vo_audio_path'] ?? null);
            $studio['vo_audio_path'] = $res['path'];
            $studio['vo_source'] = 'gemini_tts';
            $studio['vo_script'] = $script;
            $studio['vo_style'] = (string) ($validated['vo_style'] ?? 'ceria_kuliner');
            $caps['_video_studio'] = $studio;
            $campaign->update(['captions' => $caps]);

            return response()->json([
                'success' => true,
                'audio_url' => $res['url'],
                'audio_path' => $res['path'],
                'duration_est' => $res['duration_est'] ?? null,
                'script' => $script,
            ]);
        }

        if (! $request->hasFile('vo_audio')) {
            return response()->json(['success' => false, 'message' => 'Pilih atau rekam file audio terlebih dahulu.'], 422);
        }

        $savedPath = $voService->storeUploadedAudio($request->file('vo_audio'), $campaign->id);
        $this->safeDeleteStagingVideo($studio['vo_audio_path'] ?? null);
        $studio['vo_audio_path'] = $savedPath;
        $studio['vo_source'] = $validated['vo_source'];
        $caps['_video_studio'] = $studio;
        $campaign->update(['captions' => $caps]);

        return response()->json([
            'success' => true,
            'audio_url' => asset('storage/'.$savedPath),
            'audio_path' => $savedPath,
        ]);
    }

    /**
     * Studio Video (Tahap 2): Save raw video + overlay texts + VO config & dispatch async FFmpeg render job.
     */
    public function videoStudioRender(Request $request, int $id, UmkmVoiceOverService $voService)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $validated = $request->validate([
            'raw_video' => 'nullable|file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:20480',
            'vo_audio' => 'nullable|file|mimes:mp3,wav,m4a,webm,ogg,mp4|max:5120',
            'vo_source' => 'nullable|in:gemini_tts,mic_record,upload,none',
            'vo_script' => 'nullable|string|max:450',
            'vo_style' => 'nullable|in:ceria_kuliner,ramah_jelas,tegas_percaya',
            'text_style' => 'nullable|in:besuk_emerald,kuliner_warm,minimal_clean',
            'hook_text' => 'nullable|string|max:48',
            'info_text' => 'nullable|string|max:54',
            'cta_text' => 'nullable|string|max:54',
        ]);

        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        $studio = is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [];

        if ($request->hasFile('raw_video')) {
            $oldRaw = $studio['raw_video_path'] ?? null;
            $newRaw = $this->storeSocialVideo($request->file('raw_video'));
            if ($oldRaw && $oldRaw !== $campaign->social_video_path) {
                $this->safeDeleteStagingVideo($oldRaw);
            }
            $studio['raw_video_path'] = $newRaw;
        } elseif (empty($studio['raw_video_path']) && ! empty($campaign->social_video_path)) {
            $studio['raw_video_path'] = $campaign->social_video_path;
        }

        if (empty($studio['raw_video_path']) || ! Storage::disk('public')->exists($studio['raw_video_path'])) {
            return response()->json(['success' => false, 'message' => 'Unggah video MP4 mentah terlebih dahulu (maksimal 20 MB).'], 422);
        }

        $voSource = (string) ($validated['vo_source'] ?? ($studio['vo_source'] ?? 'none'));
        if ($voSource === 'none') {
            $studio['vo_audio_path'] = null;
        } elseif ($request->hasFile('vo_audio')) {
            $this->safeDeleteStagingVideo($studio['vo_audio_path'] ?? null);
            $studio['vo_audio_path'] = $voService->storeUploadedAudio($request->file('vo_audio'), $campaign->id);
        } elseif ($voSource === 'gemini_tts' && (empty($studio['vo_audio_path']) || ! Storage::disk('public')->exists((string) $studio['vo_audio_path']))) {
            $script = trim((string) ($validated['vo_script'] ?? $voService->buildDefaultScript($campaign, 10)));
            $ttsRes = $voService->synthesizeGeminiTts($script, (string) ($validated['vo_style'] ?? 'ceria_kuliner'), $campaign->id);
            if (! ($ttsRes['success'] ?? false)) {
                return response()->json($ttsRes, 422);
            }
            $studio['vo_audio_path'] = $ttsRes['path'];
        }

        $studio['vo_source'] = $voSource;
        $studio['vo_script'] = trim((string) ($validated['vo_script'] ?? ($studio['vo_script'] ?? '')));
        $studio['vo_style'] = (string) ($validated['vo_style'] ?? ($studio['vo_style'] ?? 'ceria_kuliner'));
        $studio['text_style'] = (string) ($validated['text_style'] ?? ($studio['text_style'] ?? 'besuk_emerald'));
        $studio['hook_text'] = trim((string) ($validated['hook_text'] ?? ''));
        $studio['info_text'] = trim((string) ($validated['info_text'] ?? ''));
        $studio['cta_text'] = trim((string) ($validated['cta_text'] ?? ''));
        $studio['render_status'] = 'queued';
        $studio['render_error'] = null;

        $caps['_video_studio'] = $studio;
        $campaign->update(['captions' => $caps]);

        RenderUmkmPromoVideoJob::dispatch($campaign->id);

        return response()->json([
            'success' => true,
            'status' => 'queued',
            'message' => 'Render video (VO & Teks) masuk antrean background. Tunggu ±15–25 detik.',
        ]);
    }

    public function videoStudioStatus(int $id)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $studio = is_array(($campaign->captions ?? [])['_video_studio'] ?? null)
            ? $campaign->captions['_video_studio']
            : [];

        $ver = $campaign->updated_at?->timestamp ?? time();

        return response()->json([
            'status' => (string) ($studio['render_status'] ?? 'idle'),
            'error' => $studio['render_error'] ?? null,
            'rendered_at' => $studio['rendered_at'] ?? null,
            'duration_sec' => $studio['duration_sec'] ?? null,
            'video_url' => $campaign->social_video_path ? asset('storage/'.$campaign->social_video_path).'?v='.$ver : null,
            'raw_video_url' => ! empty($studio['raw_video_path']) ? asset('storage/'.$studio['raw_video_path']) : null,
            'vo_audio_url' => ! empty($studio['vo_audio_path']) ? asset('storage/'.$studio['vo_audio_path']) : null,
        ]);
    }

    public function videoStudioResetRaw(int $id)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        $studio = is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [];
        $rawPath = (string) ($studio['raw_video_path'] ?? '');

        if ($rawPath !== '' && Storage::disk('public')->exists($rawPath)) {
            $prev = (string) ($campaign->social_video_path ?? '');
            if ($prev !== '' && $prev !== $rawPath && str_starts_with($prev, 'social_videos/rendered/')) {
                Storage::disk('public')->delete($prev);
            }
            $studio['render_status'] = 'idle';
            $studio['render_error'] = null;
            $caps['_video_studio'] = $studio;
            $campaign->update([
                'social_video_path' => $rawPath,
                'captions' => $caps,
            ]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Curate multi-photo campaign: promote chosen slide to primary (FB, Slide #1 IG/TikTok & Etalase product photo).
     */
    public function selectPrimarySlide(int $id, int $index, UmkmPosterService $posterService)
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'product'])->findOrFail($id);
        if (in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return redirect()->back()->with('error', 'Kampanye yang sudah ditarik tidak dapat diubah.');
        }

        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        if (($caps['_campaign_type'] ?? '') === 'weekly_compilation') {
            return redirect()->back()->with('error', 'Urutan slide Kompilasi Mingguan bersifat tetap.');
        }

        $slides = array_values(is_array($caps['_carousel_slides'] ?? null) ? $caps['_carousel_slides'] : []);
        if (! isset($slides[$index])) {
            return redirect()->back()->with('error', 'Slide foto tidak ditemukan.');
        }

        $chosenRel = ltrim(str_replace('\\', '/', (string) $slides[$index]), '/');
        $allowedPrefix = "umkm_blasts/{$campaign->id}/";
        if (! str_starts_with($chosenRel, $allowedPrefix) || str_contains($chosenRel, '..') || ! Storage::disk('public')->exists($chosenRel)) {
            return redirect()->back()->with('error', 'File foto slide tidak valid.');
        }

        // Move chosen slide to index 0
        unset($slides[$index]);
        array_unshift($slides, $chosenRel);
        $caps['_carousel_slides'] = array_values($slides);

        $chosenAbs = Storage::disk('public')->path($chosenRel);
        if ($campaign->umkm) {
            $posters = $posterService->generatePosters(
                $campaign->umkm,
                $campaign->product,
                $campaign->id,
                UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
                $chosenAbs
            );
            $campaign->poster_square_path = $posters['square'];
            $campaign->poster_vertical_path = $posters['vertical'];

            // Sync curated best photo to Etalase product so Etalase matches the promoted primary photo
            if ($campaign->product) {
                $prevFoto = ltrim(str_replace('\\', '/', (string) ($campaign->product->foto_produk ?? '')), '/');
                $etalaseRel = "umkm/usaha/curated_{$campaign->product->id}_".now()->format('YmdHis').'.jpg';
                Storage::disk('public')->makeDirectory('umkm/usaha');
                Storage::disk('public')->put($etalaseRel, (string) file_get_contents($chosenAbs));
                $campaign->product->update(['foto_produk' => $etalaseRel]);
                if (str_starts_with($prevFoto, "umkm/usaha/curated_{$campaign->product->id}_") && ! str_contains($prevFoto, '..') && Storage::disk('public')->exists($prevFoto)) {
                    Storage::disk('public')->delete($prevFoto);
                }
            }
        }

        $campaign->captions = $caps;
        $campaign->save();

        return redirect()->back()->with('success', 'Foto terpilih berhasil dijadikan Foto Utama (FB, Slide #1 IG/TikTok & Etalase UMKM).');
    }

    /**
     * Curate multi-photo campaign: remove an unwanted/blurry slide from the carousel.
     */
    public function removeSlide(int $id, int $index, UmkmPosterService $posterService)
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'product'])->findOrFail($id);
        if (in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return redirect()->back()->with('error', 'Kampanye yang sudah ditarik tidak dapat diubah.');
        }

        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        if (($caps['_campaign_type'] ?? '') === 'weekly_compilation') {
            return redirect()->back()->with('error', 'Slide Kompilasi Mingguan tidak dapat dihapus satuan.');
        }

        $slides = array_values(is_array($caps['_carousel_slides'] ?? null) ? $caps['_carousel_slides'] : []);
        if (! isset($slides[$index])) {
            return redirect()->back()->with('error', 'Slide foto tidak ditemukan.');
        }

        $removedRel = ltrim(str_replace('\\', '/', (string) $slides[$index]), '/');
        $allowedPrefix = "umkm_blasts/{$campaign->id}/";
        if (str_starts_with($removedRel, $allowedPrefix) && ! str_contains($removedRel, '..') && Storage::disk('public')->exists($removedRel)) {
            Storage::disk('public')->delete($removedRel);
        }

        unset($slides[$index]);
        $slides = array_values($slides);

        // If primary slide was removed and another slide remains, promote new slide #0
        if ($index === 0 && ! empty($slides) && $campaign->umkm) {
            $nextRel = ltrim(str_replace('\\', '/', (string) $slides[0]), '/');
            if (str_starts_with($nextRel, $allowedPrefix) && ! str_contains($nextRel, '..') && Storage::disk('public')->exists($nextRel)) {
                $posters = $posterService->generatePosters(
                    $campaign->umkm,
                    $campaign->product,
                    $campaign->id,
                    UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
                    Storage::disk('public')->path($nextRel)
                );
                $campaign->poster_square_path = $posters['square'];
                $campaign->poster_vertical_path = $posters['vertical'];
            }
        }

        // Carousel requires >= 2 slides; if only 1 remains, collapse back to clean single photo
        $caps['_carousel_slides'] = count($slides) >= 2 ? $slides : [];
        $campaign->captions = $caps;
        $campaign->save();

        return redirect()->back()->with('success', 'Foto berhasil dihapus dari rangkaian slide kampanye.');
    }
}
