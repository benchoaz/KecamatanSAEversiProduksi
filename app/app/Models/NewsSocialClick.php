<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Agregasi klik berita harian per kanal sumber (Zero-PII: tanpa IP, UA, atau identitas pengunjung).
 */
class NewsSocialClick extends Model
{
    use HasFactory;

    protected $fillable = [
        'berita_id',
        'click_date',
        'source_channel',
        'clicks_count',
    ];

    protected $casts = [
        'click_date' => 'date',
        'clicks_count' => 'integer',
    ];

    public function berita(): BelongsTo
    {
        return $this->belongsTo(Berita::class, 'berita_id');
    }

    public static function normalizeChannel(?string $raw): string
    {
        $key = strtolower(trim((string) $raw));

        return match ($key) {
            'fb', 'facebook' => 'fb',
            'ig', 'instagram' => 'ig',
            'tt', 'tiktok' => 'tiktok',
            'wa', 'whatsapp', 'whatsapp_group' => 'wa',
            default => 'other',
        };
    }

    public static function record(int $beritaId, string $rawSource): void
    {
        $channel = static::normalizeChannel($rawSource);
        $today = now()->toDateString();

        $affected = DB::table('news_social_clicks')
            ->where('berita_id', $beritaId)
            ->where('click_date', $today)
            ->where('source_channel', $channel)
            ->increment('clicks_count', 1, ['updated_at' => now()]);

        if ($affected === 0) {
            DB::table('news_social_clicks')->insertOrIgnore([
                'berita_id' => $beritaId,
                'click_date' => $today,
                'source_channel' => $channel,
                'clicks_count' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
