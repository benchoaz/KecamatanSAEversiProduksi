<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PublicService extends Model
{
    use HasFactory;

    // Categories
    public const CATEGORY_PELAYANAN = 'pelayanan';

    public const CATEGORY_PENGADUAN = 'pengaduan';

    public const CATEGORY_UMKM = 'umkm';

    public const CATEGORY_LOKER = 'loker';

    public const CATEGORY_PEKERJAAN = 'pekerjaan';

    // Statuses (Standardized Lowercase for API/n8n)
    public const STATUS_MENUNGGU = 'menunggu_verifikasi';

    public const STATUS_MENUNGGU_KELENGKAPAN = 'menunggu_kelengkapan';

    public const STATUS_DIPROSES = 'diproses';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DITOLAK = 'ditolak';

    // Konfirmasi Operator Layanan Desa (OLD) Statuses
    public const DESA_CONFIRM_TIDAK_PERLU = 'tidak_perlu';

    public const DESA_CONFIRM_MENUNGGU = 'menunggu';

    public const DESA_CONFIRM_TERKONFIRMASI = 'terkonfirmasi';

    public const DESA_CONFIRM_DITOLAK = 'ditolak';

    public const DESA_CONFIRM_DIBATALKAN_WARGA = 'dibatalkan_warga';

    public const DESA_CONFIRM_KEDALUWARSA = 'kedaluwarsa_sla';

    // Privacy Types
    public const PRIVACY_NORMAL = 'normal';

    public const PRIVACY_RAHASIA = 'rahasia';

    public const PRIVACY_ANONIM = 'anonim';

    protected $guarded = [];

    /**
     * Get human readable category label
     */
    public function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            self::CATEGORY_PELAYANAN => 'Pelayanan Berkas',
            self::CATEGORY_PENGADUAN => 'Pengaduan Masyarakat',
            self::CATEGORY_UMKM => 'UMKM',
            self::CATEGORY_LOKER => 'Loker',
            self::CATEGORY_PEKERJAAN => 'Pekerjaan & Jasa',
            default => ucfirst($this->category ?? 'Layanan')
        };
    }

    /**
     * Get nama for compatibility with admin templates using $item->nama
     */
    public function getNamaAttribute(): ?string
    {
        return $this->nama_pemohon;
    }

    protected $casts = [
        'is_agreed' => 'boolean',
        'handled_at' => 'datetime',
        'ready_at' => 'datetime',
        'feedback_at' => 'datetime',
        'desa_confirmed_at' => 'datetime',
        'desa_sla_reminded_at' => 'datetime',
        'desa_sla_escalated_at' => 'datetime',
        'risk_flag' => 'boolean',
        'result_downloaded_at' => 'datetime',
        'result_download_count' => 'integer',
        'result_expires_at' => 'datetime',
        'result_purged_at' => 'datetime',
    ];

    public function histories()
    {
        return $this->hasMany(PublicServiceHistory::class, 'public_service_id')->orderBy('created_at', 'desc');
    }

    /**
     * The "booting" method of the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (! $model->tracking_code) {
                $model->tracking_code = static::generateUniqueTrackingCode();
            }
            // Auto-generate whatsapp_suffix for faster lookups
            if ($model->whatsapp) {
                $model->whatsapp_suffix = static::generateWhatsAppSuffix($model->whatsapp);
            }
        });

        static::updating(function ($model) {
            // Update whatsapp_suffix when whatsapp changes
            if ($model->isDirty('whatsapp')) {
                $model->whatsapp_suffix = static::generateWhatsAppSuffix($model->whatsapp);
            }
        });
    }

    /**
     * Generate WhatsApp suffix (last 10 digits) for faster lookup
     */
    public static function generateWhatsAppSuffix(string $whatsapp): string
    {
        $clean = preg_replace('/[^0-9]/', '', $whatsapp);

        return substr($clean, -10);
    }

    /**
     * Generate a unique 8-character ambiguous-free alphanumeric tracking code (random_int).
     */
    public static function generateUniqueTrackingCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, $max)];
            }
        } while (static::where('tracking_code', $code)->exists());

        return $code;
    }

    public function desaConfirmations()
    {
        return $this->hasMany(DesaConfirmation::class, 'public_service_id')->orderByDesc('created_at');
    }

    public function confirmedByOperator()
    {
        return $this->belongsTo(DesaServiceOperator::class, 'desa_confirmed_by');
    }

    public function submittedByUser()
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function getDesaConfirmationBadgeAttribute(): array
    {
        $desaName = $this->desa?->nama_desa ?? 'Desa';

        return match ($this->desa_confirmation_status) {
            self::DESA_CONFIRM_MENUNGGU => [
                'label' => "Menunggu Konfirmasi {$desaName}",
                'short' => 'Menunggu Desa',
                'bg' => '#fef3c7',
                'color' => '#92400e',
                'icon' => 'fa-clock',
            ],
            self::DESA_CONFIRM_TERKONFIRMASI => [
                'label' => "Terkonfirmasi OLD Desa {$desaName}",
                'short' => 'Terkonfirmasi OLD',
                'bg' => '#dcfce7',
                'color' => '#166534',
                'icon' => 'fa-check-circle',
            ],
            self::DESA_CONFIRM_DITOLAK => [
                'label' => "Ditolak OLD Desa {$desaName}",
                'short' => 'Ditolak OLD',
                'bg' => '#fee2e2',
                'color' => '#991b1b',
                'icon' => 'fa-exclamation-triangle',
            ],
            self::DESA_CONFIRM_DIBATALKAN_WARGA => [
                'label' => 'Dibatalkan Pemohon',
                'short' => 'Dibatalkan Warga',
                'bg' => '#f1f5f9',
                'color' => '#334155',
                'icon' => 'fa-ban',
            ],
            self::DESA_CONFIRM_KEDALUWARSA => [
                'label' => 'Belum Direspons Desa (Verifikasi Manual)',
                'short' => 'SLA Lewat',
                'bg' => '#ffedd5',
                'color' => '#9a3412',
                'icon' => 'fa-hourglass-end',
            ],
            default => [
                'label' => 'Tidak Diperlukan',
                'short' => '—',
                'bg' => 'transparent',
                'color' => '#64748b',
                'icon' => 'fa-minus',
            ],
        };
    }

    public function desa()
    {
        return $this->belongsTo(Desa::class);
    }

    public function attachments()
    {
        return $this->hasMany(PublicServiceAttachment::class, 'public_service_id');
    }

    public function documentScreenings()
    {
        return $this->hasMany(DocumentScreening::class, 'public_service_id')->orderByDesc('created_at');
    }

    public function latestDocumentScreening()
    {
        return $this->hasOne(DocumentScreening::class, 'public_service_id')->latestOfMany();
    }

    public function handler()
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * Helpers for Automation & UI
     */
    public function getStatusLabelAttribute()
    {
        return match ($this->status) {
            self::STATUS_MENUNGGU => 'Menunggu Verifikasi',
            self::STATUS_MENUNGGU_KELENGKAPAN => 'Menunggu Kelengkapan Berkas',
            self::STATUS_DIPROSES => 'Sedang Diproses',
            self::STATUS_SELESAI => 'Selesai',
            self::STATUS_DITOLAK => 'Ditolak / Tidak Valid',
            default => $this->status // Fallback for legacy data
        };
    }

    public function getStatusColorAttribute()
    {
        return match ($this->status) {
            self::STATUS_MENUNGGU => 'amber',
            self::STATUS_MENUNGGU_KELENGKAPAN => 'amber',
            self::STATUS_DIPROSES => 'blue',
            self::STATUS_SELESAI => 'emerald',
            self::STATUS_DITOLAK => 'rose',
            default => 'slate'
        };
    }

    /**
     * Get the explicit public response or the default one for pending/processing reports.
     */
    public function getEffectivePublicResponseAttribute()
    {
        // Safe check: If tracking_code is missing for legacy records, generate it on the fly
        if (! $this->tracking_code) {
            $this->tracking_code = static::generateUniqueTrackingCode();
            $this->save();
        }

        if ($this->public_response) {
            return $this->public_response;
        }

        if ($this->status === self::STATUS_MENUNGGU_KELENGKAPAN) {
            return 'Berkas persyaratan belum lengkap. Mohon lengkapi dokumen wajib sesuai catatan petugas agar permohonan dapat diproses.';
        }

        if (in_array($this->status, [self::STATUS_MENUNGGU, self::STATUS_DIPROSES])) {
            return 'akan segera di tindak lanjuti 2 x24 jam anda akan mendapat laporan';
        }

        return null;
    }

    /**
     * Relationship for eager loading anomaly detection
     */
    public function previousSimilarSuccess()
    {
        return $this->hasOne(self::class, 'nik', 'nik')
            ->where('id', '!=', $this->id)
            ->whereColumn('jenis_layanan', 'jenis_layanan')
            ->where('status', self::STATUS_SELESAI)
            ->where('created_at', '>=', now()->subDays(90))
            ->latest();
    }

    /**
     * Check if this NIK has a completed service of a similar type within the last X days.
     */
    public function getRecentSimilarServiceAttribute()
    {
        if (! $this->nik) {
            return null;
        }

        if ($this->relationLoaded('previousSimilarSuccess')) {
            return $this->previousSimilarSuccess;
        }

        return self::where('nik', $this->nik)
            ->where('id', '!=', $this->id)
            ->where('jenis_layanan', $this->jenis_layanan)
            ->where('status', self::STATUS_SELESAI)
            ->where('created_at', '>=', now()->subDays(90))
            ->latest()
            ->first();
    }
}
