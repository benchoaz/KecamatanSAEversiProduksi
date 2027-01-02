<?php

namespace App\Services\Media;

use App\Models\SocialVoiceProfile;
use App\Services\UmkmVoiceOverService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mesin Voice Over Dinamis lintas Berita & UMKM berbasis tabel `social_voice_profiles`.
 * Mendukung sintesis Gemini TTS terisolasi, cache preview 3 dtk, rekaman mikrofon browser,
 * dan unggahan audio eksternal tanpa hardcode wilayah.
 */
class DynamicVoiceOverService
{
    public function __construct(
        protected UmkmVoiceOverService $legacyVo,
        protected AudioLibraryService $audioLibrary
    ) {}

    /**
     * Sintesis audio VO Bahasa Indonesia memakai profil suara dinamis dari DB.
     *
     * @return array{success: bool, path?: string, url?: string, duration_est?: float, message?: string, profile_id?: ?int}
     */
    public function synthesizeWithProfile(
        string $script,
        ?SocialVoiceProfile $voiceProfile,
        string $scope,
        int $entityId
    ): array {
        $cleanScript = trim(preg_replace('/\s+/', ' ', strip_tags($script)) ?? '');
        if ($cleanScript === '' || mb_strlen($cleanScript) < 5) {
            return ['success' => false, 'message' => 'Naskah Voice Over terlalu pendek.'];
        }
        $cleanScript = Str::limit($cleanScript, 600, '');

        $appProfile = appProfile();
        if (! $appProfile || ! $appProfile->is_umkm_ai_active || empty($appProfile->umkm_ai_key)) {
            return [
                'success' => false,
                'message' => 'AI Studio Media/UMKM belum aktif atau API key belum diisi. Gunakan Rekam Mic atau Unggah Audio.',
            ];
        }

        if (($appProfile->umkm_ai_provider ?? 'gemini') !== 'gemini') {
            return [
                'success' => false,
                'message' => 'Sintesis suara otomatis saat ini memakai Google Gemini TTS. Gunakan Rekam Mic atau Unggah Audio.',
            ];
        }

        $safeScope = in_array($scope, ['berita', 'umkm'], true) ? $scope : 'berita';
        $vp = $voiceProfile ?: SocialVoiceProfile::resolveDefault($safeScope);
        $voiceName = (string) ($vp?->voice_name ?: 'Kore');
        $direction = (string) ($vp?->style_instruction ?: 'Bacakan dengan jelas, ramah, dan alami dalam Bahasa Indonesia:');
        $model = (string) config('social_video.tts_model', 'gemini-2.5-flash-preview-tts');

        $result = $this->callGeminiTts($model, (string) $appProfile->umkm_ai_key, $voiceName, "{$direction}\n\n{$cleanScript}");
        if (! ($result['success'] ?? false)) {
            return $result;
        }

        $relDir = "social_videos/vo/{$safeScope}_{$entityId}";
        Storage::disk('public')->makeDirectory($relDir);
        $relPath = "{$relDir}/vo_tts_".now()->format('YmdHis').'_'.Str::random(5).'.wav';
        Storage::disk('public')->put($relPath, $result['wav_bytes']);

        return [
            'success' => true,
            'path' => $relPath,
            'url' => Storage::disk('public')->url($relPath),
            'duration_est' => $result['duration_est'],
            'profile_id' => $vp?->id,
        ];
    }

    /**
     * Hasilkan (atau ambil dari cache) sampel suara 3 detik untuk tombol "Uji Suara" di Admin.
     *
     * @return array{success: bool, url?: string, cached?: bool, message?: string}
     */
    public function previewProfile(SocialVoiceProfile $voiceProfile, bool $forceRegenerate = false): array
    {
        if (! $forceRegenerate && ! empty($voiceProfile->sample_preview_path) && Storage::disk('public')->exists($voiceProfile->sample_preview_path)) {
            return [
                'success' => true,
                'url' => Storage::disk('public')->url($voiceProfile->sample_preview_path),
                'cached' => true,
            ];
        }

        $appProfile = appProfile();
        if (! $appProfile || ! $appProfile->is_umkm_ai_active || empty($appProfile->umkm_ai_key)) {
            return [
                'success' => false,
                'message' => 'AI Studio Media/UMKM belum aktif atau API key belum diisi untuk membuat sampel suara.',
            ];
        }

        if (($appProfile->umkm_ai_provider ?? 'gemini') !== 'gemini') {
            return [
                'success' => false,
                'message' => 'Pratinjau suara otomatis membutuhkan provider Google Gemini.',
            ];
        }

        $regionName = trim((string) ($appProfile->region_name ?? '')) ?: 'Wilayah Setempat';
        $sampleScript = $voiceProfile->domain_scope === 'umkm'
            ? "Halo warga {$regionName}! Produk lokal berkualitas siap dipesan langsung hari ini."
            : "Informasi terkini dari {$regionName}, bersama kita wujudkan pelayanan publik yang lebih cepat.";

        $model = (string) config('social_video.tts_model', 'gemini-2.5-flash-preview-tts');
        $res = $this->callGeminiTts($model, (string) $appProfile->umkm_ai_key, $voiceProfile->voice_name, "{$voiceProfile->style_instruction}\n\n{$sampleScript}");

        if (! ($res['success'] ?? false)) {
            return $res;
        }

        $dir = 'social_audio/voice_samples';
        Storage::disk('public')->makeDirectory($dir);
        $relPath = "{$dir}/{$voiceProfile->slug}-".Str::random(4).'.wav';
        Storage::disk('public')->put($relPath, $res['wav_bytes']);

        if (! empty($voiceProfile->sample_preview_path) && str_starts_with($voiceProfile->sample_preview_path, 'social_audio/voice_samples/')) {
            Storage::disk('public')->delete($voiceProfile->sample_preview_path);
        }

        $voiceProfile->update(['sample_preview_path' => $relPath]);

        return [
            'success' => true,
            'url' => Storage::disk('public')->url($relPath),
            'cached' => false,
        ];
    }

    /**
     * Simpan file rekaman mikrofon browser atau unggahan audio VO eksternal.
     *
     * @return array{path: string, url: string}
     */
    public function storeUserAudio(UploadedFile $file, string $scope, int $entityId): array
    {
        $checked = $this->audioLibrary->validateUploadedAudio($file);
        $safeScope = in_array($scope, ['berita', 'umkm'], true) ? $scope : 'misc';
        $relDir = "social_videos/vo/{$safeScope}_{$entityId}";
        Storage::disk('public')->makeDirectory($relDir);

        $relPath = $file->storeAs($relDir, 'vo_user_'.now()->format('YmdHis').'_'.Str::random(5).'.'.$checked['ext'], 'public');

        return [
            'path' => $relPath,
            'url' => Storage::disk('public')->url($relPath),
        ];
    }

    /**
     * @return array{success: bool, wav_bytes?: string, duration_est?: float, message?: string}
     */
    protected function callGeminiTts(string $model, string $apiKey, string $voiceName, string $promptText): array
    {
        try {
            $resp = Http::timeout(35)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->acceptJson()
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=".urlencode($apiKey), [
                    'contents' => [
                        ['parts' => [['text' => $promptText]]],
                    ],
                    'generationConfig' => [
                        'responseModalities' => ['AUDIO'],
                        'speechConfig' => [
                            'voiceConfig' => [
                                'prebuiltVoiceConfig' => [
                                    'voiceName' => $voiceName,
                                ],
                            ],
                        ],
                    ],
                ]);

            if (! $resp->successful()) {
                $errMsg = (string) ($resp->json('error.message') ?? ('HTTP '.$resp->status()));
                Log::warning('[DynamicVoiceOver] Gemini TTS gagal', ['status' => $resp->status(), 'error' => $errMsg]);

                return [
                    'success' => false,
                    'message' => "Gemini TTS gagal: {$errMsg}. Anda tetap bisa memakai Rekam Mic atau Unggah Audio.",
                ];
            }

            $inline = $resp->json('candidates.0.content.parts.0.inlineData');
            $b64 = is_array($inline) ? (string) ($inline['data'] ?? '') : '';
            $mime = is_array($inline) ? strtolower((string) ($inline['mimeType'] ?? '')) : '';

            if ($b64 === '') {
                return ['success' => false, 'message' => 'Gemini TTS tidak mengembalikan data audio.'];
            }

            $rawBytes = base64_decode($b64, true);
            if ($rawBytes === false || strlen($rawBytes) < 100) {
                return ['success' => false, 'message' => 'Data audio dari Gemini TTS tidak valid.'];
            }

            $sampleRate = 24000;
            if (str_contains($mime, 'wav') || str_starts_with($rawBytes, 'RIFF')) {
                $wavBytes = $rawBytes;
            } else {
                if (preg_match('/rate=(\d+)/', $mime, $rm)) {
                    $sampleRate = max(8000, min(48000, (int) $rm[1]));
                }
                $wavBytes = $this->legacyVo->pcm16MonoToWav($rawBytes, $sampleRate);
            }

            $pcmLen = max(0, strlen($wavBytes) - 44);
            $durationEst = round($pcmLen / ($sampleRate * 2), 1);

            return [
                'success' => true,
                'wav_bytes' => $wavBytes,
                'duration_est' => $durationEst,
            ];
        } catch (\Throwable $e) {
            Log::warning('[DynamicVoiceOver] Gemini TTS exception', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'message' => 'Koneksi ke Gemini TTS bermasalah: '.$e->getMessage(),
            ];
        }
    }
}
