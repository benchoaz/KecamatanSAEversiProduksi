<?php

namespace App\Models;

use App\Services\Agenda\AgendaScheduleService;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class Announcement extends Model
{
    use Auditable;

    public const SPEED_SLOW = 'slow';

    public const SPEED_NORMAL = 'normal';

    public const SPEED_FAST = 'fast';

    public const TICKER_SPEEDS = [
        self::SPEED_SLOW => 'Lambat (Nyaman Dibaca)',
        self::SPEED_NORMAL => 'Normal',
        self::SPEED_FAST => 'Cepat',
    ];

    public const TICKER_SPEED_SHORT_LABELS = [
        self::SPEED_SLOW => 'Lambat',
        self::SPEED_NORMAL => 'Normal',
        self::SPEED_FAST => 'Cepat',
    ];

    public const TICKER_SPEED_PX_PER_SEC = [
        self::SPEED_SLOW => 35,
        self::SPEED_NORMAL => 65,
        self::SPEED_FAST => 105,
    ];

    protected $fillable = [
        'title',
        'content',
        'target_type',
        'target_desa_ids',
        'display_mode',
        'ticker_speed',
        'start_date',
        'end_date',
        'priority',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'target_desa_ids' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(function () {
            static::clearCaches();
        });

        static::deleted(function () {
            static::clearCaches();
        });
    }

    public static function tickerSpeedOptions(): array
    {
        return self::TICKER_SPEEDS;
    }

    public static function normalizeTickerSpeed(?string $speed): string
    {
        if ($speed !== null && array_key_exists($speed, self::TICKER_SPEEDS)) {
            return $speed;
        }

        return self::SPEED_SLOW;
    }

    public static function speedPixelsPerSecond(?string $speed): int
    {
        return self::TICKER_SPEED_PX_PER_SEC[self::normalizeTickerSpeed($speed)];
    }

    public function getTickerSpeedLabelAttribute(): string
    {
        return self::TICKER_SPEEDS[self::normalizeTickerSpeed($this->ticker_speed)];
    }

    public function getTickerSpeedShortLabelAttribute(): string
    {
        return self::TICKER_SPEED_SHORT_LABELS[self::normalizeTickerSpeed($this->ticker_speed)];
    }

    public static function resolveCollectionTickerSpeed($announcements): string
    {
        $collection = $announcements instanceof Collection
            ? $announcements
            : collect($announcements);

        if ($collection->isEmpty()) {
            return self::SPEED_SLOW;
        }

        $latest = $collection
            ->sortByDesc(fn ($a) => $a->updated_at ?? $a->created_at)
            ->first();

        return self::normalizeTickerSpeed($latest->ticker_speed ?? null);
    }

    public static function estimateTickerDurationSeconds(string $combinedText, ?string $speed = null, int $itemCount = 1): int
    {
        $pxPerSec = self::speedPixelsPerSecond($speed);
        $estimatedPx = max(960, (mb_strlen($combinedText) * 8) + (max(1, $itemCount) * 160));

        return max(8, (int) round($estimatedPx / $pxPerSec));
    }

    public static function clearCaches(): void
    {
        Cache::forget('public_announcements');
        Cache::forget('public_ticker_announcements');
        Cache::forget('active_announcements_public');
        Cache::forget('active_announcements_public_all');
        Cache::forget('landing_stat_announcements');
        Cache::forget('kecamatan_announcements');
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');

        if (class_exists(AgendaScheduleService::class)) {
            AgendaScheduleService::clearCaches();
        }

        try {
            foreach (Desa::pluck('id') as $desaId) {
                Cache::forget('desa_announcements_'.$desaId);
            }
        } catch (\Throwable $e) {
            // Abaikan jika tabel desa belum tersedia (mis. saat migrasi awal / unit test)
        }
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->where('start_date', '<=', now()->toDateString())
            ->where('end_date', '>=', now()->toDateString());
    }

    public function scopeOrderedByPriority($query)
    {
        return $query
            ->orderByRaw("CASE LOWER(COALESCE(priority, 'normal')) WHEN 'urgent' THEN 3 WHEN 'important' THEN 2 WHEN 'high' THEN 2 ELSE 1 END DESC")
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at');
    }

    public function getComputedStatusAttribute(): string
    {
        if (! $this->is_active) {
            return 'NONAKTIF';
        }

        $today = now()->timezone('Asia/Jakarta')->toDateString();
        $start = $this->start_date?->toDateString();
        $end = $this->end_date?->toDateString();

        if ($start && $start > $today) {
            return 'TERJADWAL';
        }

        if ($end && $end < $today) {
            return 'KEDALUWARSA';
        }

        return 'AKTIF';
    }

    public function getTargetLabelAttribute(): string
    {
        return match ($this->target_type) {
            'service' => 'PELAYANAN',
            'public' => 'LANDING PAGE',
            'all_desa' => 'SEMUA DESA',
            'specific_desa' => 'DESA TERPILIH',
            'internal' => 'INTERNAL',
            'trantibum' => 'TRANTIBUM',
            'umkm' => 'UMKM',
            'loker' => 'LOKER',
            'pelayanan' => 'SEKSI PELAYANAN',
            default => strtoupper((string) $this->target_type),
        };
    }
}
