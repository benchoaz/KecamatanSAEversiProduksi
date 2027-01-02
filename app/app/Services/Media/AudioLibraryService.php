<?php

namespace App\Services\Media;

use App\Models\SocialAudioTrack;
use App\Services\UmkmVideoRenderService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Manajemen Pustaka Soundtrack / BGM dinamis (CRUD, validasi MIME, durasi ffprobe,
 * rekomendasi otomatis berbasis mood/domain, dan unggahan sekali pakai).
 */
class AudioLibraryService
{
    public function __construct(
        protected UmkmVideoRenderService $probeService
    ) {}

    /**
     * Validasi & simpan soundtrack permanen ke Pustaka Musik (`social_audio_tracks`).
     *
     * @param  array<string, mixed>  $meta
     */
    public function storeTrack(UploadedFile $file, array $meta, ?int $userId = null): SocialAudioTrack
    {
        $checked = $this->validateUploadedAudio($file);

        $title = trim((string) ($meta['title'] ?? ''));
        if ($title === '') {
            throw new InvalidArgumentException('Judul soundtrack wajib diisi.');
        }

        $licenseSource = trim((string) ($meta['license_source'] ?? ''));
        if ($licenseSource === '') {
            throw new InvalidArgumentException('Sumber lisensi musik wajib diisi untuk mencegah pelanggaran hak cipta.');
        }

        $dir = 'social_audio/bgm';
        Storage::disk('public')->makeDirectory($dir);
        $filename = Str::slug($title).'-'.now()->format('YmdHis').'-'.Str::random(5).'.'.$checked['ext'];
        $relPath = $file->storeAs($dir, $filename, 'public');

        $durationSec = $this->detectDuration($relPath);
        $minDur = (float) config('social_video.audio.min_bgm_duration_sec', 10);
        $maxDur = (float) config('social_video.audio.max_bgm_duration_sec', 240);
        if ($durationSec !== null && ($durationSec < $minDur || $durationSec > $maxDur)) {
            Storage::disk('public')->delete($relPath);
            throw new InvalidArgumentException("Durasi soundtrack ({$durationSec} dtk) harus di antara {$minDur}–{$maxDur} detik.");
        }

        $mood = trim((string) ($meta['mood_category'] ?? 'upbeat_liputan'));
        $allowedMoods = array_keys((array) config('social_video.mood_categories', []));
        if (! in_array($mood, $allowedMoods, true)) {
            $mood = 'upbeat_liputan';
        }

        $domain = trim((string) ($meta['domain_scope'] ?? 'all'));
        if (! in_array($domain, ['all', 'berita', 'umkm'], true)) {
            $domain = 'all';
        }

        $volumeDb = max(-28.0, min(-6.0, (float) ($meta['default_volume_db'] ?? config('social_video.audio.default_bgm_volume_db_mode_a', -14.0))));
        $isDefaultA = ! empty($meta['is_default_mode_a']);
        $isDefaultB = ! empty($meta['is_default_mode_b']);
        $bpm = isset($meta['bpm']) && (int) $meta['bpm'] > 0 ? max(50, min(220, (int) $meta['bpm'])) : null;

        return DB::transaction(function () use (
            $title, $relPath, $checked, $durationSec, $bpm, $mood, $domain,
            $volumeDb, $licenseSource, $meta, $isDefaultA, $isDefaultB, $userId
        ) {
            if ($isDefaultA) {
                SocialAudioTrack::where('is_default_mode_a', true)->update(['is_default_mode_a' => false]);
            }
            if ($isDefaultB) {
                SocialAudioTrack::where('is_default_mode_b', true)->update(['is_default_mode_b' => false]);
            }

            $baseSlug = Str::slug($title) ?: 'soundtrack';
            $slug = $baseSlug.'-'.Str::lower(Str::random(5));

            return SocialAudioTrack::create([
                'title' => Str::limit($title, 120, ''),
                'slug' => $slug,
                'file_path' => $relPath,
                'mime_type' => $checked['mime'],
                'size_bytes' => $checked['size'],
                'duration_sec' => $durationSec,
                'bpm' => $bpm,
                'mood_category' => $mood,
                'domain_scope' => $domain,
                'default_volume_db' => $volumeDb,
                'license_source' => Str::limit($licenseSource, 120, ''),
                'license_note' => isset($meta['license_note']) ? Str::limit(trim((string) $meta['license_note']), 255, '') : null,
                'is_default_mode_a' => $isDefaultA,
                'is_default_mode_b' => $isDefaultB,
                'is_active' => array_key_exists('is_active', $meta) ? (bool) $meta['is_active'] : true,
                'uploaded_by' => $userId,
            ]);
        });
    }

    /**
     * Perbarui metadata soundtrack (termasuk penanda default eksklusif Mode A / Mode B).
     *
     * @param  array<string, mixed>  $meta
     */
    public function updateTrack(SocialAudioTrack $track, array $meta): SocialAudioTrack
    {
        return DB::transaction(function () use ($track, $meta) {
            $updates = [];

            if (array_key_exists('title', $meta)) {
                $t = trim((string) $meta['title']);
                if ($t !== '') {
                    $updates['title'] = Str::limit($t, 120, '');
                }
            }
            if (array_key_exists('mood_category', $meta)) {
                $allowedMoods = array_keys((array) config('social_video.mood_categories', []));
                if (in_array((string) $meta['mood_category'], $allowedMoods, true)) {
                    $updates['mood_category'] = (string) $meta['mood_category'];
                }
            }
            if (array_key_exists('domain_scope', $meta) && in_array((string) $meta['domain_scope'], ['all', 'berita', 'umkm'], true)) {
                $updates['domain_scope'] = (string) $meta['domain_scope'];
            }
            if (array_key_exists('bpm', $meta)) {
                $updates['bpm'] = (int) $meta['bpm'] > 0 ? max(50, min(220, (int) $meta['bpm'])) : null;
            }
            if (array_key_exists('default_volume_db', $meta)) {
                $updates['default_volume_db'] = max(-28.0, min(-6.0, (float) $meta['default_volume_db']));
            }
            if (array_key_exists('license_source', $meta) && trim((string) $meta['license_source']) !== '') {
                $updates['license_source'] = Str::limit(trim((string) $meta['license_source']), 120, '');
            }
            if (array_key_exists('license_note', $meta)) {
                $updates['license_note'] = Str::limit(trim((string) $meta['license_note']), 255, '') ?: null;
            }
            if (array_key_exists('is_active', $meta)) {
                $updates['is_active'] = (bool) $meta['is_active'];
            }
            if (! empty($meta['is_default_mode_a'])) {
                SocialAudioTrack::where('id', '!=', $track->id)->update(['is_default_mode_a' => false]);
                $updates['is_default_mode_a'] = true;
            } elseif (array_key_exists('is_default_mode_a', $meta)) {
                $updates['is_default_mode_a'] = false;
            }
            if (! empty($meta['is_default_mode_b'])) {
                SocialAudioTrack::where('id', '!=', $track->id)->update(['is_default_mode_b' => false]);
                $updates['is_default_mode_b'] = true;
            } elseif (array_key_exists('is_default_mode_b', $meta)) {
                $updates['is_default_mode_b'] = false;
            }

            if (! empty($updates)) {
                $track->update($updates);
            }

            return $track->fresh();
        });
    }

    /**
     * Unggah soundtrack sementara sekali pakai langsung dari dalam Studio Video.
     *
     * @return array{path: string, url: string, duration_sec: ?float}
     */
    public function storeOneOffBgm(UploadedFile $file, string $scope, int $entityId): array
    {
        $checked = $this->validateUploadedAudio($file);
        $safeScope = in_array($scope, ['berita', 'umkm'], true) ? $scope : 'misc';
        $dir = "social_videos/bgm_oneoff/{$safeScope}_{$entityId}";
        Storage::disk('public')->makeDirectory($dir);

        $relPath = $file->storeAs($dir, 'bgm_'.now()->format('YmdHis').'_'.Str::random(5).'.'.$checked['ext'], 'public');
        $durationSec = $this->detectDuration($relPath);

        return [
            'path' => $relPath,
            'url' => Storage::disk('public')->url($relPath),
            'duration_sec' => $durationSec,
        ];
    }

    /**
     * Pilih rekomendasi soundtrack aktif terbaik berdasarkan mode, domain, dan kategori konten.
     */
    public function recommendTrack(string $mode, string $domain, ?string $category = null): ?SocialAudioTrack
    {
        $catLower = strtolower(trim((string) $category));
        $preferredMood = match (true) {
            str_contains($catLower, 'kuliner') || str_contains($catLower, 'makan') || str_contains($catLower, 'minum') => 'ceria_kuliner',
            str_contains($catLower, 'pemerintahan') || str_contains($catLower, 'rapat') || str_contains($catLower, 'musrenbang') => 'resmi_pemerintahan',
            str_contains($catLower, 'sosial') || str_contains($catLower, 'kesehatan') || str_contains($catLower, 'pendidikan') => 'haru_sosial',
            $domain === 'umkm' => 'hangat_umkm',
            default => 'upbeat_liputan',
        };

        $byMood = SocialAudioTrack::query()
            ->active()
            ->forDomain($domain)
            ->where('mood_category', $preferredMood)
            ->orderByDesc($mode === 'editorial_vo' ? 'is_default_mode_b' : 'is_default_mode_a')
            ->orderByDesc('id')
            ->first();

        return $byMood ?: SocialAudioTrack::resolveDefault($mode, $domain);
    }

    /**
     * Validasi ketat berkas audio (ukuran, ekstensi, dan MIME nyata via finfo).
     *
     * @return array{ext: string, mime: string, size: int}
     */
    public function validateUploadedAudio(UploadedFile $file): array
    {
        $maxBytes = (int) config('social_video.audio.max_upload_mb', 10) * 1024 * 1024;
        $size = (int) ($file->getSize() ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            throw new InvalidArgumentException('Ukuran file audio harus di atas 0 byte dan maksimal '.((int) config('social_video.audio.max_upload_mb', 10)).' MB.');
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
        $allowedExts = (array) config('social_video.audio.allowed_extensions', ['mp3', 'wav', 'm4a', 'ogg', 'webm', 'opus']);
        if (! in_array($ext, $allowedExts, true)) {
            throw new InvalidArgumentException('Format audio tidak didukung. Gunakan MP3, WAV, M4A, OGG, OPUS, atau WebM.');
        }

        $detectedMime = '';
        $realPath = $file->getRealPath();
        if ($realPath && is_file($realPath) && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detectedMime = strtolower((string) finfo_file($finfo, $realPath));
                finfo_close($finfo);
            }
        }
        if ($detectedMime === '') {
            $detectedMime = strtolower((string) ($file->getMimeType() ?: 'audio/mpeg'));
        }

        $allowedMimes = (array) config('social_video.audio.allowed_mimes', []);
        if (! empty($allowedMimes) && ! in_array($detectedMime, $allowedMimes, true) && $detectedMime !== 'application/octet-stream') {
            throw new InvalidArgumentException("Tipe konten audio tidak valid ({$detectedMime}).");
        }

        return [
            'ext' => $ext,
            'mime' => $detectedMime === 'application/octet-stream' ? 'audio/mpeg' : $detectedMime,
            'size' => $size,
        ];
    }

    protected function detectDuration(string $relPath): ?float
    {
        try {
            $absPath = Storage::disk('public')->path($relPath);
            $probe = $this->probeService->probe($absPath);
            if (($probe['success'] ?? false) && ($probe['duration'] ?? 0) > 0) {
                return (float) $probe['duration'];
            }
        } catch (\Throwable) {
            // Lingkungan lokal tanpa ffprobe tetap dapat menyimpan trek
        }

        return null;
    }
}
