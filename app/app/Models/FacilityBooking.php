<?php

namespace App\Models;

use App\Services\Agenda\AgendaScheduleService;
use App\Services\Facility\FacilityScheduleService;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FacilityBooking extends Model
{
    use Auditable;

    public const TYPE_PUBLIC = 'public_request';

    public const TYPE_INTERNAL_BLOCK = 'internal_block';

    public const SOURCE_WEB = 'web';

    public const SOURCE_WALK_IN = 'walk_in';

    public const SOURCE_WHATSAPP = 'whatsapp';

    public const SOURCE_AGENDA_SYNC = 'agenda_sync';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_NO_SHOW = 'no_show';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Menunggu Verifikasi',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_CANCELLED => 'Dibatalkan',
        self::STATUS_COMPLETED => 'Selesai',
        self::STATUS_NO_SHOW => 'Tidak Hadir',
    ];

    public const APPLICANT_TYPES = [
        'perorangan' => 'Perorangan / Warga',
        'organisasi' => 'Organisasi / Karang Taruna / PKK',
        'desa' => 'Pemerintah Desa',
        'instansi' => 'Sekolah / Instansi',
        'komunitas' => 'Komunitas / UMKM',
    ];

    protected $fillable = [
        'uuid',
        'booking_code',
        'facility_id',
        'booking_type',
        'source_channel',
        'status',
        'start_at',
        'end_at',
        'effective_end_at',
        'applicant_type',
        'applicant_name',
        'organization_name',
        'applicant_phone',
        'desa_id',
        'outside_region_label',
        'event_title',
        'event_category',
        'estimated_attendees',
        'requested_amenities',
        'event_notes',
        'letter_file_path',
        'is_public_activity',
        'agreed_rules_at',
        'decided_by',
        'decided_at',
        'decision_note',
        'post_event_note',
        'reminded_h1_at',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'effective_end_at' => 'datetime',
        'estimated_attendees' => 'integer',
        'requested_amenities' => 'array',
        'is_public_activity' => 'boolean',
        'agreed_rules_at' => 'datetime',
        'decided_at' => 'datetime',
        'reminded_h1_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            FacilityScheduleService::clearCaches();
            AgendaScheduleService::clearCaches();
        });

        static::deleted(function (): void {
            FacilityScheduleService::clearCaches();
            AgendaScheduleService::clearCaches();
        });
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'facility_id');
    }

    public function desa(): BelongsTo
    {
        return $this->belongsTo(Desa::class, 'desa_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(FacilityBookingLog::class, 'facility_booking_id')->orderByDesc('created_at');
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->booking_type === self::TYPE_INTERNAL_BLOCK && $this->status === self::STATUS_APPROVED) {
            return 'Diblokir Dinas';
        }

        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Strict Zero-PII public label (never leaks personal applicant_name or phone).
     */
    public function publicOrganizationLabel(): string
    {
        if ($this->booking_type === self::TYPE_INTERNAL_BLOCK) {
            return trim((string) $this->organization_name) !== ''
                ? (string) $this->organization_name
                : (string) (appProfile()?->full_region_name ?: 'Agenda Dinas Kecamatan');
        }

        if ($this->applicant_type !== 'perorangan' && trim((string) $this->organization_name) !== '') {
            return (string) $this->organization_name;
        }

        return 'Kegiatan Masyarakat';
    }

    /**
     * Strict Zero-PII event title for public calendar & bots.
     */
    public function publicEventTitle(): string
    {
        if ($this->booking_type === self::TYPE_INTERNAL_BLOCK || $this->is_public_activity) {
            return (string) $this->event_title;
        }

        return 'Kegiatan Masyarakat (Terjadwal)';
    }

    public function lastFourPhoneDigits(): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $this->applicant_phone) ?? '';

        return strlen($digits) >= 4 ? substr($digits, -4) : $digits;
    }

    public function matchesLastFourPhone(string $inputLastFour): bool
    {
        $clean = preg_replace('/[^0-9]/', '', $inputLastFour) ?? '';
        $expected = $this->lastFourPhoneDigits();

        return strlen($clean) === 4 && strlen($expected) === 4 && hash_equals($expected, $clean);
    }

    /**
     * Export strict Zero-PII array for public calendar, bot, QR verify, and SPBE Open Data.
     *
     * @return array<string, mixed>
     */
    public function toZeroPiiArray(): array
    {
        return [
            'date' => $this->start_at?->timezone('Asia/Jakarta')->toDateString(),
            'end_date' => $this->end_at?->timezone('Asia/Jakarta')->toDateString(),
            'start_time' => $this->start_at?->timezone('Asia/Jakarta')->format('H:i'),
            'end_time' => $this->end_at?->timezone('Asia/Jakarta')->format('H:i'),
            'event_title' => $this->publicEventTitle(),
            'organization_label' => $this->publicOrganizationLabel(),
            'status' => $this->booking_type === self::TYPE_INTERNAL_BLOCK ? 'internal_block' : $this->status,
            'status_label' => $this->status_label,
        ];
    }
}
