<?php

namespace App\Services\SocialMedia;

/**
 * Mesin gaya penulisan atraktif berbasis kerangka H-V-B-C (Hook - Visual Sync - Body - CTA)
 * yang tetap faktual (Zero Fabrication), bebas klise birokrasi/AI-slop, dan patuh kaidah wilayah dinamis.
 */
class AttractiveCopyStyleService
{
    public const STYLE_ATRAKTIF = 'atraktif';

    public const STYLE_CEPAT_VIDEO = 'cepat_video';

    public const STYLE_CERITA = 'cerita';

    public const STYLE_RESMI = 'resmi';

    public const MEDIA_SINGLE_PHOTO = 'single_photo';

    public const MEDIA_CAROUSEL = 'carousel';

    public const MEDIA_VIDEO = 'video';

    /**
     * Daftar opsi gaya penulisan untuk dropdown Web & menu WhatsApp.
     *
     * @return array<string, array{label: string, short: string, description: string}>
     */
    public function styleOptions(): array
    {
        return [
            self::STYLE_ATRAKTIF => [
                'label' => 'Atraktif & Hangat',
                'short' => 'Atraktif',
                'description' => 'Hook kuat di baris pertama, kalimat ringkas ramah, poin mudah dipindai, CTA organik.',
            ],
            self::STYLE_CEPAT_VIDEO => [
                'label' => 'Video Punchy (3-Detik Hook)',
                'short' => 'Video',
                'description' => 'Super ringkas, dilengkapi teks sampul 3 detik pertama, menahan watch-time & memancing komentar.',
            ],
            self::STYLE_CERITA => [
                'label' => 'Storytelling Warga',
                'short' => 'Cerita',
                'description' => 'Mengangkat sisi manusiawi dan proses nyata di balik kegiatan atau produk lokal.',
            ],
            self::STYLE_RESMI => [
                'label' => 'Jurnalistik Resmi (EYD V)',
                'short' => 'Resmi',
                'description' => 'Formal, lugas, netral bergaya rilis pers pemerintahan.',
            ],
        ];
    }

    public function styleLabel(?string $style): string
    {
        $options = $this->styleOptions();
        $code = $style && isset($options[$style]) ? $style : self::STYLE_ATRAKTIF;

        return $options[$code]['label'];
    }

    public function detectMediaType(bool $hasVideo, int $photoCount): string
    {
        if ($hasVideo) {
            return self::MEDIA_VIDEO;
        }

        if ($photoCount >= 2) {
            return self::MEDIA_CAROUSEL;
        }

        return self::MEDIA_SINGLE_PHOTO;
    }

    /**
     * Normalisasi kode/alias gaya penulisan; default cerdas mengikuti jenis media.
     */
    public function normalizeStyle(?string $raw, string $mediaType = self::MEDIA_SINGLE_PHOTO): string
    {
        $clean = strtolower(trim((string) $raw));
        $clean = str_replace(['-', ' '], '_', $clean);

        if ($clean === '') {
            return $mediaType === self::MEDIA_VIDEO
                ? self::STYLE_CEPAT_VIDEO
                : self::STYLE_ATRAKTIF;
        }

        return match ($clean) {
            'atraktif', 'hangat', 'menarik', 'engaging', 'default' => self::STYLE_ATRAKTIF,
            'video', 'cepat', 'cepat_video', 'punchy', 'tiktok', 'reels', 'shorts' => self::STYLE_CEPAT_VIDEO,
            'cerita', 'story', 'storytelling', 'humanis', 'kisah' => self::STYLE_CERITA,
            'resmi', 'formal', 'baku', 'jurnalistik', 'dinas', 'eyd' => self::STYLE_RESMI,
            default => $mediaType === self::MEDIA_VIDEO
                ? self::STYLE_CEPAT_VIDEO
                : self::STYLE_ATRAKTIF,
        };
    }

    /**
     * Parse perintah WhatsApp: `GAYA <nama>` (contoh: GAYA VIDEO, GAYA CERITA, GAYA RESMI, GAYA ATRAKTIF).
     */
    public function parseStyleCommand(string $text): ?string
    {
        if (! preg_match('/^gaya\s+([a-z0-9_\-\s]+?)[\s.!]*$/iu', trim($text), $m)) {
            return null;
        }

        $token = strtolower(trim((string) $m[1]));
        $token = str_replace(['-', ' '], '_', $token);

        return match ($token) {
            'atraktif', 'hangat', 'menarik', 'engaging' => self::STYLE_ATRAKTIF,
            'video', 'cepat', 'cepat_video', 'punchy', 'tiktok', 'reels', 'shorts' => self::STYLE_CEPAT_VIDEO,
            'cerita', 'story', 'storytelling', 'humanis', 'kisah' => self::STYLE_CERITA,
            'resmi', 'formal', 'baku', 'jurnalistik', 'dinas', 'eyd' => self::STYLE_RESMI,
            default => null,
        };
    }

    /**
     * Susun instruksi prompt H-V-B-C untuk modul Berita (NewsAiWriterService & NewsSocialCopyService).
     */
    public function buildNewsPromptGuidelines(
        string $style,
        string $mediaType,
        string $regionLabel,
        bool $fbFirstComment,
        bool $socialOnly = false
    ): string {
        $resolvedStyle = $this->normalizeStyle($style, $mediaType);
        $styleRule = $this->describeStyleTone($resolvedStyle, 'news');
        $mediaRule = $this->describeMediaSync($mediaType, 'news');

        if ($socialOnly) {
            $fbEnding = 'Jangan masukkan URL website dan jangan arahkan ke tautan web (konten ini khusus media sosial). Akhiri dengan ajakan diskusi/berbagi warga yang hangat dan alami.';
            $igEnding = "Jangan masukkan URL website. Akhiri dengan ajakan berbagi ke grup keluarga atau warga Kecamatan {$regionLabel} yang relevan, wajib diakhiri tanda titik.";
        } else {
            $fbEnding = $fbFirstComment
                ? 'Jangan masukkan URL di badan; akhiri dengan kalimat baku "Baca selengkapnya pada tautan di kolom komentar pertama."'
                : "Sertakan ajakan membaca di website resmi Kecamatan {$regionLabel}.";
            $igEnding = "Akhiri dengan kalimat baku \"Baca selengkapnya di website resmi Kecamatan {$regionLabel}.\" (wajib diakhiri tanda titik).";
        }

        $coverHookRule = $mediaType === self::MEDIA_VIDEO
            ? '- video_cover_hook: WAJIB isi 3-6 kata tegas & faktual (maks. 48 karakter) untuk teks sampul 3 detik pertama video, tanpa tanda seru berlebihan.'
            : '- video_cover_hook: isi string kosong "" karena media bukan video.';

        return "KERANGKA PENULISAN H-V-B-C (GAYA: {$this->styleLabel($resolvedStyle)} | MEDIA: {$mediaType}):\n"
            ."{$styleRule}\n"
            ."{$mediaRule}\n"
            ."ATURAN WAJIB ANTI-SLOP & KEAMANAN REDACTIONAL:\n"
            ."- Zero Fabrication: dilarang mengarang angka, nama, tanggal, lokasi, kutipan, atau fakta di luar input.\n"
            ."- Dilarang klise: \"Dalam rangka mewujudkan\", \"sinergi yang luar biasa\", \"antusiasme warga yang membludak\", \"tidak dapat dipungkiri\", atau tanda seru berlebihan (!!!).\n"
            ."- DILARANG memakai kata \"Simak\" maupun \"Simpan\" di caption facebook maupun instagram.\n"
            ."- DILARANG memakai tagar sampah (#fyp, #viral, #trending, #instagood, #berita) dan jangan tulis daftar tagar di badan teks facebook/instagram/tiktok.\n"
            ."- Tanpa tanda bintang (*) dan tanpa URL mentah di badan caption.\n"
            ."ATURAN PER PLATFORM:\n"
            ."- facebook: 2 paragraf ringkas dengan hook relevan di baris pertama. {$fbEnding}\n"
            ."- instagram: baris pertama hook tajam <= 120 karakter + poin ringkas faktual + {$igEnding}\n"
            ."- tiktok_title: judul singkat <= 90 karakter yang memicu rasa ingin tahu faktual.\n"
            ."- tiktok: 1-2 kalimat utuh <= 145 karakter bermuatan kata kunci lokal + 1 pertanyaan ringan terkait lokasi/warga untuk memicu komentar organik (wajib diakhiri tanda baca).\n"
            ."{$coverHookRule}\n"
            .'- contextual_hashtags: 5-8 tagar spesifik konten Bahasa Indonesia baku PascalCase (tanpa menduplikasi nama kabupaten/kecamatan terpisah).';
    }

    /**
     * Susun instruksi prompt H-V-B-C untuk modul Promosi UMKM.
     */
    public function buildUmkmPromptGuidelines(
        string $style,
        string $mediaType,
        string $regionLabel
    ): string {
        $resolvedStyle = $this->normalizeStyle($style, $mediaType);
        $styleRule = $this->describeStyleTone($resolvedStyle, 'umkm');
        $mediaRule = $this->describeMediaSync($mediaType, 'umkm');

        $coverHookRule = $mediaType === self::MEDIA_VIDEO
            ? '- video_cover_hook: WAJIB isi 3-6 kata menggugah & faktual (maks. 48 karakter) untuk teks sampul 3 detik pertama video.'
            : '- video_cover_hook: isi string kosong "" karena media bukan video.';

        return "KERANGKA PENULISAN H-V-B-C UMKM (GAYA: {$this->styleLabel($resolvedStyle)} | MEDIA: {$mediaType}):\n"
            ."{$styleRule}\n"
            ."{$mediaRule}\n"
            ."- Gunakan bahasa Indonesia hangat, menggugah minat beli secara jujur, tidak lebay.\n"
            ."- DILARANG mengarang harga, diskon, stok, sertifikasi Halal/BPOM/PIRT/organik, alamat, atau testimoni yang tidak ada pada data.\n"
            ."- Sisipkan kata kunci pencarian lokal secara alami (produk, desa, Kecamatan {$regionLabel}).\n"
            ."- DILARANG memakai #fyp, #viral, #trending, #instagood, #explorepage.\n"
            ."- Jangan menulis daftar tagar panjang di badan teks facebook/instagram/tiktok; letakkan 4-6 tagar spesifik produk/rasa/bahan/momen di contextual_hashtags.\n"
            ."{$coverHookRule}\n"
            .'- Sertakan CTA organik untuk menyimpan/membagikan ke keluarga & tetangga (bukan engagement bait).';
    }

    /**
     * Buat teks sampul 3 detik pertama yang ringkas, punchy, dan 100% faktual (<= 48 karakter).
     */
    public function buildDeterministicVideoCoverHook(string $title, ?string $location = null): string
    {
        $cleanTitle = trim((string) preg_replace('/\s+/', ' ', strip_tags($title)));
        if ($cleanTitle === '') {
            return $location ? 'Update dari '.mb_substr(trim($location), 0, 32) : 'Info Terbaru Warga';
        }

        // Buang awalan birokrasi umum agar 3 detik pertama langsung ke inti
        $short = (string) preg_replace(
            '/^(pemerintah\s+kecamatan\s+[a-z\s]+|kecamatan\s+[a-z]+)\s+(lakukan|melaksanakan|menggelar|adakan|mengadakan|kegiatan)\s+/iu',
            '',
            $cleanTitle
        );
        $short = trim($short, ' .,-–—:|');

        if ($location !== null && trim($location) !== '') {
            $locClean = trim($location);
            if (! str_contains(mb_strtolower($short), mb_strtolower($locClean)) && mb_strlen($short.' — '.$locClean) <= 48) {
                $short .= ' — '.$locClean;
            }
        }

        if (mb_strlen($short) <= 48) {
            return $short;
        }

        $truncated = mb_substr($short, 0, 48);
        $lastSpace = mb_strrpos($truncated, ' ');
        if ($lastSpace !== false && $lastSpace >= 20) {
            $truncated = mb_substr($truncated, 0, $lastSpace);
        }

        return rtrim($truncated, ' .,-–—:|');
    }

    /**
     * Susun fallback caption deterministik yang atraktif, adaptif terhadap media/gaya/mode,
     * dan tetap mematuhi seluruh standar EYD V serta guardrail Berita.
     *
     * @param  array{
     *   judul: string,
     *   ringkasan?: string,
     *   konten_plain?: string,
     *   region_label: string,
     *   public_url?: string,
     *   fb_first_comment?: bool,
     *   copy_style?: ?string,
     *   media_type?: ?string,
     *   social_only?: bool
     * }  $params
     * @return array{facebook: string, instagram: string, tiktok: string, tiktok_title: string, video_cover_hook: string, copy_style: string, media_type: string}
     */
    public function buildDeterministicNewsCopy(array $params): array
    {
        $judul = trim(strip_tags((string) ($params['judul'] ?? '')));
        $ringkasan = trim(strip_tags((string) ($params['ringkasan'] ?? '')));
        $kontenPlain = trim((string) ($params['konten_plain'] ?? ''));
        $regionLabel = trim((string) ($params['region_label'] ?? 'Kecamatan')) ?: 'Kecamatan';
        $publicUrl = trim((string) ($params['public_url'] ?? ''));
        $fbFirstComment = (bool) ($params['fb_first_comment'] ?? true);
        $socialOnly = (bool) ($params['social_only'] ?? false);
        $mediaType = in_array($params['media_type'] ?? '', [self::MEDIA_VIDEO, self::MEDIA_CAROUSEL, self::MEDIA_SINGLE_PHOTO], true)
            ? (string) $params['media_type']
            : self::MEDIA_SINGLE_PHOTO;
        $style = $this->normalizeStyle($params['copy_style'] ?? null, $mediaType);

        $excerpt = $ringkasan !== ''
            ? $ringkasan
            : ($kontenPlain !== '' ? mb_substr($kontenPlain, 0, 220) : $judul);
        $excerpt = rtrim(trim($excerpt));
        if ($excerpt !== '' && ! preg_match('/[.!?]$/u', $excerpt)) {
            $excerpt .= '.';
        }

        $videoCoverHook = $mediaType === self::MEDIA_VIDEO
            ? $this->buildDeterministicVideoCoverHook($judul)
            : '';

        if ($socialOnly) {
            $fbEnd = "Bagikan info ini ke warga Kecamatan {$regionLabel} yang membutuhkan.";
            $igEnd = "Bagikan ke grup keluarga atau warga Kecamatan {$regionLabel}.";
        } else {
            $fbEnd = $fbFirstComment
                ? 'Baca selengkapnya pada tautan di kolom komentar pertama.'
                : ($publicUrl !== '' ? "Baca selengkapnya: {$publicUrl}" : "Informasi resmi Pemerintah Kecamatan {$regionLabel}.");
            $igEnd = "Baca selengkapnya di website resmi Kecamatan {$regionLabel}.";
        }

        $carouselHint = $mediaType === self::MEDIA_CAROUSEL ? "\nGeser foto untuk melihat dokumentasi lengkap." : '';
        $videoHint = $mediaType === self::MEDIA_VIDEO ? ' Lihat langsung suasana lengkapnya di video ini.' : '';

        if ($style === self::STYLE_CEPAT_VIDEO && $mediaType === self::MEDIA_VIDEO) {
            $fbBody = "{$videoCoverHook}\n\n{$excerpt}{$videoHint}\n\n{$fbEnd}";
            $igHook = mb_substr($videoCoverHook !== '' ? $videoCoverHook : $judul, 0, 118);
            $igBody = "{$igHook}\n\n• {$excerpt}\n\n{$igEnd}";
            $ttBody = $this->compactSentence("{$judul}.{$videoHint} Bagaimana menurut warga {$regionLabel}?", 145);
        } elseif ($style === self::STYLE_CERITA) {
            $fbBody = "Kabar terbaru dari {$regionLabel}: {$judul}\n\n{$excerpt}{$carouselHint}{$videoHint}\n\n{$fbEnd}";
            $igHook = mb_substr("Kabar dari {$regionLabel}: {$judul}", 0, 118);
            $igBody = "{$igHook}\n\n• {$excerpt}{$carouselHint}\n\n{$igEnd}";
            $ttBody = $this->compactSentence("Kabar dari {$regionLabel}: {$judul} — {$excerpt}", 145);
        } elseif ($style === self::STYLE_RESMI) {
            $fbBody = "{$judul}\n\n{$excerpt}{$carouselHint}\n\n{$fbEnd}";
            $igHook = mb_substr($judul, 0, 118);
            $igBody = "{$igHook}\n\n• {$excerpt}{$carouselHint}\n\n{$igEnd}";
            $ttBody = $this->compactSentence("{$judul} — {$excerpt}", 145);
        } else {
            // STYLE_ATRAKTIF (default)
            $fbBody = "{$judul}\n\n{$excerpt}{$carouselHint}{$videoHint}\n\n{$fbEnd}";
            $igHook = mb_substr($judul, 0, 118);
            $igBody = "{$igHook}\n\n• {$excerpt}{$carouselHint}\n\n{$igEnd}";
            $ttBody = $this->compactSentence("{$judul} — {$excerpt}", 145);
        }

        // Guardrail: pastikan tidak ada kata terlarang di fallback Berita
        $fbBody = $this->ensureTerminalPunctuation($this->scrubForbiddenNewsWords($fbBody));
        $igBody = $this->ensureTerminalPunctuation($this->scrubForbiddenNewsWords($igBody));
        $ttBody = $this->ensureTerminalPunctuation($this->scrubForbiddenNewsWords($ttBody));

        return [
            'facebook' => $fbBody,
            'instagram' => $igBody,
            'tiktok' => $ttBody,
            'tiktok_title' => mb_substr($judul, 0, 90),
            'video_cover_hook' => $videoCoverHook,
            'copy_style' => $style,
            'media_type' => $mediaType,
        ];
    }

    protected function describeStyleTone(string $style, string $domain): string
    {
        return match ($style) {
            self::STYLE_CEPAT_VIDEO => 'TONE (Video Punchy / 3-Detik Hook): Kalimat pertama langsung memancing berhenti scroll (manfaat/POV/fakta kunci). Super padat, berorientasi watch-time (jangan membocorkan seluruh detail cerita agar orang menonton video sampai habis).',
            self::STYLE_CERITA => $domain === 'umkm'
                ? 'TONE (Storytelling Warga): Buka dengan cerita hangat dari dapur/usaha warga lokal dan alasan produk ini layak dicoba, tetap 100% faktual tanpa mengarang.'
                : 'TONE (Storytelling Warga): Angkat sisi manusiawi dan dampak nyata bagi keseharian warga di lapangan dengan alur singkat yang mengalir.',
            self::STYLE_RESMI => 'TONE (Jurnalistik Resmi EYD V): Formal, lugas, objektif bergaya rilis pers pemerintahan. Tetap rapi dan mudah dipindai di layar ponsel.',
            default => $domain === 'umkm'
                ? 'TONE (Atraktif & Hangat): Hook pertanyaan/manfaat di baris pertama, ritme kalimat pendek (10-16 kata), enak dibaca di HP, ramah tanpa berlebihan.'
                : 'TONE (Atraktif & Hangat): Baris pertama langsung menjawab "kenapa warga perlu peduli?", kalimat aktif pendek (10-18 kata), komunikatif namun tetap kredibel.',
        };
    }

    protected function describeMediaSync(string $mediaType, string $domain): string
    {
        return match ($mediaType) {
            self::MEDIA_VIDEO => $domain === 'umkm'
                ? 'SINKRON MEDIA (VIDEO): Buat caption pendamping yang membuat penonton ingin menonton video produk sampai selesai + ajakan komentar ringan.'
                : 'SINKRON MEDIA (VIDEO): Gunakan gaya POV/fakta singkat yang membuat penonton menonton video sampai habis (jangan menyalin ulang seluruh artikel ke caption).',
            self::MEDIA_CAROUSEL => 'SINKRON MEDIA (CAROUSEL >= 2 FOTO): Sisipkan arahan visual halus untuk menggeser foto (contoh: "Geser foto untuk melihat detailnya.").',
            default => 'SINKRON MEDIA (1 FOTO): Padat dan mudah dipindai dalam 5 detik (maksimal 2 kalimat per paragraf + poin singkat bila perlu).',
        };
    }

    protected function compactSentence(string $text, int $maxChars): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($clean) <= $maxChars) {
            return $clean;
        }

        $cut = mb_substr($clean, 0, $maxChars - 1);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace >= 40) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, ' ,;:-–—').'.';
    }

    protected function scrubForbiddenNewsWords(string $text): string
    {
        return trim((string) preg_replace('/\b(simak|simpan)\b/iu', 'lihat', $text));
    }

    protected function ensureTerminalPunctuation(string $text): string
    {
        $clean = trim($text);
        if ($clean === '') {
            return '';
        }

        if (! preg_match('/[.!?]$/u', $clean)) {
            $clean .= '.';
        }

        return $clean;
    }
}
