<?php

namespace App\Models;

use App\Services\Agenda\AgendaScheduleService;
use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Agenda extends Model
{
    use Auditable;

    public const CATEGORY_RAPAT = 'rapat';

    public const CATEGORY_PELAYANAN = 'pelayanan';

    public const CATEGORY_KEGIATAN = 'kegiatan';

    public const CATEGORY_APEL_UPACARA = 'apel_upacara';

    public const CATEGORY_KUNJUNGAN = 'kunjungan';

    public const CATEGORY_LAINNYA = 'lainnya';

    public const CATEGORIES = [
        self::CATEGORY_RAPAT => 'Rapat / Koordinasi',
        self::CATEGORY_PELAYANAN => 'Pelayanan / Sosialisasi',
        self::CATEGORY_KEGIATAN => 'Kegiatan Masyarakat',
        self::CATEGORY_APEL_UPACARA => 'Apel / Upacara',
        self::CATEGORY_KUNJUNGAN => 'Kunjungan / Monev Desa',
        self::CATEGORY_LAINNYA => 'Lainnya',
    ];

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_ONGOING = 'ongoing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_SCHEDULED => 'Terjadwal',
        self::STATUS_ONGOING => 'Berlangsung',
        self::STATUS_COMPLETED => 'Selesai',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    public const SOURCE_WEB = 'web';

    public const SOURCE_WHATSAPP = 'whatsapp';

    public const SOURCE_WEBCHAT = 'webchat';

    protected $fillable = [
        'title',
        'slug',
        'category',
        'description',
        'agenda_date',
        'start_time',
        'end_time',
        'location',
        'organizer',
        'is_public',
        'status',
        'source_channel',
        'facility_slug',
        'facility_id',
        'blocks_facility_slot',
        'facility_booking_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'agenda_date' => 'date',
        'is_public' => 'boolean',
        'blocks_facility_slot' => 'boolean',
        'facility_id' => 'integer',
        'facility_booking_id' => 'integer',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            AgendaScheduleService::clearCaches();
        });

        static::deleted(function (): void {
            AgendaScheduleService::clearCaches();
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'facility_id');
    }

    public function facilityBooking(): BelongsTo
    {
        return $this->belongsTo(FacilityBooking::class, 'facility_booking_id');
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function scopeActiveSchedule(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_SCHEDULED, self::STATUS_ONGOING]);
    }

    public function scopeForDate(Builder $query, Carbon|string $date): Builder
    {
        $dateStr = $date instanceof Carbon ? $date->toDateString() : $date;

        return $query->whereDate('agenda_date', $dateStr);
    }

    public function scopeUpcoming(Builder $query, int $days = 7): Builder
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $until = Carbon::now('Asia/Jakarta')->addDays(max(0, $days))->toDateString();

        return $query->whereDate('agenda_date', '>=', $today)
            ->whereDate('agenda_date', '<=', $until);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('agenda_date')->orderBy('start_time');
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function getTimeRangeLabelAttribute(): string
    {
        $start = substr((string) $this->start_time, 0, 5);
        $end = $this->end_time ? substr((string) $this->end_time, 0, 5) : null;

        return $end ? "{$start}–{$end} WIB" : "{$start} WIB–Selesai";
    }

    public function getRelativeDayLabelAttribute(): string
    {
        if (! $this->agenda_date) {
            return '-';
        }

        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $date = $this->agenda_date->copy()->timezone('Asia/Jakarta')->startOfDay();

        if ($date->equalTo($today)) {
            return 'Hari Ini';
        }
        if ($date->equalTo($today->copy()->addDay())) {
            return 'Besok';
        }

        return $date->translatedFormat('D, d M Y');
    }

    public function getIsCurrentlyOngoingAttribute(): bool
    {
        if ($this->status === self::STATUS_ONGOING) {
            return true;
        }
        if ($this->status !== self::STATUS_SCHEDULED || ! $this->agenda_date) {
            return false;
        }

        $now = Carbon::now('Asia/Jakarta');
        if ($this->agenda_date->toDateString() !== $now->toDateString()) {
            return false;
        }

        $start = Carbon::parse($this->agenda_date->toDateString().' '.$this->start_time, 'Asia/Jakarta');
        $end = $this->end_time
            ? Carbon::parse($this->agenda_date->toDateString().' '.$this->end_time, 'Asia/Jakarta')
            : $start->copy()->addHours(2);

        return $now->betweenIncluded($start, $end);
    }

    public function getFacilityBadgeLabelAttribute(): ?string
    {
        return match ($this->facility_slug) {
            'aula-pendopo-kantor' => 'Aula / Pendopo Kantor',
            'lapangan-kecamatan' => 'Lapangan Kecamatan',
            default => null,
        };
    }
}
