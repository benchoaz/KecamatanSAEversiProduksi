<?php

namespace App\Services\SocialMedia;

use App\Models\AppProfile;
use App\Models\Desa;
use Illuminate\Support\Facades\Cache;

/**
 * Single Source of Truth untuk penyusunan & guardrail tagar media sosial
 * lintas domain (Berita & UMKM).
 *
 * Fitur utama:
 * - Kuota platform ketat (FB: 4, IG: 7, TikTok: 5, WA/Web: 0)
 * - Filter anti-slop (#fyp, #viral, #trending, #berita, dll.)
 * - Evidence guardrail untuk klaim sensitif (#halal, #bpom, #diskon, dll.)
 * - Deteksi nama desa otomatis dari tabel `desas` (di-cache 1 jam, zero hardcode)
 * - Pemisahan pool Seksi Kesra vs Trantibum serta topik pemerintahan lainnya
 */
class SocialHashtagEngine
{
    public const PLATFORM_LIMITS = [
        'facebook' => 4,
        'instagram' => 7,
        'tiktok' => 5,
        'whatsapp' => 0,
        'web' => 0,
    ];

    public const TIKTOK_CAPTION_MAX_LENGTH = 400;

    public const BLACKLIST = [
        'fyp',
        'foryou',
        'foryoupage',
        'viral',
        'viralindonesia',
        'trending',
        'like4like',
        'follow4follow',
        'l4l',
        'f4f',
        'instagood',
        'explorepage',
        'reelsinstagram',
        'tiktokviral',
        'indonesia',
        'berita',
        'fyppppppppppppppppppppppp',
    ];

    public const FORBIDDEN_CLAIMS_WITHOUT_EVIDENCE = [
        'halal',
        'bpom',
        'pirt',
        'sni',
        'organik',
        'diskon',
        'promo',
        'gratisongkir',
        'murahbanget',
        'terlaris',
    ];

    /**
     * Pool tagar per Seksi/topik pemerintahan (Kesra & Trantibum terpisah tegas).
     *
     * @var array<string, array{pattern: string, tags: array<int, string>}>
     */
    public const NEWS_SEKSI_POOLS = [
        'kesra' => [
            'pattern' => '/\b(bansos|blt|pkh|bpnt|nikah|kua|stunting|posyandu|pkk|lansia|disabilitas|santunan|keagamaan|masjid|bantuan sosial|kesra)\b/iu',
            'tags' => ['#Kesra', '#Bansos', '#KesejahteraanRakyat'],
        ],
        'trantibum' => [
            'pattern' => '/\b(satpol|trantib|trantibum|linmas|patroli|ketertiban|bencana|banjir|longsor|kebakaran|evakuasi|keamanan|forkopimcam|kamtibmas|penertiban)\b/iu',
            'tags' => ['#Trantibum', '#KetertibanUmum', '#TanggapBencana'],
        ],
        'pemerintahan' => [
            'pattern' => '/\b(musrenbang|rapat|koordinasi|pelantikan|perangkat desa|kades|camat|pemerintahan|apbdes|evaluasi)\b/iu',
            'tags' => ['#PelayananPublik', '#TataKelolaPemerintahan', '#SinergiDesa'],
        ],
        'pembangunan' => [
            'pattern' => '/\b(jalan|jembatan|irigasi|infrastruktur|pembangunan|fisik|drainase|proyek|perbaikan)\b/iu',
            'tags' => ['#PembangunanDesa', '#InfrastrukturDesa', '#ProbolinggoMembangun'],
        ],
        'ekonomi' => [
            'pattern' => '/\b(umkm|pupuk|kios|pertanian|panen|pasar|ekonomi|koperasi|bumdes|petani|nelayan)\b/iu',
            'tags' => ['#EkonomiLokal', '#UMKMLokal', '#KetahananPangan'],
        ],
        'kesehatan' => [
            'pattern' => '/\b(puskesmas|imunisasi|vaksin|dbd|fogging|kesehatan|gizi|bidan)\b/iu',
            'tags' => ['#KesehatanMasyarakat', '#GerakanHidupSehat'],
        ],
        'pendidikan' => [
            'pattern' => '/\b(sekolah|sd|smp|paud|guru|beasiswa|pendidikan|literasi|pramuka)\b/iu',
            'tags' => ['#Pendidikan', '#GenerasiMuda'],
        ],
    ];

    /**
     * Frasa kunci faktual -> tagar spesifik tanpa halusinasi.
     *
     * @var array<string, string>
     */
    protected const KEYWORD_PHRASE_MAP = [
        'kios pupuk' => '#KiosPupuk',
        'verifikasi lapangan' => '#VerifikasiLapangan',
        'kartu keluarga' => '#Adminduk',
        'akta kelahiran' => '#Adminduk',
        'ktp-el' => '#Adminduk',
        'e-ktp' => '#Adminduk',
        'ktp' => '#Adminduk',
        'ikd' => '#IdentitasKependudukanDigital',
        'loker' => '#InfoLoker',
        'lowongan kerja' => '#InfoLoker',
        'pasar murah' => '#PasarMurah',
        'rekomendasi nikah' => '#LayananNikah',
        'surat nikah' => '#LayananNikah',
        'bansos' => '#InfoBansos',
        'stunting' => '#CegahStunting',
        'musrenbang' => '#Musrenbang',
        'posyandu' => '#Posyandu',
        'forkopimcam' => '#Forkopimcam',
    ];

    /**
     * Token wilayah PascalCase tanpa awalan "Kecamatan"/"Kec.".
     */
    public function regionToken(?AppProfile $profile = null): string
    {
        $profile = $profile ?? appProfile();
        $rawRegion = trim((string) ($profile?->region_name ?: ''));
        $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion));

        return $this->toPascalToken($region) ?: 'Kecamatan';
    }

    /**
     * Nama wilayah bersih untuk teks bacaan (tanpa awalan "Kecamatan").
     */
    public function regionLabel(?AppProfile $profile = null): string
    {
        $profile = $profile ?? appProfile();
        $rawRegion = trim((string) ($profile?->region_name ?: ''));
        $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion));

        return $region !== '' ? $region : 'Kecamatan';
    }

    /**
     * Deteksi nama desa dari teks sumber menggunakan tabel `desas` (di-cache 1 jam).
     *
     * @return array<int, string>
     */
    public function detectDesaNames(string $text): array
    {
        $cleanText = mb_strtolower($text);
        if (trim($cleanText) === '') {
            return [];
        }

        try {
            $desaNames = Cache::remember('social_hashtag_engine:desa_names_v1', 3600, function () {
                return Desa::query()->pluck('nama_desa')->filter()->values()->all();
            });
        } catch (\Throwable) {
            return [];
        }

        $matched = [];
        foreach ((array) $desaNames as $name) {
            $desa = trim((string) $name);
            if ($desa === '' || mb_strlen($desa) < 3) {
                continue;
            }
            $pattern = '/\b'.preg_quote(mb_strtolower($desa), '/').'\b/u';
            if (preg_match($pattern, $cleanText)) {
                $matched[] = $desa;
            }
        }

        return array_values(array_unique($matched));
    }

    /**
     * Bersihkan satu token tagar, tolak blacklist anti-slop, dan terapkan evidence guardrail.
     */
    public function sanitizeTag(string $raw, string $sourceText = ''): ?string
    {
        $clean = ltrim(trim($raw), '#');
        $clean = (string) preg_replace('/[^a-zA-Z0-9_]/u', '', $clean);
        $len = mb_strlen($clean);

        if ($clean === '' || $len < 2 || $len > 32) {
            return null;
        }

        $lower = strtolower($clean);
        if (in_array($lower, self::BLACKLIST, true)) {
            return null;
        }

        if ($this->violatesEvidenceGuardrail($lower, $sourceText)) {
            return null;
        }

        return '#'.$clean;
    }

    /**
     * Parse string atau array tagar, sanitasi, dan deduplikasi case-insensitive.
     *
     * @param  string|array<int, string>  $raw
     * @return array<int, string>
     */
    public function parseTags(string|array $raw, string $sourceText = ''): array
    {
        $tokens = is_array($raw)
            ? $raw
            : (preg_split('/[\s,]+/u', trim($raw)) ?: []);

        $out = [];
        foreach ($tokens as $tok) {
            $sanitized = $this->sanitizeTag((string) $tok, $sourceText);
            if ($sanitized !== null) {
                $this->appendUnique($out, $sanitized);
            }
        }

        return $out;
    }

    /**
     * Ekstrak tagar topik faktual & Seksi (Kesra vs Trantibum vs lainnya) dari teks berita.
     *
     * @return array<int, string>
     */
    public function extractKeywordTags(string $text, string $kategori = '', int $max = 3): array
    {
        $lowerText = mb_strtolower($text);
        $tags = [];

        // 1. Frasa kunci spesifik faktual
        foreach (self::KEYWORD_PHRASE_MAP as $phrase => $tag) {
            if (count($tags) >= $max) {
                break;
            }
            if (preg_match('/\b'.preg_quote($phrase, '/').'\b/iu', $lowerText)) {
                $sanitized = $this->sanitizeTag($tag, $text);
                if ($sanitized !== null) {
                    $this->appendUnique($tags, $sanitized);
                }
            }
        }

        // 2. Pool Seksi berdasarkan isi teks (prioritas teks agar Kesra/Trantibum akurat)
        foreach (self::NEWS_SEKSI_POOLS as $cfg) {
            if (count($tags) >= $max) {
                break;
            }
            if (preg_match($cfg['pattern'], $lowerText)) {
                foreach ($cfg['tags'] as $poolTag) {
                    if (count($tags) >= $max) {
                        break;
                    }
                    $sanitized = $this->sanitizeTag($poolTag, $text);
                    if ($sanitized !== null) {
                        $this->appendUnique($tags, $sanitized);
                    }
                }
            }
        }

        // 3. Fallback dari kategori berita bila teks terlalu pendek
        $katKey = mb_strtolower(trim($kategori));
        if (count($tags) < $max && isset(self::NEWS_SEKSI_POOLS[$katKey])) {
            foreach (self::NEWS_SEKSI_POOLS[$katKey]['tags'] as $poolTag) {
                if (count($tags) >= $max) {
                    break;
                }
                $this->appendUnique($tags, $poolTag);
            }
        }

        return $tags;
    }

    /**
     * Gabungkan tagar dengan urutan prioritas ketat sesuai kuota platform:
     * 1. userTags (manual operator/admin)
     * 2. anchorTags (wilayah, desa, branded resmi)
     * 3. aiTags (kontekstual AI yang sudah disaring blacklist & evidence guardrail)
     * 4. fallbackTags (deterministik lokal/kategori/seksi)
     *
     * @param  array<int, string>  $userTags
     * @param  array<int, string>  $anchorTags
     * @param  array<int, string>  $aiTags
     * @param  array<int, string>  $fallbackTags
     * @return array<int, string>
     */
    public function mergeWithAiTags(
        string $platform,
        array $userTags,
        array $anchorTags,
        array $aiTags,
        array $fallbackTags,
        string $sourceText = ''
    ): array {
        $platform = strtolower(trim($platform));
        $limit = self::PLATFORM_LIMITS[$platform] ?? 5;

        if ($limit === 0) {
            return [];
        }

        $selected = [];
        $poolOrder = [
            ['tags' => $userTags, 'skip_redundant' => false],
            ['tags' => $anchorTags, 'skip_redundant' => false],
            ['tags' => $aiTags, 'skip_redundant' => true],
            ['tags' => $fallbackTags, 'skip_redundant' => true],
        ];
        foreach ($poolOrder as $group) {
            foreach ($group['tags'] as $raw) {
                if (count($selected) >= $limit) {
                    break 2;
                }
                $clean = $this->sanitizeTag((string) $raw, $sourceText);
                if ($clean === null) {
                    continue;
                }
                if ($group['skip_redundant'] && $this->isRedundantLocationTag($selected, $clean)) {
                    continue;
                }
                $this->appendUnique($selected, $clean);
            }
        }

        return $selected;
    }

    /**
     * Susun paket tagar & mentions untuk berita pada satu platform.
     *
     * @param  array<int, string>  $aiContextualTags
     * @param  array<int, string>  $userTags
     * @return array{
     *   hashtags: array<int, string>,
     *   hashtag_string: string,
     *   mentions: array<int, string>,
     *   mention_string: string,
     *   detected_desas: array<int, string>
     * }
     */
    public function buildForNews(
        string $platform,
        string $judul,
        string $bodyText,
        string $kategori = 'Pemerintahan',
        array $aiContextualTags = [],
        array $userTags = [],
        ?AppProfile $profile = null
    ): array {
        $platform = strtolower(trim($platform));
        $limit = self::PLATFORM_LIMITS[$platform] ?? 5;
        $profile = $profile ?? appProfile();
        $sourceText = trim($judul.' '.strip_tags($bodyText));

        if ($limit === 0) {
            return [
                'hashtags' => [],
                'hashtag_string' => '',
                'mentions' => [],
                'mention_string' => '',
                'detected_desas' => [],
            ];
        }

        $regionTag = $this->regionToken($profile);
        $anchorTags = $this->parseTags((string) ($profile?->social_default_hashtags ?? ''), $sourceText);
        if (empty($anchorTags)) {
            $anchorTags = ["#Kecamatan{$regionTag}", '#KabupatenProbolinggo'];
        } else {
            // Pastikan maksimal 2 tagar default agar slot kontekstual tetap tersedia
            $anchorTags = array_slice($anchorTags, 0, $platform === 'instagram' ? 2 : 1);
        }

        // Deteksi desa dari judul/isi berita
        $detectedDesas = $this->detectDesaNames($sourceText);
        $maxDesa = $platform === 'instagram' ? 2 : 1;
        foreach (array_slice($detectedDesas, 0, $maxDesa) as $desa) {
            $desaToken = $this->toPascalToken($desa);
            if ($desaToken !== '') {
                $this->appendUnique($anchorTags, "#Desa{$desaToken}");
            }
        }

        $cleanUserTags = $this->parseTags($userTags, $sourceText);
        $cleanAiTags = $this->parseTags($aiContextualTags, $sourceText);
        $fallbackTags = $this->extractKeywordTags($sourceText, $kategori, 4);

        $hashtags = $this->mergeWithAiTags($platform, $cleanUserTags, $anchorTags, $cleanAiTags, $fallbackTags, $sourceText);

        // Mentions hanya untuk Instagram & TikTok (bukan Facebook agar tidak spam)
        $mentions = [];
        if (in_array($platform, ['instagram', 'tiktok'], true)) {
            $tokens = preg_split('/[\s,]+/u', trim((string) ($profile?->social_default_mentions ?? ''))) ?: [];
            foreach ($tokens as $tok) {
                $m = $this->normalizeMention($tok);
                if ($m !== null) {
                    $this->appendUnique($mentions, $m);
                }
            }
        }

        return [
            'hashtags' => $hashtags,
            'hashtag_string' => implode(' ', $hashtags),
            'mentions' => $mentions,
            'mention_string' => implode(' ', $mentions),
            'detected_desas' => $detectedDesas,
        ];
    }

    /**
     * Hapus blok tagar trailing di akhir caption agar tidak terjadi duplikasi saat ditempel ulang.
     */
    public function stripInlineHashtags(string $caption): string
    {
        $clean = trim($caption);
        if ($clean === '') {
            return '';
        }

        $lines = preg_split('/\R/', $clean) ?: [];
        while (! empty($lines)) {
            $last = trim((string) end($lines));
            if ($last === '') {
                array_pop($lines);

                continue;
            }

            // Buang baris terakhir bila seluruh tokennya hanya #tagar atau @mention
            $withoutTokens = trim((string) preg_replace('/(?:^|\s)[#@][a-zA-Z0-9._-]+/u', ' ', $last));
            if ($withoutTokens === '') {
                array_pop($lines);

                continue;
            }

            // Jika baris terakhir berisi teks + trailing #tagar di ujung, potong tagar ujungnya saja
            if (preg_match('/(\s+#[a-zA-Z0-9_]+)+\s*$/u', $last)) {
                $lines[count($lines) - 1] = rtrim((string) preg_replace('/(\s+#[a-zA-Z0-9_]+)+\s*$/u', '', $last));
            }
            break;
        }

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /**
     * Tempel blok tagar (dan mentions opsional) secara rapi dan patuhi batas panjang karakter.
     *
     * @param  array<int, string>  $hashtags
     * @param  array<int, string>  $mentions
     */
    public function applyPlatformHashtags(string $caption, array $hashtags, array $mentions = [], ?int $maxLength = null): string
    {
        $body = $this->stripInlineHashtags($caption);

        // Bersihkan mentions yang sudah muncul di badan agar tidak dobel
        $extraMentions = [];
        foreach ($mentions as $m) {
            $m = trim((string) $m);
            if ($m !== '' && stripos($body, $m) === false) {
                $extraMentions[] = $m;
            }
        }

        $tailParts = [];
        $hashtagStr = trim(implode(' ', array_values(array_filter($hashtags))));
        if ($hashtagStr !== '') {
            $tailParts[] = $hashtagStr;
        }
        if (! empty($extraMentions)) {
            $tailParts[] = implode(' ', $extraMentions);
        }

        if (empty($tailParts)) {
            return $maxLength !== null ? mb_substr($body, 0, $maxLength) : $body;
        }

        $tail = implode("\n", $tailParts);
        if ($body === '') {
            return $maxLength !== null ? mb_substr($tail, 0, $maxLength) : $tail;
        }

        $separator = "\n\n";
        $combined = $body.$separator.$tail;

        if ($maxLength !== null && mb_strlen($combined) > $maxLength) {
            // Utamakan blok tagar utuh, potong badan kalimat pada batas kata (anti potong tengah kata)
            $available = $maxLength - mb_strlen($separator.$tail);
            if ($available >= 20) {
                $trimmedBody = $this->truncateAtWordBoundary($body, $available - 1).'…';
                $combined = $trimmedBody.$separator.$tail;
            } else {
                // Jika tagar sendiri terlalu panjang, kurangi tagar dari belakang (jangan potong di tengah kata)
                $fittingTags = $hashtags;
                while (! empty($fittingTags) && mb_strlen($body.$separator.implode(' ', $fittingTags)) > $maxLength) {
                    array_pop($fittingTags);
                }
                if (! empty($fittingTags)) {
                    $combined = $body.$separator.implode(' ', $fittingTags);
                } else {
                    $combined = $this->truncateAtWordBoundary($body, $maxLength);
                }
            }
        }

        return trim($combined);
    }

    /**
     * Ekstrak seluruh #tagar dari sebuah caption (untuk preview WA / counter UI).
     *
     * @return array<int, string>
     */
    public function extractHashtagsFromCaption(string $caption): array
    {
        if (trim($caption) === '') {
            return [];
        }

        preg_match_all('/#[a-zA-Z0-9_]+/u', $caption, $matches);
        $out = [];
        foreach ($matches[0] ?? [] as $tag) {
            $this->appendUnique($out, $tag);
        }

        return $out;
    }

    public function toPascalToken(string $text): string
    {
        $clean = trim((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text));
        if ($clean === '') {
            return '';
        }

        $words = preg_split('/\s+/u', $clean) ?: [];
        $joined = '';
        foreach ($words as $w) {
            $joined .= mb_strtoupper(mb_substr($w, 0, 1)).mb_substr($w, 1);
        }

        return (string) preg_replace('/[^a-zA-Z0-9]/', '', $joined);
    }

    /**
     * Potong teks pada batas kata terakhir agar tidak pernah terpotong di tengah kata.
     */
    protected function truncateAtWordBoundary(string $text, int $maxChars): string
    {
        if ($maxChars <= 0) {
            return '';
        }

        if (mb_strlen($text) <= $maxChars) {
            return rtrim($text, " \t\n\r\0\x0B,.;:-—");
        }

        $slice = mb_substr($text, 0, $maxChars);
        $nextChar = mb_substr($text, mb_strlen($slice), 1);

        if (! preg_match('/\s$/u', $slice) && $nextChar !== '' && ! preg_match('/^\s/u', $nextChar)) {
            $wordSafe = preg_replace('/\s+\S+$/u', '', $slice);
            if (is_string($wordSafe) && mb_strlen(trim($wordSafe)) >= 15) {
                $slice = $wordSafe;
            }
        }

        return rtrim($slice, " \t\n\r\0\x0B,.;:-—");
    }

    /**
     * Tolak tagar lokasi tunggal yang sudah diwakili tagar berprefiks (mis. #Probolinggo saat #KabupatenProbolinggo sudah ada).
     *
     * @param  array<int, string>  $existing
     */
    protected function isRedundantLocationTag(array $existing, string $candidate): bool
    {
        $candLower = strtolower(ltrim($candidate, '#'));
        if ($candLower === '') {
            return false;
        }

        foreach ($existing as $tag) {
            $existLower = strtolower(ltrim($tag, '#'));
            foreach (['kabupaten', 'kecamatan', 'kota', 'desa'] as $prefix) {
                if (str_starts_with($existLower, $prefix) && substr($existLower, strlen($prefix)) === $candLower) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function violatesEvidenceGuardrail(string $lowerTag, string $sourceText): bool
    {
        $sourceLower = mb_strtolower($sourceText);

        foreach (self::FORBIDDEN_CLAIMS_WITHOUT_EVIDENCE as $claim) {
            if (! str_contains($lowerTag, $claim)) {
                continue;
            }

            if ($claim === 'gratisongkir') {
                $hasEvidence = str_contains($sourceLower, 'gratis ongkir') || str_contains($sourceLower, 'free ongkir');
            } elseif ($claim === 'murahbanget') {
                $hasEvidence = str_contains($sourceLower, 'murah banget');
            } else {
                $hasEvidence = str_contains($sourceLower, $claim);
            }

            if (! $hasEvidence) {
                return true;
            }
        }

        return false;
    }

    protected function normalizeMention(string $raw): ?string
    {
        $val = trim($raw);
        if ($val === '') {
            return null;
        }
        if (preg_match('#https?://[^/]+/@?([a-zA-Z0-9._-]+)#i', $val, $m)) {
            $val = $m[1];
        }
        $val = ltrim($val, '@');
        $val = (string) preg_replace('/[^a-zA-Z0-9._-]/', '', $val);
        $val = trim($val, '.');

        return $val !== '' ? '@'.mb_substr($val, 0, 64) : null;
    }

    /**
     * @param  array<int, string>  $list
     */
    protected function appendUnique(array &$list, string $value): bool
    {
        $lower = strtolower($value);
        foreach ($list as $existing) {
            if (strtolower($existing) === $lower) {
                return false;
            }
        }
        $list[] = $value;

        return true;
    }
}
