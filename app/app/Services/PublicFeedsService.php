<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Feed resmi eksternal ringan (di-cache Redis agar cepat & hemat bandwidth):
 * 1. Berita Resmi Pemkab Probolinggo (probolinggokab.go.id WP REST API)
 * 2. Referensi resmi Harga Pangan/Sembako Jatim (Siskaperbapo Jatim & Bapanas)
 */
class PublicFeedsService
{
    public const PEMKAB_POSTS_API = 'https://probolinggokab.go.id/wp-json/wp/v2/posts?per_page=5&_fields=date,title,excerpt,link';

    /**
     * Ambil 5 berita resmi terbaru dari portal Pemerintah Kabupaten Probolinggo (cache 2 jam).
     */
    public function getPemkabNewsBlock(): string
    {
        $items = Cache::remember('public_feed_pemkab_news_v1', 7200, function () {
            try {
                $resp = Http::timeout(6)
                    ->connectTimeout(3)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withUserAgent('Mozilla/5.0 (compatible; KecamatanSAE-NewsSync/1.0)')
                    ->get(self::PEMKAB_POSTS_API);

                if (! $resp->successful()) {
                    return [];
                }

                $out = [];
                foreach (($resp->json() ?? []) as $post) {
                    if (! is_array($post)) {
                        continue;
                    }
                    $title = trim(html_entity_decode(strip_tags((string) ($post['title']['rendered'] ?? ''))));
                    $excerpt = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) ($post['excerpt']['rendered'] ?? '')))));
                    $date = substr((string) ($post['date'] ?? ''), 0, 10);
                    $link = trim((string) ($post['link'] ?? ''));

                    if ($title !== '') {
                        $out[] = [
                            'date' => $date,
                            'title' => $title,
                            'excerpt' => mb_substr($excerpt, 0, 160),
                            'link' => $link,
                        ];
                    }
                }

                return $out;
            } catch (\Throwable) {
                return [];
            }
        });

        if (empty($items)) {
            return '';
        }

        $text = "\n📰 BERITA RESMI TERBARU PEMKAB PROBOLINGGO (Sumber: https://probolinggokab.go.id):\n";
        foreach ($items as $it) {
            $text .= "- [{$it['date']}] {$it['title']}: {$it['excerpt']} | Sumber: {$it['link']}\n";
        }

        return $text;
    }

    /**
     * Blok referensi resmi harga pangan/sembako Jatim (Siskaperbapo & Bapanas) untuk melengkapi grounding AI.
     */
    public function getFoodPriceReferenceBlock(): string
    {
        return "\n🛒 REFERENSI RESMI HARGA PANGAN / SEMBAKO KAB. PROBOLINGGO & JAWA TIMUR:\n"
            ."- Siskaperbapo Pemprov Jatim (update harian per pasar kabupaten): https://siskaperbapo.jatimprov.go.id\n"
            ."- Panel Harga Pangan Nasional (Bapanas): https://panelharga.badanpangan.go.id\n"
            ."- Catatan: Gunakan hasil Google Search dari Siskaperbapo Jatim / Bapanas untuk kisaran harga terkini di Kab. Probolinggo, dan selalu sertakan link resmi di atas agar warga bisa mengecek harga harian per pasar.\n";
    }
}
