<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\SocialAudioTrack;
use App\Models\SocialVoiceProfile;
use App\Services\Media\AudioLibraryService;
use App\Services\Media\DynamicVoiceOverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Controller tipis CRUD Pustaka Soundtrack (BGM) & Profil Suara (Voice Over) dinamis.
 */
class SocialAudioLibraryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'tracks' => SocialAudioTrack::orderByDesc('is_default_mode_a')
                ->orderByDesc('is_default_mode_b')
                ->orderByDesc('id')
                ->get(),
            'voices' => SocialVoiceProfile::orderBy('sort_order')
                ->orderBy('id')
                ->get(),
            'catalog' => [
                'gemini_tts_voices' => config('social_video.gemini_tts_voices', []),
                'mood_categories' => config('social_video.mood_categories', []),
                'max_audio_mb' => (int) config('social_video.audio.max_upload_mb', 10),
            ],
        ]);
    }

    public function storeTrack(Request $request, AudioLibraryService $library): JsonResponse
    {
        $validated = $request->validate([
            'audio_file' => 'required|file|max:10240',
            'title' => 'required|string|max:120',
            'mood_category' => 'required|string|max:40',
            'domain_scope' => 'required|in:all,berita,umkm',
            'bpm' => 'nullable|integer|min:50|max:220',
            'default_volume_db' => 'nullable|numeric|min:-28|max:-6',
            'license_source' => 'required|string|max:120',
            'license_note' => 'nullable|string|max:255',
            'license_confirmed' => 'accepted',
            'is_default_mode_a' => 'nullable|boolean',
            'is_default_mode_b' => 'nullable|boolean',
        ], [
            'license_confirmed.accepted' => 'Wajib centang pernyataan musik bebas hak cipta / berlisensi aman.',
        ]);

        try {
            $track = $library->storeTrack($request->file('audio_file'), $validated, $request->user()?->id);

            return response()->json([
                'success' => true,
                'message' => 'Soundtrack berhasil ditambahkan ke pustaka.',
                'track' => $track,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function updateTrack(Request $request, int $id, AudioLibraryService $library): JsonResponse
    {
        $track = SocialAudioTrack::findOrFail($id);
        $validated = $request->validate([
            'title' => 'nullable|string|max:120',
            'mood_category' => 'nullable|string|max:40',
            'domain_scope' => 'nullable|in:all,berita,umkm',
            'bpm' => 'nullable|integer|min:50|max:220',
            'default_volume_db' => 'nullable|numeric|min:-28|max:-6',
            'license_source' => 'nullable|string|max:120',
            'license_note' => 'nullable|string|max:255',
            'is_default_mode_a' => 'nullable|boolean',
            'is_default_mode_b' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $updated = $library->updateTrack($track, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Soundtrack diperbarui.',
            'track' => $updated,
        ]);
    }

    public function toggleTrack(int $id): JsonResponse
    {
        $track = SocialAudioTrack::findOrFail($id);
        $track->update(['is_active' => ! $track->is_active]);

        return response()->json([
            'success' => true,
            'track' => $track->fresh(),
        ]);
    }

    public function destroyTrack(int $id): JsonResponse
    {
        $track = SocialAudioTrack::findOrFail($id);
        $track->update(['is_default_mode_a' => false, 'is_default_mode_b' => false, 'is_active' => false]);
        $track->delete(); // Soft delete: riwayat render lama tetap utuh

        return response()->json([
            'success' => true,
            'message' => 'Soundtrack diarsipkan dengan aman.',
        ]);
    }

    public function storeVoice(Request $request): JsonResponse
    {
        $allowedVoices = array_keys((array) config('social_video.gemini_tts_voices', []));
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'voice_name' => 'required|string|in:'.implode(',', $allowedVoices),
            'gender_hint' => 'nullable|in:wanita,pria,netral',
            'domain_scope' => 'required|in:all,berita,umkm',
            'style_instruction' => 'required|string|max:600',
            'speaking_rate' => 'nullable|numeric|min:0.85|max:1.20',
            'is_default_berita' => 'nullable|boolean',
            'is_default_umkm' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:999',
        ]);

        $voice = DB::transaction(function () use ($validated, $request) {
            $defBerita = $request->boolean('is_default_berita');
            $defUmkm = $request->boolean('is_default_umkm');
            if ($defBerita) {
                SocialVoiceProfile::where('is_default_berita', true)->update(['is_default_berita' => false]);
            }
            if ($defUmkm) {
                SocialVoiceProfile::where('is_default_umkm', true)->update(['is_default_umkm' => false]);
            }

            return SocialVoiceProfile::create([
                'name' => trim($validated['name']),
                'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(4)),
                'provider' => 'gemini_tts',
                'voice_name' => $validated['voice_name'],
                'gender_hint' => $validated['gender_hint'] ?? null,
                'domain_scope' => $validated['domain_scope'],
                'style_instruction' => trim($validated['style_instruction']),
                'speaking_rate' => (float) ($validated['speaking_rate'] ?? 1.00),
                'is_default_berita' => $defBerita,
                'is_default_umkm' => $defUmkm,
                'is_active' => true,
                'sort_order' => (int) ($validated['sort_order'] ?? 10),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Profil suara baru berhasil ditambahkan.',
            'voice' => $voice,
        ], 201);
    }

    public function updateVoice(Request $request, int $id): JsonResponse
    {
        $voice = SocialVoiceProfile::findOrFail($id);
        $allowedVoices = array_keys((array) config('social_video.gemini_tts_voices', []));
        $validated = $request->validate([
            'name' => 'nullable|string|max:100',
            'voice_name' => 'nullable|string|in:'.implode(',', $allowedVoices),
            'gender_hint' => 'nullable|in:wanita,pria,netral',
            'domain_scope' => 'nullable|in:all,berita,umkm',
            'style_instruction' => 'nullable|string|max:600',
            'speaking_rate' => 'nullable|numeric|min:0.85|max:1.20',
            'is_default_berita' => 'nullable|boolean',
            'is_default_umkm' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $updated = DB::transaction(function () use ($voice, $validated) {
            if (! empty($validated['is_default_berita'])) {
                SocialVoiceProfile::where('id', '!=', $voice->id)->update(['is_default_berita' => false]);
            }
            if (! empty($validated['is_default_umkm'])) {
                SocialVoiceProfile::where('id', '!=', $voice->id)->update(['is_default_umkm' => false]);
            }

            // Reset cached sample bila voice_name atau arahan gaya berubah
            if ((isset($validated['voice_name']) && $validated['voice_name'] !== $voice->voice_name)
                || (isset($validated['style_instruction']) && trim($validated['style_instruction']) !== $voice->style_instruction)) {
                $validated['sample_preview_path'] = null;
            }

            $voice->update($validated);

            return $voice->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'Profil suara diperbarui.',
            'voice' => $updated,
        ]);
    }

    public function destroyVoice(int $id): JsonResponse
    {
        $voice = SocialVoiceProfile::findOrFail($id);
        $voice->delete();

        return response()->json([
            'success' => true,
            'message' => 'Profil suara dihapus.',
        ]);
    }

    public function previewVoice(Request $request, int $id, DynamicVoiceOverService $voService): JsonResponse
    {
        $voice = SocialVoiceProfile::findOrFail($id);
        $res = $voService->previewProfile($voice, $request->boolean('force'));

        return response()->json($res, ($res['success'] ?? false) ? 200 : 422);
    }
}
