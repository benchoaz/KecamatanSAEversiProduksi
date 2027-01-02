<?php

namespace App\Services;

use App\Models\AppProfile;
use App\Models\Umkm;
use App\Models\UmkmProduct;
use App\Services\SocialMedia\SocialHashtagEngine;

/**
 * Smart Hashtag Engine 4-Lapis + Local SEO + Facebook First-Comment Builder.
 *
 * Lapis 1: Identitas resmi / branded (#UMKMBesuk, #ProbolinggoSAE)
 * Lapis 2: Geo-lokal (#DesaAlasKandang, #KecamatanBesuk, #KabupatenProbolinggo)
 * Lapis 3: Niche kategori UMKM (7 kategori)
 * Lapis 4: Niat beli / musiman (#OlehOlehProbolinggo, #BeliProdukLokal, atau event musiman)
 */
class UmkmHashtagService
{
    /**
     * Kuota tagar maksimal per platform (standar algoritma 2026).
     */
    public const PLATFORM_LIMITS = [
        'facebook' => 4,
        'instagram' => 7,
        'tiktok' => 5,
        'whatsapp' => 0,
    ];

    /**
     * Tagar sampah / klise yang merusak sinyal relevansi lokal (anti-slop).
     */
    public const BLACKLIST = [
        'fyp',
        'foryou',
        'foryoupage',
        'viral',
        'trending',
        'like4like',
        'follow4follow',
        'l4l',
        'f4f',
        'instagood',
        'explorepage',
        'reelsinstagram',
        'tiktokviral',
        'fyppppppppppppppppppppppp',
    ];

    /**
     * Tagar niche per kategori UMKM (selaras dengan UmkmPromptGeneratorService::detectCategory).
     *
     * @var array<string, array<int, string>>
     */
    protected const CATEGORY_TAGS = [
        'kuliner' => ['#KulinerProbolinggo', '#JajananLokal', '#OlehOlehProbolinggo'],
        'minuman' => ['#MinumanLokal', '#KopiProbolinggo', '#JamuTradisional'],
        'kerajinan' => ['#KerajinanLokal', '#KriyaProbolinggo', '#ProdukHandmade'],
        'fashion_beauty' => ['#FashionLokal', '#UMKMFashion', '#ProdukRumahan'],
        'hasil_bumi' => ['#HasilBumiProbolinggo', '#ProdukTaniLokal', '#PanenDesa'],
        'jasa' => ['#JasaLokalBesuk', '#LayananWarga', '#InfoBesuk'],
        'lainnya' => ['#ProdukLokal', '#EkonomiWarga'],
    ];

    /**
     * Bangun paket tagar 4-lapis (hybrid dengan AI kontekstual & tagar user opsional),
     * mention, frasa SEO lokal, dan CTA organik untuk satu platform.
     *
     * @param  array<int, string>  $aiContextualTags
     * @param  array<int, string>  $userTags
     * @return array{
     *   category: string,
     *   hashtags: array<int, string>,
     *   hashtag_string: string,
     *   mentions: array<int, string>,
     *   mention_string: string,
     *   seo_phrase: string,
     *   cta_save_share: string
     * }
     */
    public function build(
        Umkm $umkm,
        ?UmkmProduct $product = null,
        ?AppProfile $profile = null,
        string $platform = 'instagram',
        ?string $seasonalHashtags = null,
        array $aiContextualTags = [],
        array $userTags = []
    ): array {
        $platform = strtolower(trim($platform));
        $limit = self::PLATFORM_LIMITS[$platform] ?? 5;

        $profile = $profile ?? appProfile();
        $rawRegion = trim((string) ($profile?->region_name ?: ''));
        $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion)) ?: 'Kecamatan';
        $regionTag = $this->toPascalToken($region) ?: 'Kecamatan';
        $desaName = trim((string) ($umkm->desa ?: $region));
        $desaTag = $this->toPascalToken($desaName);

        $category = app(UmkmPromptGeneratorService::class)->detectCategory($umkm, $product);
        $productLabel = trim((string) ($product?->nama_produk ?: $umkm->nama_usaha ?: 'produk lokal'));

        $parentRegion = appProfile()->parent_region_name;
        $seoPhrase = "{$productLabel} asli Desa {$desaName}, Kecamatan {$region}, {$parentRegion}";
        $ctaSaveShare = "Simpan postingan ini untuk referensi belanja, atau bagikan ke keluarga dan tetangga yang sedang mencari {$productLabel}.";

        if ($limit === 0) {
            return [
                'category' => $category,
                'hashtags' => [],
                'hashtag_string' => '',
                'mentions' => [],
                'mention_string' => '',
                'seo_phrase' => $seoPhrase,
                'cta_save_share' => $ctaSaveShare,
            ];
        }

        // Lapis 1: Branded / Resmi (dari AppProfile atau fallback)
        $layer1 = $this->parseHashtags((string) ($profile?->social_default_hashtags ?? ''));
        if (empty($layer1)) {
            $layer1 = ["#UMKM{$regionTag}", '#ProbolinggoSAE'];
        }

        // Lapis 2: Geo-Lokal
        $layer2 = [];
        if ($desaTag !== '') {
            $layer2[] = "#Desa{$desaTag}";
        }
        $layer2[] = "#Kecamatan{$regionTag}";
        $layer2[] = '#KabupatenProbolinggo';

        // Lapis 3: Niche Kategori
        $layer3 = self::CATEGORY_TAGS[$category] ?? self::CATEGORY_TAGS['lainnya'];

        // Lapis 4: Musiman / Event + Niat Beli
        $seasonalRaw = $seasonalHashtags;
        if ($seasonalRaw === null) {
            try {
                $seasonalRaw = (string) app(ModuleSettingsService::class)->get('umkm', 'seasonal_hashtags', '');
            } catch (\Throwable) {
                $seasonalRaw = '';
            }
        }
        $layer4 = array_merge(
            $this->parseHashtags((string) $seasonalRaw),
            ['#BeliProdukLokal']
        );

        // Bila ada tagar user atau tagar kontekstual AI, gunakan SocialHashtagEngine (prioritas + evidence guardrail)
        if (! empty($userTags) || ! empty($aiContextualTags)) {
            $sourceText = implode(' ', array_filter([
                (string) ($umkm->nama_usaha ?? ''),
                (string) ($umkm->jenis_usaha ?? ''),
                (string) ($umkm->deskripsi ?? ''),
                (string) ($umkm->desa ?? ''),
                (string) ($product?->nama_produk ?? ''),
                (string) ($product?->deskripsi ?? ''),
                (string) ($product?->harga ?? ''),
            ]));

            $anchors = array_slice($layer1, 0, $platform === 'instagram' ? 2 : 1);
            foreach (array_slice($layer2, 0, $platform === 'instagram' ? 2 : 1) as $geoTag) {
                $this->appendUniqueTag($anchors, $geoTag);
            }
            $fallbackPool = array_merge($layer3, $layer4, $layer2, $layer1);

            $selected = app(SocialHashtagEngine::class)->mergeWithAiTags(
                $platform,
                $userTags,
                $anchors,
                $aiContextualTags,
                $fallbackPool,
                $sourceText
            );
        } else {
            // Ambil seimbang dari tiap lapis agar tidak didominasi 1 lapis saja
            $selected = [];
            $take = function (array $pool, int $maxCount) use (&$selected, $limit): void {
                $added = 0;
                foreach ($pool as $tag) {
                    if (count($selected) >= $limit || $added >= $maxCount) {
                        break;
                    }
                    if ($this->appendUniqueTag($selected, $tag)) {
                        $added++;
                    }
                }
            };

            if ($platform === 'facebook') {
                $take($layer1, 1);
                $take($layer2, 1);
                $take($layer3, 1);
                $take($layer4, 1);
            } elseif ($platform === 'tiktok') {
                $take($layer1, 1);
                $take($layer2, 1);
                $take($layer3, 2);
                $take($layer4, 1);
            } else {
                // Instagram (5–7 tagar)
                $take($layer1, 2);
                $take($layer2, 2);
                $take($layer3, 2);
                $take($layer4, 1);
            }

            // Isi sisa kuota bila ada slot kosong
            foreach ([$layer3, $layer2, $layer1, $layer4] as $pool) {
                $take($pool, $limit);
            }
        }

        // Mentions (hanya IG & TikTok — bukan Facebook agar tidak spam)
        $mentions = [];
        if (in_array($platform, ['instagram', 'tiktok'], true)) {
            foreach ($this->parseMentions((string) ($profile?->social_default_mentions ?? '')) as $m) {
                $this->appendUniqueMention($mentions, $m);
            }
            $sellerHandle = $platform === 'instagram'
                ? self::normalizeHandle($umkm->instagram_handle ?? null)
                : self::normalizeHandle($umkm->tiktok_handle ?? null);
            if ($sellerHandle !== null) {
                $this->appendUniqueMention($mentions, '@'.$sellerHandle);
            }
        }

        return [
            'category' => $category,
            'hashtags' => $selected,
            'hashtag_string' => implode(' ', $selected),
            'mentions' => $mentions,
            'mention_string' => implode(' ', $mentions),
            'seo_phrase' => $seoPhrase,
            'cta_save_share' => $ctaSaveShare,
        ];
    }

    /**
     * Pisahkan URL keluar dari badan caption Facebook dan siapkan teks Komentar Pertama (Anti Link-Penalty).
     *
     * @return array{caption: string, first_comment: string}
     */
    public function prepareFacebookFirstComment(string $rawCaption, string $smartUrl, ?Umkm $umkm = null): array
    {
        $lines = preg_split('/\R/', $rawCaption) ?: [];
        $cleanLines = [];

        foreach ($lines as $line) {
            if (preg_match('#https?://\S+#i', $line)) {
                $stripped = trim((string) preg_replace('#https?://\S+#i', '', $line));
                // Buang baris yang hanya berisi label link tanpa konten lain
                if ($stripped === '' || preg_match('/^(info lengkap|link|tautan|pesan|order|klik)[^a-z0-9]*$/iu', rtrim($stripped, ': '))) {
                    continue;
                }
                $cleanLines[] = rtrim($stripped, ': ');

                continue;
            }
            $cleanLines[] = $line;
        }

        $cleanCaption = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $cleanLines)));
        $pointer = 'Link etalase lengkap & pesan langsung WA penjual ada di kolom komentar pertama.';
        if (! str_contains(mb_strtolower($cleanCaption), 'komentar pertama')) {
            // Sisipkan sebelum blok tagar terakhir bila ada
            if (preg_match('/(\n\n#[^\n]+)$/u', $cleanCaption, $m)) {
                $before = substr($cleanCaption, 0, -strlen($m[1]));
                $cleanCaption = rtrim($before)."\n\n{$pointer}{$m[1]}";
            } else {
                $cleanCaption = rtrim($cleanCaption)."\n\n{$pointer}";
            }
        }

        $commentParts = ["🛒 Info lengkap, foto & pesan langsung via WA penjual:\n{$smartUrl}"];
        $wa = trim((string) ($umkm?->no_wa ?? ''));
        if ($wa !== '' && $wa !== '-') {
            $commentParts[] = "📱 WhatsApp Penjual: {$wa}";
        }
        $markets = [];
        if (! empty($umkm?->shopee_url)) {
            $markets[] = 'Shopee: '.$umkm->shopee_url;
        }
        if (! empty($umkm?->tokopedia_url)) {
            $markets[] = 'Tokopedia: '.$umkm->tokopedia_url;
        }
        if (! empty($umkm?->tiktok_url)) {
            $markets[] = 'TikTok Shop: '.$umkm->tiktok_url;
        }
        if (! empty($markets)) {
            $commentParts[] = "🛍️ Tersedia juga di Marketplace:\n".implode("\n", $markets);
        }

        return [
            'caption' => $cleanCaption,
            'first_comment' => implode("\n\n", $commentParts),
        ];
    }

    /**
     * Normalisasi username Instagram/TikTok (hapus @, spasi, atau URL penuh).
     */
    public static function normalizeHandle(?string $raw): ?string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return null;
        }

        // Jika pengguna menempel URL profil penuh (mis. https://instagram.com/toko_besuk/)
        if (preg_match('#https?://[^/]+/@?([a-zA-Z0-9._-]+)#i', $val, $m)) {
            $val = $m[1];
        }

        $val = ltrim($val, '@');
        $val = (string) preg_replace('/[^a-zA-Z0-9._-]/', '', $val);
        $val = trim($val, '.');

        return $val !== '' ? mb_substr($val, 0, 64) : null;
    }

    /**
     * Parse string tagar, bersihkan format, dan buang tagar blacklist.
     *
     * @return array<int, string>
     */
    public function parseHashtags(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        $tokens = preg_split('/[\s,]+/u', $raw) ?: [];
        $out = [];
        foreach ($tokens as $tok) {
            $clean = ltrim(trim($tok), '#');
            $clean = (string) preg_replace('/[^a-zA-Z0-9_]/u', '', $clean);
            if ($clean === '' || mb_strlen($clean) < 2) {
                continue;
            }
            if (in_array(strtolower($clean), self::BLACKLIST, true)) {
                continue;
            }
            $this->appendUniqueTag($out, '#'.$clean);
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    protected function parseMentions(string $raw): array
    {
        $tokens = preg_split('/[\s,]+/u', trim($raw)) ?: [];
        $out = [];
        foreach ($tokens as $tok) {
            $h = self::normalizeHandle($tok);
            if ($h !== null) {
                $this->appendUniqueMention($out, '@'.$h);
            }
        }

        return $out;
    }

    protected function toPascalToken(string $text): string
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
     * @param  array<int, string>  $list
     */
    protected function appendUniqueTag(array &$list, string $tag): bool
    {
        $clean = ltrim(trim($tag), '#');
        $clean = (string) preg_replace('/[^a-zA-Z0-9_]/u', '', $clean);
        if ($clean === '' || in_array(strtolower($clean), self::BLACKLIST, true)) {
            return false;
        }
        $lower = strtolower($clean);
        foreach ($list as $existing) {
            if (strtolower(ltrim($existing, '#')) === $lower) {
                return false;
            }
        }
        $list[] = '#'.$clean;

        return true;
    }

    /**
     * @param  array<int, string>  $list
     */
    protected function appendUniqueMention(array &$list, string $mention): bool
    {
        $lower = strtolower($mention);
        foreach ($list as $existing) {
            if (strtolower($existing) === $lower) {
                return false;
            }
        }
        $list[] = $mention;

        return true;
    }
}
