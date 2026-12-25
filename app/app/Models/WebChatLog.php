<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebChatLog extends Model
{
    public const CHANNEL_WEBSITE = 'website';

    public const CHANNEL_WEB_MOBILE = 'web_mobile';

    public const CHANNEL_APP = 'app';

    protected $fillable = [
        'session_id',
        'channel',
        'ip_hash',
        'message',
        'response',
        'source_engine',
        'ai_model',
        'intent',
        'latency_ms',
        'success',
    ];

    protected $casts = [
        'success' => 'boolean',
        'latency_ms' => 'integer',
    ];

    /**
     * Statistik harian khusus interaksi Website / Aplikasi (terpisah dari whatsapp_logs).
     */
    public static function dailyStats(\DateTimeInterface $date): array
    {
        $start = $date->format('Y-m-d 00:00:00');
        $end = $date->format('Y-m-d 23:59:59');

        $query = static::whereBetween('created_at', [$start, $end]);

        return [
            'total_messages' => (clone $query)->count(),
            'unique_sessions' => (clone $query)->distinct('session_id')->count('session_id'),
            'ai_handled' => (clone $query)->whereIn('source_engine', ['ai_assistant', 'ai_sapa_besuk'])->count(),
            'faq_fallback' => (clone $query)->where('source_engine', 'faq_fallback')->count(),
            'by_channel' => (clone $query)
                ->selectRaw('channel, COUNT(*) as total')
                ->groupBy('channel')
                ->pluck('total', 'channel')
                ->toArray(),
        ];
    }
}
