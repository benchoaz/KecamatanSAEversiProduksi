<?php

namespace App\Services;

use App\Models\UmkmBlastCampaign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UmkmVoiceOverService
{
    /**
     * Build a deterministic, anti-slop Indonesian VO script tailored to video duration.
     */
    public function buildDefaultScript(UmkmBlastCampaign $campaign, int $durationSec = 10): string
    {
        $campaign->loadMissing(['umkm', 'product']);
        $umkm = $campaign->umkm;
        $product = $campaign->product;

        $region = trim((string) (appProfile()?->region_name ?? '')) ?: 'Wilayah Setempat';
        $namaProduk = trim((string) ($product?->nama_produk ?: $umkm?->nama_usaha ?: $campaign->title));
        $namaUsaha = trim((string) ($umkm?->nama_usaha ?: $campaign->title));
        $desa = trim((string) ($umkm?->desa ?: $region));
        $price = $product?->discount_price ?: $product?->harga;
        $hargaStr = $price ? 'mulai '.number_format((float) $price, 0, ',', '.').' rupiah' : 'harga bersahabat';

        if ($durationSec <= 6) {
            return "Cobain {$namaProduk} asli Desa {$desa}, {$hargaStr}. Klik tautan untuk pesan langsung!";
        }

        if ($durationSec <= 12) {
            return "Lagi cari {$namaProduk} yang enak dan terpercaya? Ada {$namaUsaha} dari Desa {$desa}, {$hargaStr}. Yuk dukung UMKM lokal {$region}, klik tautan untuk pesan via WhatsApp sekarang!";
        }

        return "Kenalkan {$namaProduk} dari {$namaUsaha}, asli buatan warga Desa {$desa}, Kecamatan {$region}. Rasanya mantap dengan {$hargaStr}. Dukung terus ekonomi warga lokal kita. Langsung klik tautan di bio atau kolom komentar untuk pesan via WhatsApp sekarang juga!";
    }

    /**
     * Build default 3-slot overlay texts (Hook, Info Harga/Desa, CTA) within safe character limits.
     *
     * @return array{hook: string, info: string, cta: string}
     */
    public function buildDefaultOverlayTexts(UmkmBlastCampaign $campaign): array
    {
        $campaign->loadMissing(['umkm', 'product']);
        $umkm = $campaign->umkm;
        $product = $campaign->product;

        $region = trim((string) (appProfile()?->region_name ?? '')) ?: 'Wilayah Setempat';
        $namaProduk = trim((string) ($product?->nama_produk ?: $umkm?->nama_usaha ?: $campaign->title));
        $desa = trim((string) ($umkm?->desa ?: $region));
        $price = $product?->discount_price ?: $product?->harga;
        $hargaBadge = $price ? 'Rp '.number_format((float) $price, 0, ',', '.') : ($umkm?->nama_usaha ?: 'Produk Lokal');

        return [
            'hook' => Str::limit($namaProduk.' Asli '.$desa.'!', 42, ''),
            'info' => Str::limit($hargaBadge.' · Desa '.$desa, 48, ''),
            'cta' => 'Pesan WA — Klik Link di Bio / Komentar',
        ];
    }

    /**
     * Synthesize Indonesian Voice Over using isolated Gemini TTS API (`umkm_ai_key`).
     * Converts raw 24kHz 16-bit mono PCM returned by Gemini into a standard WAV file (pure PHP).
     *
     * @return array{success: bool, path?: string, url?: string, message?: string, duration_est?: float}
     */
    public function synthesizeGeminiTts(string $script, string $styleKey, int $campaignId): array
    {
        $cleanScript = trim(preg_replace('/\s+/', ' ', strip_tags($script)) ?? '');
        if ($cleanScript === '' || mb_strlen($cleanScript) < 5) {
            return ['success' => false, 'message' => 'Naskah Voice Over terlalu pendek.'];
        }
        $cleanScript = Str::limit($cleanScript, 420, '');

        $profile = appProfile();
        if (! $profile || ! $profile->is_umkm_ai_active || empty($profile->umkm_ai_key)) {
            return [
                'success' => false,
                'message' => 'AI Promosi UMKM belum aktif atau API key belum diisi. Gunakan tab "Rekam Mikrofon" atau "Unggah Audio".',
            ];
        }

        if (($profile->umkm_ai_provider ?? 'gemini') !== 'gemini') {
            return [
                'success' => false,
                'message' => 'Generator suara AI otomatis saat ini menggunakan Google Gemini TTS. Gunakan tab "Rekam Mikrofon" atau "Unggah Audio".',
            ];
        }

        $voices = (array) config('umkm_prompt.video_studio.tts_voices', []);
        $voiceCfg = $voices[$styleKey] ?? reset($voices) ?: [
            'voice_name' => 'Aoede',
            'direction' => 'Bacakan dengan nada ramah, jelas, dan alami dalam Bahasa Indonesia.',
        ];

        $model = (string) config('umkm_prompt.video_studio.tts_model', 'gemini-2.5-flash-preview-tts');
        $voiceName = (string) ($voiceCfg['voice_name'] ?? 'Aoede');
        $direction = (string) ($voiceCfg['direction'] ?? 'Bacakan dalam Bahasa Indonesia yang jelas dan ramah:');

        $promptText = "{$direction}\n\n{$cleanScript}";

        try {
            $resp = Http::timeout(35)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->acceptJson()
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=".urlencode((string) $profile->umkm_ai_key), [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $promptText],
                            ],
                        ],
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
                Log::warning('[UmkmVoiceOver] Gemini TTS gagal', ['status' => $resp->status(), 'error' => $errMsg]);

                return [
                    'success' => false,
                    'message' => "Gemini TTS gagal: {$errMsg}. Anda tetap bisa memakai Rekam Mikrofon atau Unggah Audio.",
                ];
            }

            $inline = $resp->json('candidates.0.content.parts.0.inlineData');
            $b64 = is_array($inline) ? (string) ($inline['data'] ?? '') : '';
            $mime = is_array($inline) ? strtolower((string) ($inline['mimeType'] ?? '')) : '';

            if ($b64 === '') {
                return ['success' => false, 'message' => 'Gemini TTS tidak mengembalikan data audio. Coba ulangi atau gunakan Rekam Mikrofon.'];
            }

            $rawBytes = base64_decode($b64, true);
            if ($rawBytes === false || strlen($rawBytes) < 100) {
                return ['success' => false, 'message' => 'Data audio dari Gemini TTS tidak valid.'];
            }

            // Gemini TTS typically returns audio/L16;codec=pcm;rate=24000 -> wrap as WAV
            if (str_contains($mime, 'wav') || str_starts_with($rawBytes, 'RIFF')) {
                $wavBytes = $rawBytes;
                $sampleRate = 24000;
            } else {
                $sampleRate = 24000;
                if (preg_match('/rate=(\d+)/', $mime, $rm)) {
                    $sampleRate = max(8000, min(48000, (int) $rm[1]));
                }
                $wavBytes = $this->pcm16MonoToWav($rawBytes, $sampleRate);
            }

            $relDir = "social_videos/vo/{$campaignId}";
            Storage::disk('public')->makeDirectory($relDir);
            $relPath = "{$relDir}/vo_tts_".now()->format('YmdHis').'_'.Str::random(5).'.wav';
            Storage::disk('public')->put($relPath, $wavBytes);

            $pcmLen = max(0, strlen($wavBytes) - 44);
            $durationEst = round($pcmLen / ($sampleRate * 2), 1);

            return [
                'success' => true,
                'path' => $relPath,
                'url' => asset('storage/'.$relPath),
                'duration_est' => $durationEst,
            ];
        } catch (\Throwable $e) {
            Log::warning('[UmkmVoiceOver] Gemini TTS exception', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'message' => 'Koneksi ke Gemini TTS bermasalah: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Store uploaded or browser-recorded voice over audio safely under social_videos/vo/{id}/.
     */
    public function storeUploadedAudio(UploadedFile $file, int $campaignId): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'webm');
        if (! in_array($ext, ['mp3', 'wav', 'm4a', 'webm', 'ogg'], true)) {
            $ext = 'webm';
        }

        $relDir = "social_videos/vo/{$campaignId}";
        Storage::disk('public')->makeDirectory($relDir);

        return $file->storeAs($relDir, 'vo_user_'.now()->format('YmdHis').'_'.Str::random(5).'.'.$ext, 'public');
    }

    /**
     * Wrap raw 16-bit signed little-endian mono PCM into a standard RIFF WAV container.
     */
    public function pcm16MonoToWav(string $pcmBytes, int $sampleRate = 24000): string
    {
        $numChannels = 1;
        $bitsPerSample = 16;
        $byteRate = $sampleRate * $numChannels * ($bitsPerSample / 8);
        $blockAlign = $numChannels * ($bitsPerSample / 8);
        $dataSize = strlen($pcmBytes);
        $chunkSize = 36 + $dataSize;

        $header = 'RIFF'
            .pack('V', $chunkSize)
            .'WAVE'
            .'fmt '
            .pack('V', 16)
            .pack('v', 1) // PCM format
            .pack('v', $numChannels)
            .pack('V', $sampleRate)
            .pack('V', (int) $byteRate)
            .pack('v', (int) $blockAlign)
            .pack('v', $bitsPerSample)
            .'data'
            .pack('V', $dataSize);

        return $header.$pcmBytes;
    }

    /**
     * Word count helper for Indonesian VO script pacing.
     */
    public function countWords(string $text): int
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');
        if ($clean === '') {
            return 0;
        }

        return count(explode(' ', $clean));
    }
}
