<?php

namespace App\Services\News;

use App\Models\Berita;
use App\Traits\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mengelola unggahan, optimasi, urutan ulang, dan penghapusan galeri multi-foto
 * (maks 12 foto) serta klip video pendek HP (maks 2 klip) pada Berita.
 */
class NewsGalleryService
{
    use ImageOptimizer;

    public const MAX_PHOTOS = 12;

    public const MAX_CLIPS = 2;

    /**
     * Sinkronisasi foto galeri (pertahankan path yang masih di `gallery_keep[]`,
     * hapus fisik yang dibuang, dan tambahkan unggahan baru `gallery_images[]`).
     *
     * @return array<int, string>
     */
    public function syncGalleryImages(Request $request, ?Berita $berita = null): array
    {
        $existing = is_array($berita?->gallery_images) ? array_values($berita->gallery_images) : [];
        $hasKeepInput = $request->has('gallery_keep_present');

        $kept = $hasKeepInput
            ? array_values(array_filter((array) $request->input('gallery_keep', []), fn ($p) => is_string($p) && ! str_contains($p, '..')))
            : $existing;

        // Batasi hanya path yang memang sudah dimiliki berita atau path relatif aman
        if ($berita && $hasKeepInput) {
            $kept = array_values(array_intersect($kept, $existing));
            $removed = array_diff($existing, $kept);
            foreach ($removed as $rel) {
                if (is_string($rel) && str_starts_with($rel, 'berita/')) {
                    Storage::disk('public')->delete($rel);
                }
            }
        }

        $files = $request->file('gallery_images', []);
        if (! is_array($files)) {
            $files = $files ? [$files] : [];
        }

        foreach ($files as $file) {
            if (count($kept) >= self::MAX_PHOTOS) {
                break;
            }
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $stored = $this->optimizeAndStore($file, 'berita/gallery');
            if ($stored) {
                $kept[] = $stored;
            }
        }

        return array_slice(array_values(array_unique($kept)), 0, self::MAX_PHOTOS);
    }

    /**
     * Simpan hingga 2 klip video pendek HP pada metadata `social_captions._video_clips`.
     *
     * @param  array<string, mixed>  $captions
     * @return array<string, mixed>
     */
    public function syncVideoClips(Request $request, array $captions): array
    {
        $existing = is_array($captions['_video_clips'] ?? null) ? array_values($captions['_video_clips']) : [];
        $hasKeep = $request->has('video_clips_keep_present');

        $kept = $hasKeep
            ? array_values(array_intersect((array) $request->input('video_clips_keep', []), $existing))
            : $existing;

        if ($hasKeep) {
            foreach (array_diff($existing, $kept) as $rel) {
                if (is_string($rel) && str_starts_with($rel, 'social_videos/')) {
                    Storage::disk('public')->delete($rel);
                }
            }
        }

        $clips = $request->file('video_clips', []);
        if (! is_array($clips)) {
            $clips = $clips ? [$clips] : [];
        }

        foreach ($clips as $file) {
            if (count($kept) >= self::MAX_CLIPS) {
                break;
            }
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->extension() ?: 'mp4');
            if (! in_array($ext, ['mp4', 'mov'], true)) {
                $ext = 'mp4';
            }
            $stored = $file->storeAs('social_videos/clips', Str::uuid().'.'.$ext, 'public');
            if ($stored) {
                $kept[] = $stored;
            }
        }

        $captions['_video_clips'] = array_slice(array_values($kept), 0, self::MAX_CLIPS);

        return $captions;
    }
}
