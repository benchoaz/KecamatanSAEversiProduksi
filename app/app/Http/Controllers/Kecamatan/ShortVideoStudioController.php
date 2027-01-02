<?php

namespace App\Http\Controllers\Kecamatan;

use App\Actions\SocialMedia\QueueShortVideoRenderAction;
use App\Actions\SocialMedia\SendVideoPreviewToWaAction;
use App\Http\Controllers\Controller;
use App\Models\Berita;
use App\Models\SocialAudioTrack;
use App\Models\SocialVideoRender;
use App\Models\SocialVoiceProfile;
use App\Models\UmkmBlastCampaign;
use App\Services\Media\AudioLibraryService;
use App\Services\Media\DynamicVoiceOverService;
use App\Services\Media\ShortVideoStoryboardService;
use App\Services\Media\ShortVideoTimelineBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Controller tipis Unified Short-Video & Audio Studio untuk Berita & UMKM.
 */
class ShortVideoStudioController extends Controller
{
    public function bootstrap(
        string $type,
        int $id,
        AudioLibraryService $audioLib,
        ShortVideoStoryboardService $storyboard,
        ShortVideoTimelineBuilder $timelineBuilder
    ): JsonResponse {
        $entity = $this->resolveEntity($type, $id);
        $media = $this->collectMedia($type, $entity, $timelineBuilder);
        $category = $entity instanceof Berita ? $entity->kategori : ($entity->umkm?->jenis_usaha ?? 'umkm');
        $recommendedTrack = $audioLib->recommendTrack('montage_beat', $type, $category);
        $latestRender = $entity->latestVideoRender;

        $draftStoryboard = $entity instanceof Berita
            ? $storyboard->buildForBerita($entity, 'montage_beat', $media, allowAi: false)
            : $storyboard->buildForUmkm($entity, 'montage_beat', $media, allowAi: false);

        return response()->json([
            'success' => true,
            'entity' => [
                'type' => $type,
                'id' => $entity->id,
                'title' => $entity instanceof Berita ? $entity->judul : $entity->title,
                'admin_wa' => (string) (appProfile()?->umkm_blast_admin_wa ?? appProfile()?->whatsapp_bot_number ?? ''),
            ],
            'media' => $media,
            'tracks' => SocialAudioTrack::active()->forDomain($type)->orderByDesc('is_default_mode_a')->orderByDesc('id')->get(),
            'recommended_track_id' => $recommendedTrack?->id,
            'voices' => SocialVoiceProfile::active()->forDomain($type)->orderBy('sort_order')->get(),
            'default_voice_id' => SocialVoiceProfile::resolveDefault($type)?->id,
            'storyboard' => $draftStoryboard,
            'latest_render' => $latestRender ? $this->formatRender($latestRender) : null,
        ]);
    }

    public function autoStoryboard(
        Request $request,
        string $type,
        int $id,
        ShortVideoStoryboardService $storyboard
    ): JsonResponse {
        $entity = $this->resolveEntity($type, $id);
        $mode = (string) $request->input('mode', 'montage_beat');
        $slides = is_array($request->input('slides')) ? $request->input('slides') : [];
        $allowAi = $request->boolean('allow_ai', true);

        $data = $entity instanceof Berita
            ? $storyboard->buildForBerita($entity, $mode, $slides, $allowAi)
            : $storyboard->buildForUmkm($entity, $mode, $slides, $allowAi);

        return response()->json(['success' => true, 'storyboard' => $data]);
    }

    public function voPreview(
        Request $request,
        string $type,
        int $id,
        DynamicVoiceOverService $voService
    ): JsonResponse {
        $entity = $this->resolveEntity($type, $id);
        $source = (string) $request->input('voice_source', 'gemini_tts');

        if ($source === 'gemini_tts') {
            $script = (string) $request->input('vo_script', '');
            $profile = $request->filled('voice_profile_id')
                ? SocialVoiceProfile::find((int) $request->input('voice_profile_id'))
                : null;
            $res = $voService->synthesizeWithProfile($script, $profile, $type, $entity->id);

            return response()->json($res, ($res['success'] ?? false) ? 200 : 422);
        }

        if (in_array($source, ['mic_record', 'upload'], true) && $request->hasFile('vo_audio')) {
            try {
                $stored = $voService->storeUserAudio($request->file('vo_audio'), $type, $entity->id);

                return response()->json(['success' => true] + $stored);
            } catch (InvalidArgumentException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
        }

        return response()->json(['success' => false, 'message' => 'Pilih sumber audio atau unggah file terlebih dahulu.'], 422);
    }

    public function uploadOneOffBgm(
        Request $request,
        string $type,
        int $id,
        AudioLibraryService $audioLib
    ): JsonResponse {
        $entity = $this->resolveEntity($type, $id);
        $request->validate(['bgm_file' => 'required|file|max:10240']);

        try {
            if ($request->boolean('save_to_library')) {
                $title = trim((string) ($request->input('title') ?: 'Musik '.$entity->id));
                $track = $audioLib->storeTrack($request->file('bgm_file'), [
                    'title' => $title,
                    'mood_category' => 'custom_event',
                    'domain_scope' => $type,
                    'license_source' => trim((string) ($request->input('license_source') ?: 'Unggahan Operator')),
                    'is_active' => true,
                ], $request->user()?->id);

                return response()->json([
                    'success' => true,
                    'saved_to_library' => true,
                    'track' => $track,
                    'path' => $track->file_path,
                    'url' => $track->file_url,
                ]);
            }

            $stored = $audioLib->storeOneOffBgm($request->file('bgm_file'), $type, $entity->id);

            return response()->json(['success' => true, 'saved_to_library' => false] + $stored);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function render(
        Request $request,
        string $type,
        int $id,
        QueueShortVideoRenderAction $action
    ): JsonResponse {
        $entity = $this->resolveEntity($type, $id);
        $payload = $request->validate([
            'mode' => 'required|in:montage_beat,editorial_vo,raw_overlay',
            'slides' => 'required|array|min:1',
            'audio' => 'nullable|array',
            'intro' => 'nullable|array',
            'closing' => 'nullable|array',
            'vo_script' => 'nullable|string|max:600',
            'hook_text' => 'nullable|string|max:48',
            'info_text' => 'nullable|string|max:54',
            'cta_text' => 'nullable|string|max:54',
        ]);

        // Jika operator memilih bgm_track_id dari pustaka, resolusi path-nya secara server-side
        if (! empty($payload['audio']['bgm_track_id'])) {
            $track = SocialAudioTrack::find((int) $payload['audio']['bgm_track_id']);
            if ($track) {
                $payload['audio']['bgm_path'] = $track->file_path;
                $payload['bgm_preset'] = $track->slug;
            }
        } elseif (! empty($payload['audio']['bgm_path'])) {
            $bgmRel = ltrim(str_replace('\\', '/', trim((string) $payload['audio']['bgm_path'])), '/');
            if (str_contains($bgmRel, '..') || (! str_starts_with($bgmRel, 'social_audio/') && ! str_starts_with($bgmRel, 'social_videos/bgm_oneoff/'))) {
                return response()->json(['success' => false, 'message' => 'Path soundtrack tidak diizinkan.'], 422);
            }
            $payload['audio']['bgm_path'] = $bgmRel;
        }

        if (! empty($payload['audio']['voice_path'])) {
            $voRel = ltrim(str_replace('\\', '/', trim((string) $payload['audio']['voice_path'])), '/');
            if (str_contains($voRel, '..') || (! str_starts_with($voRel, 'social_videos/vo/') && ! str_starts_with($voRel, 'social_audio/voice_samples/'))) {
                return response()->json(['success' => false, 'message' => 'Path audio Voice Over tidak diizinkan.'], 422);
            }
            $payload['audio']['voice_path'] = $voRel;
        }

        try {
            $render = $action->execute($entity, $payload, $request->user()?->id);

            return response()->json([
                'success' => true,
                'message' => 'Render video dikirim ke antrean terisolasi.',
                'render' => $this->formatRender($render),
            ], 202);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function status(int $renderId): JsonResponse
    {
        $render = SocialVideoRender::findOrFail($renderId);
        $this->authorizeDomain($render->renderable_type === Berita::class ? 'berita' : 'umkm');

        return response()->json(['success' => true, 'render' => $this->formatRender($render)]);
    }

    public function sendWaPreview(Request $request, int $renderId, SendVideoPreviewToWaAction $waAction): JsonResponse
    {
        $render = SocialVideoRender::findOrFail($renderId);
        $this->authorizeDomain($render->renderable_type === Berita::class ? 'berita' : 'umkm');
        $validated = $request->validate(['phone' => 'required|string|max:30']);
        $res = $waAction->execute($render, $validated['phone']);

        return response()->json($res, ($res['success'] ?? false) ? 200 : 422);
    }

    protected function authorizeDomain(string $type): void
    {
        $user = request()->user();
        if (! $user) {
            abort(403);
        }

        if ($user->username === 'admin' || $user->hasRole(['Super Admin', 'super_admin_kabupaten'])) {
            return;
        }

        if ($type === 'berita') {
            abort_unless($user->can('view_berita'), 403, 'Anda tidak memiliki akses ke Studio Video Berita.');
        } else {
            abort_unless($user->can('view_umkm') || $user->can('view_seksi_ekbang'), 403, 'Anda tidak memiliki akses ke Studio Video UMKM.');
        }
    }

    protected function resolveEntity(string $type, int $id): Berita|UmkmBlastCampaign
    {
        abort_unless(in_array($type, ['berita', 'umkm'], true), 404);
        $this->authorizeDomain($type);

        return $type === 'berita'
            ? Berita::with('desa')->findOrFail($id)
            : UmkmBlastCampaign::with(['umkm', 'product'])->findOrFail($id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function collectMedia(string $type, Berita|UmkmBlastCampaign $entity, ShortVideoTimelineBuilder $tb): array
    {
        $items = [];
        $push = function (string $rel, string $kind) use (&$items, $tb) {
            $norm = $tb->normalizePublicRelativePath($rel);
            if ($norm === '' || str_contains($norm, '..') || ! Storage::disk('public')->exists($norm)) {
                return;
            }
            if (collect($items)->contains('path', $norm)) {
                return;
            }
            $items[] = [
                'kind' => $kind,
                'path' => $norm,
                'url' => Storage::disk('public')->url($norm),
                'orientation' => $tb->detectOrientation($norm, $kind),
                'duration_sec' => $kind === 'video' ? 3.5 : 1.8,
            ];
        };

        if ($entity instanceof Berita) {
            if (! empty($entity->thumbnail) && ! str_starts_with((string) $entity->thumbnail, 'http')) {
                $push($entity->thumbnail, 'image');
            }
            foreach ((array) ($entity->gallery_images ?? []) as $g) {
                if (is_string($g)) {
                    $push($g, 'image');
                }
            }
            $caps = is_array($entity->social_captions) ? $entity->social_captions : [];
            foreach ((array) ($caps['_video_clips'] ?? []) as $vc) {
                if (is_string($vc)) {
                    $push($vc, 'video');
                }
            }
            if (! empty($entity->social_video_path)) {
                $push($entity->social_video_path, 'video');
            }
        } else {
            $caps = is_array($entity->captions) ? $entity->captions : [];
            foreach ((array) ($caps['_carousel_slides'] ?? []) as $s) {
                if (is_string($s)) {
                    $push($s, 'image');
                }
            }
            if (! empty($entity->poster_vertical_path)) {
                $push($entity->poster_vertical_path, 'image');
            }
            if (! empty($entity->poster_square_path)) {
                $push($entity->poster_square_path, 'image');
            }
            if (! empty($entity->product?->foto_produk)) {
                $push($entity->product->foto_produk, 'image');
            }
            if (! empty($entity->umkm?->foto_usaha)) {
                $push($entity->umkm->foto_usaha, 'image');
            }
            if (! empty($caps['_video_studio']['raw_video_path'])) {
                $push((string) $caps['_video_studio']['raw_video_path'], 'video');
            }
            if (! empty($entity->social_video_path)) {
                $push($entity->social_video_path, 'video');
            }
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatRender(SocialVideoRender $render): array
    {
        return [
            'id' => $render->id,
            'mode' => $render->mode,
            'status' => $render->status,
            'video_url' => $render->output_video_url,
            'cover_url' => $render->cover_image_url,
            'duration_sec' => $render->duration_sec,
            'size_bytes' => $render->size_bytes,
            'faststart_verified' => $render->faststart_verified,
            'error_message' => $render->error_message,
            'audio_track_id' => $render->audio_track_id,
            'voice_source' => $render->voice_source,
            'voice_profile_id' => $render->voice_profile_id,
        ];
    }
}
