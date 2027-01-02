<?php

namespace App\Services\Media;

use App\Models\Berita;
use App\Models\UmkmBlastCampaign;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Generator auto-storyboard 1-klik untuk Mode A (Montage Kegiatan Beat-Synced)
 * dan Mode B (Editorial Narasi + VO + Subtitle) lintas Berita & UMKM.
 * Memakai API key AI Studio UMKM/Medsos yang terisolasi dengan fallback deterministik anti-slop.
 */
class ShortVideoStoryboardService
{
    /**
     * @param  array<int, array<string, mixed>>  $slidesInput
     * @return array<string, mixed>
     */
    public function buildForBerita(Berita $berita, string $mode = 'montage_beat', array $slidesInput = [], bool $allowAi = true): array
    {
        $berita->loadMissing('desa');
        $profile = appProfile();
        $region = trim((string) ($profile?->region_name ?? '')) ?: 'Wilayah Setempat';
        $fiveW = is_array($berita->five_w_one_h) ? $berita->five_w_one_h : [];

        $dateObj = $berita->published_at ?: $berita->created_at ?: now();
        $dateLabel = Str::upper($dateObj->locale('id')->isoFormat('D MMMM YYYY'));
        $desaLabel = $berita->desa ? 'Desa '.$berita->desa->nama_desa : $region;
        $location = trim((string) ($fiveW['where'] ?? '')) ?: $desaLabel;
        $who = trim((string) ($fiveW['who'] ?? ''));

        $contactValue = trim((string) ($profile?->whatsapp_bot_number ?? $profile?->phone ?? ''));
        $fallback = $this->deterministicBeritaStoryboard($berita, $mode, $slidesInput, $dateLabel, $location, $who, $region, $contactValue);

        if ($allowAi && $profile && $profile->is_umkm_ai_active && ! empty($profile->umkm_ai_key) && ($profile->umkm_ai_provider ?? 'gemini') === 'gemini') {
            $aiDraft = $this->tryGeminiStoryboard([
                'domain' => 'berita',
                'mode' => $mode,
                'title' => (string) $berita->judul,
                'summary' => (string) ($berita->ringkasan ?: Str::limit(strip_tags((string) $berita->konten), 300)),
                'category' => (string) ($berita->kategori ?? 'Pemerintahan'),
                'region' => $region,
                'location' => $location,
                'who' => $who,
                'slide_count' => max(1, count($slidesInput)),
            ], (string) $profile->umkm_ai_key);

            if ($aiDraft !== null) {
                return $this->mergeStoryboard($fallback, $aiDraft);
            }
        }

        return $fallback;
    }

    /**
     * @param  array<int, array<string, mixed>>  $slidesInput
     * @return array<string, mixed>
     */
    public function buildForUmkm(UmkmBlastCampaign $campaign, string $mode = 'montage_beat', array $slidesInput = [], bool $allowAi = true): array
    {
        $campaign->loadMissing(['umkm', 'product']);
        $profile = appProfile();
        $region = trim((string) ($profile?->region_name ?? '')) ?: 'Wilayah Setempat';
        $umkm = $campaign->umkm;
        $product = $campaign->product;

        $namaProduk = trim((string) ($product?->nama_produk ?: $umkm?->nama_usaha ?: $campaign->title));
        $namaUsaha = trim((string) ($umkm?->nama_usaha ?: $campaign->title));
        $desa = trim((string) ($umkm?->desa ?: $region));
        $price = $product?->discount_price ?: $product?->harga;
        $hargaLabel = $price ? 'Rp '.number_format((float) $price, 0, ',', '.') : 'Harga Bersahabat';
        $dateLabel = Str::upper(now()->locale('id')->isoFormat('MMMM YYYY'));

        $fallback = $this->deterministicUmkmStoryboard($namaProduk, $namaUsaha, $desa, $hargaLabel, $dateLabel, $region, $mode, $slidesInput);

        if ($allowAi && $profile && $profile->is_umkm_ai_active && ! empty($profile->umkm_ai_key) && ($profile->umkm_ai_provider ?? 'gemini') === 'gemini') {
            $aiDraft = $this->tryGeminiStoryboard([
                'domain' => 'umkm',
                'mode' => $mode,
                'title' => $namaProduk.' — '.$namaUsaha,
                'summary' => "Produk lokal Desa {$desa}, {$hargaLabel}.",
                'category' => (string) ($umkm?->jenis_usaha ?? 'UMKM'),
                'region' => $region,
                'location' => 'Desa '.$desa,
                'who' => $namaUsaha,
                'slide_count' => max(1, count($slidesInput)),
            ], (string) $profile->umkm_ai_key);

            if ($aiDraft !== null) {
                return $this->mergeStoryboard($fallback, $aiDraft);
            }
        }

        return $fallback;
    }

    /**
     * @param  array<int, array<string, mixed>>  $slidesInput
     * @return array<string, mixed>
     */
    protected function deterministicBeritaStoryboard(
        Berita $berita,
        string $mode,
        array $slidesInput,
        string $dateLabel,
        string $location,
        string $who,
        string $region,
        string $contactValue
    ): array {
        $total = max(1, count($slidesInput));
        $kategori = Str::upper((string) ($berita->kategori ?: 'LIPUTAN'));
        $shortTitle = Str::limit(trim((string) $berita->judul), 36, '');

        $slides = [];
        for ($i = 0; $i < $total; $i++) {
            $num = $i + 1;
            $slides[] = [
                'order' => $num,
                'pill_text' => Str::limit($num === 1 ? $dateLabel : "SOROTAN {$num}/{$total}", 28, ''),
                'title' => $num === 1 ? $shortTitle : Str::limit($berita->kategori ? "{$berita->kategori} {$region}" : $shortTitle, 36, ''),
                'subtitle' => Str::limit($location, 48, ''),
            ];
        }

        $voSummary = trim(strip_tags((string) ($berita->ringkasan ?: $berita->judul)));
        $voScript = Str::limit(
            "Kabar dari {$region}. {$voSummary}. Kegiatan ini berlangsung di {$location}. Simak informasi selengkapnya melalui portal resmi {$region}.",
            380,
            ''
        );

        return [
            'mode' => $mode,
            'source' => 'deterministic',
            'intro' => [
                'date_label' => $dateLabel,
                'title_label' => Str::limit("LIPUTAN {$kategori}", 26, ''),
                'teaser_hooks' => ['CEK LAPANGAN', 'SELENGKAPNYA'],
            ],
            'slides' => $slides,
            'closing' => [
                'badge' => Str::limit("{$total} / {$total} DOKUMENTASI", 28, ''),
                'title_lines' => [
                    Str::limit($shortTitle, 28, ''),
                    Str::limit($region, 28, ''),
                ],
                'leader_label' => $who !== '' ? Str::limit($who, 44, '') : '',
                'contact_label' => $contactValue !== '' ? 'LAYANAN INFORMASI' : '',
                'contact_value' => $contactValue,
                'footer' => "{$dateLabel} · {$region}",
            ],
            'vo_script' => $voScript,
            'hook_text' => Str::limit((string) $berita->judul, 46, ''),
            'info_text' => Str::limit($location, 52, ''),
            'cta_text' => "Info Lengkap di Portal {$region}",
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $slidesInput
     * @return array<string, mixed>
     */
    protected function deterministicUmkmStoryboard(
        string $namaProduk,
        string $namaUsaha,
        string $desa,
        string $hargaLabel,
        string $dateLabel,
        string $region,
        string $mode,
        array $slidesInput
    ): array {
        $total = max(1, count($slidesInput));
        $slides = [];
        for ($i = 0; $i < $total; $i++) {
            $num = $i + 1;
            $slides[] = [
                'order' => $num,
                'pill_text' => $num === 1 ? 'PRODUK LOKAL' : "FOTO {$num}/{$total}",
                'title' => Str::limit($namaProduk, 36, ''),
                'subtitle' => Str::limit($num === 1 ? "{$hargaLabel} · Desa {$desa}" : $namaUsaha, 48, ''),
            ];
        }

        $voScript = "Lagi cari {$namaProduk} asli buatan warga Desa {$desa}? Ada {$namaUsaha} dengan {$hargaLabel}. Yuk dukung UMKM lokal {$region}, pesan langsung via WhatsApp lewat tautan yang tersedia!";

        return [
            'mode' => $mode,
            'source' => 'deterministic',
            'intro' => [
                'date_label' => $dateLabel,
                'title_label' => 'UMKM PILIHAN',
                'teaser_hooks' => ['ASLI LOKAL', 'YUK LARISIN'],
            ],
            'slides' => $slides,
            'closing' => [
                'badge' => 'PROMO UMKM LOKAL',
                'title_lines' => [
                    Str::limit($namaProduk, 28, ''),
                    Str::limit($hargaLabel, 28, ''),
                ],
                'leader_label' => Str::limit($namaUsaha, 44, ''),
                'contact_label' => 'LOKASI USAHA',
                'contact_value' => "Desa {$desa}, {$region}",
                'footer' => "{$dateLabel} · {$region}",
            ],
            'vo_script' => Str::limit($voScript, 380, ''),
            'hook_text' => Str::limit("{$namaProduk} Asli {$desa}!", 46, ''),
            'info_text' => Str::limit("{$hargaLabel} · Desa {$desa}", 52, ''),
            'cta_text' => 'Pesan WA — Klik Link di Bio / Komentar',
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>|null
     */
    protected function tryGeminiStoryboard(array $ctx, string $apiKey): ?array
    {
        $prompt = "Buat JSON storyboard video pendek 9:16 berbahasa Indonesia yang faktual, ringkas, dan tidak klise (dilarang mengarang fakta/angka).\n"
            .'Konteks: '.json_encode($ctx, JSON_UNESCAPED_UNICODE)."\n"
            .'Kembalikan HANYA JSON valid dengan format: '
            .'{"intro":{"title_label":"max 24 char","teaser_hooks":["2 kata","2 kata"]},'
            .'"slides":[{"pill_text":"max 24 char","title":"max 34 char","subtitle":"max 44 char"}],'
            .'"closing":{"badge":"max 24 char","title_lines":["baris 1 max 26 char","baris 2 max 26 char"]},'
            .'"vo_script":"30-50 kata natural","hook_text":"max 44 char","info_text":"max 48 char","cta_text":"max 48 char"}';

        try {
            $resp = Http::timeout(20)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->acceptJson()
                ->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key='.urlencode($apiKey), [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature' => 0.4,
                    ],
                ]);

            if (! $resp->successful()) {
                return null;
            }

            $raw = trim((string) ($resp->json('candidates.0.content.parts.0.text') ?? ''));
            $raw = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw) ?? $raw;
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable $e) {
            Log::info('[ShortVideoStoryboard] Fallback deterministik dipakai', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $fallback
     * @param  array<string, mixed>  $ai
     * @return array<string, mixed>
     */
    protected function mergeStoryboard(array $fallback, array $ai): array
    {
        $out = $fallback;
        $out['source'] = 'ai';

        if (! empty($ai['intro']['title_label']) && is_string($ai['intro']['title_label'])) {
            $out['intro']['title_label'] = Str::limit(trim($ai['intro']['title_label']), 26, '');
        }
        if (isset($ai['intro']['teaser_hooks']) && is_array($ai['intro']['teaser_hooks']) && count($ai['intro']['teaser_hooks']) >= 2) {
            $out['intro']['teaser_hooks'] = [
                Str::limit(trim((string) $ai['intro']['teaser_hooks'][0]), 18, ''),
                Str::limit(trim((string) $ai['intro']['teaser_hooks'][1]), 18, ''),
            ];
        }
        if (! empty($ai['slides']) && is_array($ai['slides'])) {
            foreach ($out['slides'] as $idx => &$slide) {
                $aiSlide = $ai['slides'][$idx] ?? null;
                if (! is_array($aiSlide)) {
                    continue;
                }
                if (! empty($aiSlide['pill_text'])) {
                    $slide['pill_text'] = Str::limit(trim((string) $aiSlide['pill_text']), 28, '');
                }
                if (! empty($aiSlide['title'])) {
                    $slide['title'] = Str::limit(trim((string) $aiSlide['title']), 36, '');
                }
                if (! empty($aiSlide['subtitle'])) {
                    $slide['subtitle'] = Str::limit(trim((string) $aiSlide['subtitle']), 48, '');
                }
            }
            unset($slide);
        }
        if (! empty($ai['closing']['badge'])) {
            $out['closing']['badge'] = Str::limit(trim((string) $ai['closing']['badge']), 28, '');
        }
        if (! empty($ai['closing']['title_lines']) && is_array($ai['closing']['title_lines'])) {
            $lines = array_values(array_filter(array_map(fn ($l) => Str::limit(trim((string) $l), 28, ''), array_slice($ai['closing']['title_lines'], 0, 3))));
            if (! empty($lines)) {
                $out['closing']['title_lines'] = $lines;
            }
        }
        foreach (['vo_script', 'hook_text', 'info_text', 'cta_text'] as $k) {
            if (! empty($ai[$k]) && is_string($ai[$k])) {
                $max = $k === 'vo_script' ? 420 : 54;
                $out[$k] = Str::limit(trim($ai[$k]), $max, '');
            }
        }

        return $out;
    }
}
