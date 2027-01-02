<?php

namespace App\Services\SocialMedia;

use App\Models\NewsSocialClick;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menggabungkan agregasi klik kanal (FB, IG, TikTok, WA) dari Berita dan UMKM
 * secara Zero-PII (hanya angka agregat).
 */
class CombinedChannelAnalyticsService
{
    /**
     * @return array<string, array{label: string, icon: string, color: string, berita_clicks: int, umkm_clicks: int, total_clicks: int}>
     */
    public function summary(int $days = 30): array
    {
        $sinceDate = now()->subDays(max(1, $days))->toDateString();
        $sinceTs = now()->subDays(max(1, $days))->startOfDay();

        $channels = [
            'fb' => ['label' => 'Facebook', 'icon' => 'fab fa-facebook', 'color' => '#1877f2', 'berita_clicks' => 0, 'umkm_clicks' => 0, 'total_clicks' => 0],
            'ig' => ['label' => 'Instagram', 'icon' => 'fab fa-instagram', 'color' => '#c13584', 'berita_clicks' => 0, 'umkm_clicks' => 0, 'total_clicks' => 0],
            'tiktok' => ['label' => 'TikTok', 'icon' => 'fab fa-tiktok', 'color' => '#0f172a', 'berita_clicks' => 0, 'umkm_clicks' => 0, 'total_clicks' => 0],
            'wa' => ['label' => 'WhatsApp', 'icon' => 'fab fa-whatsapp', 'color' => '#15803d', 'berita_clicks' => 0, 'umkm_clicks' => 0, 'total_clicks' => 0],
        ];

        try {
            if (Schema::hasTable('news_social_clicks')) {
                $newsRows = DB::table('news_social_clicks')
                    ->where('click_date', '>=', $sinceDate)
                    ->selectRaw('source_channel, SUM(clicks_count) as total')
                    ->groupBy('source_channel')
                    ->get();

                foreach ($newsRows as $row) {
                    $key = NewsSocialClick::normalizeChannel((string) ($row->source_channel ?? ''));
                    if (isset($channels[$key])) {
                        $channels[$key]['berita_clicks'] += (int) $row->total;
                    }
                }
            }
        } catch (\Throwable) {
            // Non-blocking bila tabel belum termigrasi
        }

        try {
            if (Schema::hasTable('umkm_blast_clicks')) {
                $umkmRows = DB::table('umkm_blast_clicks')
                    ->where('created_at', '>=', $sinceTs)
                    ->selectRaw('source_platform, COUNT(*) as total')
                    ->groupBy('source_platform')
                    ->get();

                foreach ($umkmRows as $row) {
                    $key = NewsSocialClick::normalizeChannel((string) ($row->source_platform ?? ''));
                    if (isset($channels[$key])) {
                        $channels[$key]['umkm_clicks'] += (int) $row->total;
                    }
                }
            }
        } catch (\Throwable) {
            // Non-blocking
        }

        foreach ($channels as &$ch) {
            $ch['total_clicks'] = $ch['berita_clicks'] + $ch['umkm_clicks'];
        }
        unset($ch);

        return $channels;
    }
}
