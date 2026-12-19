<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DesaServiceOperator extends Model
{
    use HasFactory;

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_NONAKTIF = 'nonaktif';

    public const STATUS_MENUNGGU_VERIFIKASI = 'menunggu_verifikasi';

    protected $fillable = [
        'desa_id',
        'user_id',
        'nama',
        'jabatan',
        'whatsapp',
        'is_primary',
        'status',
        'otp_code',
        'otp_expires_at',
        'verified_at',
        'created_by',
    ];

    protected $hidden = ['otp_code'];

    protected $casts = [
        'is_primary' => 'boolean',
        'otp_expires_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function desa(): BelongsTo
    {
        return $this->belongsTo(Desa::class, 'desa_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(DesaConfirmation::class, 'operator_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_AKTIF)->whereNotNull('verified_at');
    }

    public static function normalizeWhatsapp(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($clean, '0')) {
            return '62'.substr($clean, 1);
        }
        if ($clean !== '' && ! str_starts_with($clean, '62')) {
            return '62'.$clean;
        }

        return $clean;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_AKTIF => 'Aktif & Terverifikasi',
            self::STATUS_NONAKTIF => 'Nonaktif',
            self::STATUS_MENUNGGU_VERIFIKASI => 'Menunggu OTP',
            default => ucfirst((string) $this->status),
        };
    }
}
