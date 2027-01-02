<?php

namespace App\Models;

use App\Services\Agenda\AgendaScheduleService;
use App\Services\Facility\FacilityScheduleService;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Facility extends Model
{
    use Auditable;

    public const CATEGORY_RUANG_PERTEMUAN = 'ruang_pertemuan';

    public const CATEGORY_LAPANGAN_OLAHRAGA = 'lapangan_olahraga';

    public const CATEGORY_RUANG_RAPAT = 'ruang_rapat';

    public const CATEGORY_LAINNYA = 'lainnya';

    public const CATEGORIES = [
        self::CATEGORY_RUANG_PERTEMUAN => 'Aula / Ruang Pertemuan',
        self::CATEGORY_LAPANGAN_OLAHRAGA => 'Lapangan / Area Terbuka',
        self::CATEGORY_RUANG_RAPAT => 'Ruang Rapat',
        self::CATEGORY_LAINNYA => 'Fasilitas Lainnya',
    ];

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_MAINTENANCE = 'maintenance';

    public const STATUS_NONAKTIF = 'nonaktif';

    public const STATUSES = [
        self::STATUS_AKTIF => 'Aktif (Bisa Dipinjam)',
        self::STATUS_MAINTENANCE => 'Perawatan / Renovasi',
        self::STATUS_NONAKTIF => 'Nonaktif (Disembunyikan)',
    ];

    protected $fillable = [
        'name',
        'slug',
        'category',
        'description',
        'location_detail',
        'capacity',
        'cover_image_path',
        'gallery_images',
        'open_time',
        'close_time',
        'allow_night_slot',
        'buffer_minutes',
        'min_lead_days',
        'max_advance_days',
        'max_duration_days',
        'require_letter',
        'amenities',
        'rules_text',
        'status',
        'sort_order',
    ];

    protected $casts = [
        'capacity' => 'integer',
        'gallery_images' => 'array',
        'allow_night_slot' => 'boolean',
        'buffer_minutes' => 'integer',
        'min_lead_days' => 'integer',
        'max_advance_days' => 'integer',
        'max_duration_days' => 'integer',
        'require_letter' => 'boolean',
        'amenities' => 'array',
        'sort_order' => 'integer',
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

    public function bookings(): HasMany
    {
        return $this->hasMany(FacilityBooking::class, 'facility_id');
    }

    public function scopeVisiblePublic(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_AKTIF, self::STATUS_MAINTENANCE])
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AKTIF)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function getOperatingHoursLabelAttribute(): string
    {
        return substr((string) $this->open_time, 0, 5).'–'.substr((string) $this->close_time, 0, 5).' WIB';
    }

    /**
     * Cek apakah desa_id berasal dari daftar desa resmi wilayah kecamatan.
     */
    public function isLocalVillageApplicant(?int $desaId): bool
    {
        if ($desaId === null || $desaId <= 0) {
            return false;
        }

        return Desa::whereKey($desaId)->exists();
    }

    /**
     * Tentukan apakah pemohon wajib melampirkan surat izin pinjam / surat permohonan.
     * Pemohon dari desa resmi wilayah kecamatan dibebaskan dari kewajiban surat.
     */
    public function requiresLetterFor(?int $desaId): bool
    {
        if (! $this->require_letter) {
            return false;
        }

        return ! $this->isLocalVillageApplicant($desaId);
    }
}
