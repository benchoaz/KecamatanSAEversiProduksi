<?php

namespace App\Http\Controllers\Kecamatan;

use App\Helpers\YoutubeHelper;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Berita;
use App\Models\Desa;
use App\Models\NewsBanner;
use App\Models\NewsDistributionLog;
use App\Models\NewsDistributionTarget;
use App\Models\SocialMediaAccount;
use App\Services\News\NewsAiWriterService;
use App\Services\News\NewsDistributionOrchestrator;
use App\Services\News\NewsGalleryService;
use App\Services\News\NewsSocialCopyService;
use App\Services\SocialMedia\AttractiveCopyStyleService;
use App\Services\SocialMedia\CombinedChannelAnalyticsService;
use App\Traits\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BeritaController extends Controller
{
    use ImageOptimizer;

    /**
     * List semua berita untuk dashboard internal.
     */
    public function index(Request $request)
    {
        $activeTab = $request->get('tab', 'news');
        $sourceFilter = $request->get('source', 'all');
        $statusFilter = $request->get('status', 'all');
        $kategoriFilter = trim((string) $request->get('kategori', ''));
        $search = trim((string) $request->get('q', ''));
        $desaCount = Desa::count();

        $query = Berita::with(['author', 'desa', 'distributionLogs', 'latestVideoRender'])->latest();

        if ($activeTab === 'news') {
            if ($sourceFilter === 'kecamatan') {
                $query->whereNull('desa_id');
            } elseif ($sourceFilter === 'desa') {
                $query->whereNotNull('desa_id');
            }
            if (in_array($statusFilter, ['published', 'scheduled', 'draft'], true)) {
                $query->where('status', $statusFilter);
            }
            if ($kategoriFilter !== '') {
                $query->where('kategori', $kategoriFilter);
            }
            if ($search !== '') {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($q) use ($like) {
                    $q->where('judul', 'like', $like)
                        ->orWhere('ringkasan', 'like', $like);
                });
            }
        }

        $berita = $query->paginate(10)->appends([
            'tab' => $activeTab,
            'source' => $sourceFilter,
            'status' => $statusFilter,
            'kategori' => $kategoriFilter,
            'q' => $search,
        ]);

        $banners = [];
        if ($activeTab === 'banners') {
            $banners = NewsBanner::with('creator')->latest()->get();
        }

        $combinedChannelStats = $activeTab === 'news'
            ? app(CombinedChannelAnalyticsService::class)->summary(30)
            : [];

        return view('kecamatan.berita.index', compact(
            'berita', 'banners', 'activeTab', 'sourceFilter',
            'statusFilter', 'kategoriFilter', 'search', 'desaCount', 'combinedChannelStats'
        ));
    }

    public function create()
    {
        $this->authorize('create', Berita::class);

        $websiteTargets = NewsDistributionTarget::where('is_active', true)
            ->orderByDesc('is_default_selected')
            ->orderBy('name')
            ->get();

        $socialAccounts = SocialMediaAccount::where('is_active', true)
            ->orderBy('platform')
            ->get();
        $accountHealthMap = $this->buildAccountHealthMap($socialAccounts);

        return view('kecamatan.berita.create', compact('websiteTargets', 'socialAccounts', 'accountHealthMap'));
    }

    /**
     * Endpoint AI Co-Writer 5W+1H untuk Web Composer.
     */
    public function aiCompose(Request $request, NewsAiWriterService $aiWriter)
    {
        $this->authorize('create', Berita::class);

        $validated = $request->validate([
            'raw_notes' => 'nullable|string|max:6000',
            'what' => 'nullable|string|max:1000',
            'who' => 'nullable|string|max:1000',
            'when' => 'nullable|string|max:500',
            'where' => 'nullable|string|max:500',
            'why' => 'nullable|string|max:1000',
            'how' => 'nullable|string|max:2000',
            'direct_quotes' => 'nullable|string|max:1500',
            'kategori' => 'nullable|string|max:100',
            'custom_hashtags' => 'nullable|string|max:300',
            'revision_note' => 'nullable|string|max:1000',
            'copy_style' => 'nullable|in:atraktif,cepat_video,cerita,resmi',
            'media_type' => 'nullable|in:single_photo,carousel,video',
            'social_only' => 'nullable|boolean',
        ]);

        $hasAnyInput = collect(['raw_notes', 'what', 'who', 'when', 'where', 'why', 'how'])
            ->contains(fn ($k) => ! empty(trim((string) ($validated[$k] ?? ''))));

        if (! $hasAnyInput) {
            return response()->json([
                'success' => false,
                'message' => 'Isi minimal catatan mentah atau salah satu unsur 5W+1H terlebih dahulu.',
            ], 422);
        }

        try {
            $result = $aiWriter->compose($validated);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Susun caption & tagar multi-platform (FB, IG, TikTok) untuk berita manual maupun edit.
     */
    public function generateSocialCopy(Request $request, NewsSocialCopyService $copyService)
    {
        abort_unless(
            $request->user()?->can('create', Berita::class)
            || $request->user()?->can('update', new Berita),
            403
        );

        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'ringkasan' => 'nullable|string|max:500',
            'konten' => 'nullable|string|max:20000',
            'kategori' => 'nullable|string|max:100',
            'custom_hashtags' => 'nullable|string|max:300',
            'fb_first_comment' => 'nullable|boolean',
            'copy_style' => 'nullable|in:atraktif,cepat_video,cerita,resmi',
            'media_type' => 'nullable|in:single_photo,carousel,video',
            'social_only' => 'nullable|boolean',
        ]);

        try {
            $result = $copyService->generate($validated, allowAi: true);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyusun caption otomatis: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Simpan berita baru.
     */
    public function store(Request $request, NewsDistributionOrchestrator $orchestrator)
    {
        $this->authorize('create', Berita::class);
        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'ringkasan' => 'nullable|string|max:500',
            'konten' => 'required|string',
            'kategori' => 'required|string',
            'thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:15360', // foto HP; dikompres otomatis saat disimpan
            'youtube_url' => 'nullable|url|max:255',
            'social_video' => 'nullable|file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:20480',
            'gallery_images' => 'nullable|array|max:12',
            'gallery_images.*' => 'image|mimes:jpeg,png,jpg,webp|max:15360',
            'video_clips' => 'nullable|array|max:2',
            'video_clips.*' => 'file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:25600',
            'status' => 'required|in:draft,scheduled,published',
            'published_at' => 'nullable|date',
            'scheduled_at' => 'nullable|date',
            'five_w_one_h' => 'nullable|array',
            'social_captions' => 'nullable|array',
            'website_target_ids' => 'nullable|array',
            'website_target_ids.*' => 'integer|exists:news_distribution_targets,id',
            'social_account_ids' => 'nullable|array',
            'social_account_ids.*' => 'integer|exists:social_media_accounts,id',
            'target_categories' => 'nullable|array',
            'social_only' => 'nullable|boolean',
            'copy_style' => 'nullable|in:atraktif,cepat_video,cerita,resmi',
        ]);

        if (! empty($validated['youtube_url']) && ! YoutubeHelper::extractId($validated['youtube_url'])) {
            return back()->withInput()->withErrors(['youtube_url' => 'Tautan YouTube tidak valid. Gunakan link youtube.com/watch?v=..., youtu.be/..., atau youtube.com/shorts/...']);
        }

        $isSocialOnly = $request->boolean('social_only');
        if ($isSocialOnly && ! $request->filled('social_account_ids')) {
            return back()->withInput()->withErrors(['social_account_ids' => 'Pilih minimal 1 akun media sosial untuk mode Khusus Media Sosial.']);
        }

        if ($request->hasFile('thumbnail')) {
            $path = $this->optimizeAndStore($request->file('thumbnail'), 'berita/thumbnails');
            $validated['thumbnail'] = $path;
        }

        if ($request->hasFile('social_video')) {
            $vFile = $request->file('social_video');
            $vExt = strtolower($vFile->extension() ?: 'mp4');
            if (! in_array($vExt, ['mp4', 'mov'], true)) {
                $vExt = 'mp4';
            }
            $validated['social_video_path'] = $vFile->storeAs('social_videos/berita', Str::uuid().'.'.$vExt, 'public');
        }

        $validated['author_id'] = auth()->id();
        $validated['input_channel'] = 'web';
        $validated['slug'] = Str::slug($validated['judul']).'-'.Str::random(5);

        if ($isSocialOnly) {
            $validated['status'] = 'draft';
            $validated['published_at'] = null;
        } elseif ($validated['status'] === 'published' && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $gallerySvc = app(NewsGalleryService::class);
        $galleryPaths = $gallerySvc->syncGalleryImages($request);
        if (! empty($galleryPaths)) {
            $validated['gallery_images'] = $galleryPaths;
        }

        $beritaData = Arr::except($validated, ['website_target_ids', 'social_account_ids', 'target_categories', 'social_video', 'gallery_images', 'video_clips', 'social_only', 'copy_style']);
        if (! empty($galleryPaths)) {
            $beritaData['gallery_images'] = $galleryPaths;
        }

        $capsBase = is_array($beritaData['social_captions'] ?? null) ? $beritaData['social_captions'] : [];
        $capsBase = $gallerySvc->syncVideoClips($request, $capsBase);
        $beritaData['social_captions'] = $capsBase;

        if ($validated['status'] === 'scheduled' && ! $isSocialOnly) {
            $beritaData['scheduled_at'] = $request->filled('scheduled_at') ? $request->date('scheduled_at') : now()->addHour();
            $beritaData['social_captions']['_target_prefs'] = [
                'publish_internal_web' => true,
                'website_ids' => array_values(array_map('intval', $request->input('website_target_ids', []))),
                'social_ids' => array_values(array_map('intval', $request->input('social_account_ids', []))),
            ];
        }

        $mediaType = app(AttractiveCopyStyleService::class)->detectMediaType(! empty($beritaData['social_video_path']), (! empty($beritaData['thumbnail']) ? 1 : 0) + count($galleryPaths));
        if (($beritaData['status'] === 'published' || $isSocialOnly) && $request->filled('social_account_ids')) {
            $beritaData['social_captions'] = $this->ensureSocialCaptions($beritaData, allowAi: false, copyStyle: $validated['copy_style'] ?? null, mediaType: $mediaType, socialOnly: $isSocialOnly);
        }

        if ($isSocialOnly) {
            $caps = is_array($beritaData['social_captions'] ?? null) ? $beritaData['social_captions'] : [];
            $caps['_publish_mode'] = 'social_only';
            $caps['_target_prefs'] = [
                'publish_internal_web' => false,
                'website_ids' => [],
                'social_ids' => array_values(array_map('intval', $request->input('social_account_ids', []))),
            ];
            $beritaData['social_captions'] = $caps;
        }

        $berita = Berita::create($beritaData);

        $this->logAudit('create', $berita);

        $dispatchedCount = 0;
        if ($isSocialOnly) {
            $logs = $orchestrator->dispatchForBerita(
                $berita,
                [],
                $request->input('social_account_ids', []),
                []
            );
            $dispatchedCount = count($logs);
        } elseif ($berita->status === 'published') {
            $logs = $orchestrator->dispatchForBerita(
                $berita,
                $request->input('website_target_ids', []),
                $request->input('social_account_ids', []),
                ['target_categories' => $request->input('target_categories', [])]
            );
            $dispatchedCount = count($logs);
        }

        $msg = $isSocialOnly
            ? 'Konten khusus media sosial tersimpan (tidak tayang di halaman Berita Website).'
            : 'Berita berhasil dibuat.';
        if ($dispatchedCount > 0) {
            $msg .= " Distribusi ke {$dispatchedCount} kanal tujuan telah dijadwalkan.";

            return redirect()->route('kecamatan.berita.edit', $berita->id)->with('success', $msg);
        }

        return redirect()->route('kecamatan.berita.index')->with('success', $msg);
    }

    /**
     * Form edit berita.
     */
    public function edit($id)
    {
        $berita = Berita::with(['distributionLogs', 'latestVideoRender', 'desa'])->findOrFail($id);
        $this->authorize('update', $berita);

        $websiteTargets = NewsDistributionTarget::where('is_active', true)
            ->orderByDesc('is_default_selected')
            ->orderBy('name')
            ->get();

        $socialAccounts = SocialMediaAccount::where('is_active', true)
            ->orderBy('platform')
            ->get();
        $accountHealthMap = $this->buildAccountHealthMap($socialAccounts);

        return view('kecamatan.berita.edit', compact('berita', 'websiteTargets', 'socialAccounts', 'accountHealthMap'));
    }

    /**
     * Update berita.
     */
    public function update(Request $request, $id, NewsDistributionOrchestrator $orchestrator)
    {
        $berita = Berita::findOrFail($id);
        $this->authorize('update', $berita);

        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'ringkasan' => 'nullable|string|max:500',
            'konten' => 'required|string',
            'kategori' => 'required|string',
            'thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:15360', // foto HP; dikompres otomatis saat disimpan
            'youtube_url' => 'nullable|url|max:255',
            'social_video' => 'nullable|file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:20480',
            'gallery_images' => 'nullable|array|max:12',
            'gallery_images.*' => 'image|mimes:jpeg,png,jpg,webp|max:15360',
            'video_clips' => 'nullable|array|max:2',
            'video_clips.*' => 'file|mimetypes:video/mp4,video/quicktime|mimes:mp4,mov|max:25600',
            'status' => 'required|in:draft,scheduled,published',
            'published_at' => 'nullable|date',
            'scheduled_at' => 'nullable|date',
            'five_w_one_h' => 'nullable|array',
            'social_captions' => 'nullable|array',
            'website_target_ids' => 'nullable|array',
            'website_target_ids.*' => 'integer|exists:news_distribution_targets,id',
            'social_account_ids' => 'nullable|array',
            'social_account_ids.*' => 'integer|exists:social_media_accounts,id',
            'target_categories' => 'nullable|array',
            'social_only' => 'nullable|boolean',
            'copy_style' => 'nullable|in:atraktif,cepat_video,cerita,resmi',
        ]);

        if (! empty($validated['youtube_url']) && ! YoutubeHelper::extractId($validated['youtube_url'])) {
            return back()->withInput()->withErrors(['youtube_url' => 'Tautan YouTube tidak valid. Gunakan link youtube.com/watch?v=..., youtu.be/..., atau youtube.com/shorts/...']);
        }

        $isSocialOnly = $request->boolean('social_only');
        if ($isSocialOnly && ! $request->filled('social_account_ids')) {
            return back()->withInput()->withErrors(['social_account_ids' => 'Pilih minimal 1 akun media sosial untuk mode Khusus Media Sosial.']);
        }

        if ($request->hasFile('thumbnail')) {
            // Hapus thumbnail lama jika ada
            if ($berita->thumbnail) {
                Storage::disk('public')->delete($berita->thumbnail);
            }
            $path = $this->optimizeAndStore($request->file('thumbnail'), 'berita/thumbnails');
            $validated['thumbnail'] = $path;
        }

        if ($request->hasFile('social_video')) {
            if ($berita->social_video_path && str_starts_with($berita->social_video_path, 'social_videos/')) {
                Storage::disk('public')->delete($berita->social_video_path);
            }
            $vFile = $request->file('social_video');
            $vExt = strtolower($vFile->extension() ?: 'mp4');
            if (! in_array($vExt, ['mp4', 'mov'], true)) {
                $vExt = 'mp4';
            }
            $validated['social_video_path'] = $vFile->storeAs('social_videos/berita', Str::uuid().'.'.$vExt, 'public');
            $validated['social_video_delete_at'] = null;
        }

        if ($isSocialOnly) {
            $validated['status'] = 'draft';
            $validated['published_at'] = null;
        } elseif ($validated['status'] === 'published' && ! $berita->published_at && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $gallerySvc = app(NewsGalleryService::class);
        $galleryPaths = $gallerySvc->syncGalleryImages($request, $berita);

        $oldValues = $berita->getOriginal();
        $beritaData = Arr::except($validated, ['website_target_ids', 'social_account_ids', 'target_categories', 'social_video', 'gallery_images', 'video_clips', 'social_only', 'copy_style']);
        $beritaData['gallery_images'] = $galleryPaths;

        $existingCaps = is_array($berita->social_captions) ? $berita->social_captions : [];
        $incomingCaps = is_array($beritaData['social_captions'] ?? null) ? $beritaData['social_captions'] : [];
        $mergedCaps = $gallerySvc->syncVideoClips($request, array_merge($existingCaps, $incomingCaps));
        $beritaData['social_captions'] = $mergedCaps;

        if ($validated['status'] === 'scheduled' && ! $isSocialOnly) {
            $beritaData['scheduled_at'] = $request->filled('scheduled_at') ? $request->date('scheduled_at') : ($berita->scheduled_at ?: now()->addHour());
            $beritaData['social_captions']['_target_prefs'] = [
                'publish_internal_web' => true,
                'website_ids' => array_values(array_map('intval', $request->input('website_target_ids', []))),
                'social_ids' => array_values(array_map('intval', $request->input('social_account_ids', []))),
            ];
        }

        $hasVid = ! empty($beritaData['social_video_path'] ?? $berita->social_video_path);
        $photoCount = (! empty($beritaData['thumbnail'] ?? $berita->thumbnail) ? 1 : 0) + count($galleryPaths);
        $mediaType = app(AttractiveCopyStyleService::class)->detectMediaType($hasVid, $photoCount);

        if (($beritaData['status'] === 'published' || $isSocialOnly) && $request->filled('social_account_ids')) {
            $mergedForCheck = array_merge([
                'judul' => $berita->judul,
                'ringkasan' => $berita->ringkasan,
                'konten' => $berita->konten,
                'kategori' => $berita->kategori,
                'social_captions' => $berita->social_captions,
            ], $beritaData);
            $beritaData['social_captions'] = $this->ensureSocialCaptions($mergedForCheck, allowAi: false, copyStyle: $validated['copy_style'] ?? null, mediaType: $mediaType, socialOnly: $isSocialOnly);
        }

        if ($isSocialOnly) {
            $caps = is_array($beritaData['social_captions'] ?? $berita->social_captions)
                ? ($beritaData['social_captions'] ?? $berita->social_captions)
                : [];
            $caps['_publish_mode'] = 'social_only';
            $caps['_target_prefs'] = [
                'publish_internal_web' => false,
                'website_ids' => [],
                'social_ids' => array_values(array_map('intval', $request->input('social_account_ids', []))),
            ];
            $beritaData['social_captions'] = $caps;
        }

        $berita->update($beritaData);

        $this->logAudit('update', $berita, $oldValues);

        $dispatchedCount = 0;
        if ($isSocialOnly) {
            $logs = $orchestrator->dispatchForBerita(
                $berita,
                [],
                $request->input('social_account_ids', []),
                []
            );
            $dispatchedCount = count($logs);
        } elseif ($berita->status === 'published' && ($request->filled('website_target_ids') || $request->filled('social_account_ids'))) {
            $logs = $orchestrator->dispatchForBerita(
                $berita,
                $request->input('website_target_ids', []),
                $request->input('social_account_ids', []),
                ['target_categories' => $request->input('target_categories', [])]
            );
            $dispatchedCount = count($logs);
        }

        $msg = 'Berita berhasil diperbarui.';
        if ($dispatchedCount > 0) {
            $msg .= " Distribusi ke {$dispatchedCount} kanal tujuan telah diproses.";

            return redirect()->route('kecamatan.berita.edit', $berita->id)->with('success', $msg);
        }

        return redirect()->route('kecamatan.berita.index')->with('success', $msg);
    }

    /**
     * Kirim ulang (retry) 1 target distribusi yang gagal secara langsung.
     */
    public function retryDistribution($logId, NewsDistributionOrchestrator $orchestrator)
    {
        $log = NewsDistributionLog::with('berita')->findOrFail($logId);
        if ($log->berita) {
            $this->authorize('update', $log->berita);
        }

        $updated = $orchestrator->executeLog($log);

        if ($updated->status === NewsDistributionLog::STATUS_PUBLISHED) {
            return back()->with('success', "Berhasil dikirim ulang ke {$updated->target_name_snapshot}.");
        }

        return back()->with('error', "Gagal kirim ulang ke {$updated->target_name_snapshot}: ".($updated->error_message ?: 'Kesalahan tidak diketahui.'));
    }

    /**
     * Isi otomatis social_captions secara deterministik bila operator langsung terbit ke medsos tanpa menyusun caption.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function ensureSocialCaptions(
        array $data,
        bool $allowAi = false,
        ?string $copyStyle = null,
        string $mediaType = AttractiveCopyStyleService::MEDIA_SINGLE_PHOTO,
        bool $socialOnly = false
    ): array {
        $existing = is_array($data['social_captions'] ?? null) ? $data['social_captions'] : [];
        $hasAny = trim((string) ($existing['facebook'] ?? '')) !== ''
            || trim((string) ($existing['instagram'] ?? '')) !== ''
            || trim((string) ($existing['tiktok'] ?? '')) !== '';

        if ($hasAny) {
            if (array_key_exists('fb_first_comment', $existing)) {
                $existing['fb_first_comment'] = filter_var($existing['fb_first_comment'], FILTER_VALIDATE_BOOLEAN);
            }

            return $existing;
        }

        $generated = app(NewsSocialCopyService::class)->generate([
            'judul' => (string) ($data['judul'] ?? ''),
            'ringkasan' => (string) ($data['ringkasan'] ?? ''),
            'konten' => (string) ($data['konten'] ?? ''),
            'kategori' => (string) ($data['kategori'] ?? 'Pemerintahan'),
            'copy_style' => $copyStyle ?? ($existing['copy_style'] ?? null),
            'media_type' => $mediaType,
            'social_only' => $socialOnly,
            'fb_first_comment' => ! $socialOnly && (! array_key_exists('fb_first_comment', $existing) || filter_var($existing['fb_first_comment'], FILTER_VALIDATE_BOOLEAN)),
        ], $allowAi);

        return array_merge($existing, [
            'facebook' => $generated['facebook'],
            'instagram' => $generated['instagram'],
            'tiktok' => $generated['tiktok'],
            'tiktok_title' => $generated['tiktok_title'],
            'video_cover_hook' => $generated['video_cover_hook'],
            'copy_style' => $generated['copy_style'],
            'media_type' => $generated['media_type'],
            'fb_first_comment' => $generated['fb_first_comment'],
        ]);
    }

    /**
     * Soft delete berita (Arsip).
     */
    public function destroy($id)
    {
        $berita = Berita::findOrFail($id);
        $this->authorize('delete', $berita);
        $berita->delete();

        $this->logAudit('archive', $berita);

        return redirect()->route('kecamatan.berita.index')->with('success', 'Berita berhasil diarsipkan.');
    }

    /**
     * Permanent delete berita (Hapus Selamanya).
     * HANYA Super Admin.
     */
    public function forceDestroy($id)
    {
        $berita = Berita::withTrashed()->findOrFail($id);
        $this->authorize('forceDelete', $berita);

        // Hapus file thumbnail jika ada
        if ($berita->thumbnail) {
            Storage::disk('public')->delete($berita->thumbnail);
        }

        $this->logAudit('permanent_delete', $berita);

        $berita->forceDelete();

        return redirect()->route('kecamatan.berita.index')->with('success', 'Berita berhasil dihapus secara permanen.');
    }

    /**
     * Toggle status publish/draft.
     */
    public function toggleStatus($id)
    {
        $berita = Berita::findOrFail($id);
        $this->authorize('update', $berita);
        $newStatus = $berita->status === 'published' ? 'draft' : 'published';

        $updateData = ['status' => $newStatus];
        if ($newStatus === 'published' && ! $berita->published_at) {
            $updateData['published_at'] = now();
        }

        $oldValues = $berita->getOriginal();
        $berita->update($updateData);

        $this->logAudit('toggle_status', $berita, $oldValues);

        return back()->with('success', "Status berita berhasil diubah menjadi $newStatus.");
    }

    /**
     * Sinkronisasi manual berita dari portal Tatadesa 17 desa.
     */
    public function syncDesaNews()
    {
        set_time_limit(180);

        try {
            Artisan::call('scrape:desa-news');
            $desaCount = Desa::count();

            return redirect()->route('kecamatan.berita.index')
                ->with('success', "Sinkronisasi berita dari {$desaCount} desa berhasil dijalankan.");
        } catch (\Throwable $e) {
            return redirect()->route('kecamatan.berita.index')
                ->with('error', 'Gagal menarik berita desa: '.$e->getMessage());
        }
    }

    /**
     * Peta status kesehatan token akun medsos (Carbon 3 safe) untuk indikator checkbox form Berita.
     *
     * @param  Collection<int, SocialMediaAccount>  $accounts
     * @return array<int, array{label: string, class: string}>
     */
    private function buildAccountHealthMap($accounts): array
    {
        $map = [];
        foreach ($accounts as $acc) {
            $hasRefresh = strtolower((string) $acc->platform) === 'tiktok' && ! empty($acc->refresh_token);
            if (empty($acc->access_token)) {
                $map[$acc->id] = ['label' => 'Belum Konek', 'class' => 'bg-secondary-subtle text-secondary'];
            } elseif ($acc->token_expires_at && $acc->token_expires_at->isPast() && ! $hasRefresh) {
                $map[$acc->id] = ['label' => 'Kedaluwarsa', 'class' => 'bg-danger-subtle text-danger'];
            } elseif (! $hasRefresh && $acc->token_expires_at && (int) now()->diffInDays($acc->token_expires_at, false) <= 7) {
                $map[$acc->id] = ['label' => 'Segera Habis', 'class' => 'bg-warning-subtle text-warning-emphasis'];
            } else {
                $map[$acc->id] = ['label' => 'Aktif', 'class' => 'bg-success-subtle text-success'];
            }
        }

        return $map;
    }

    /**
     * Helper untuk pencatatan Audit Log.
     * Dibungkus try-catch agar tidak memicu Error 500 jika tabel log bermasalah.
     */
    private function logAudit($action, $model, $oldValues = null)
    {
        try {
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'model_type' => get_class($model),
                'model_id' => $model->id,
                'details' => "Aksi $action pada modul Berita: ".$model->judul,
                'old_values' => $oldValues,
                'new_values' => $model->getAttributes(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'domain' => 'kecamatan',
            ]);
        } catch (\Exception $e) {
            \Log::error('Gagal mencatat Audit Log: '.$e->getMessage());
        }
    }
}
