<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentScreening extends Model
{
    use HasFactory;

    public const STATUS_NO_INDICATION = 'TIDAK_ADA_INDIKASI';

    public const STATUS_NEEDS_REVIEW = 'PERLU_VERIFIKASI';

    public const STATUS_STRONG_INDICATION = 'INDIKASI_KUAT';

    public const STATUS_CANNOT_ASSESS = 'TIDAK_DAPAT_DINILAI';

    protected $guarded = [];

    protected $casts = [
        'input_context' => 'array',
        'result_json' => 'array',
        'lapisan0_json' => 'array',
        'forensik_json' => 'array',
        'ekstraksi_json' => 'array',
        'kelengkapan_bukti' => 'array',
        'verifikasi_sumber_json' => 'array',
        'consensus_used' => 'boolean',
        'skor' => 'integer',
        'keyakinan' => 'integer',
        'attachments_count' => 'integer',
        'ai_tokens_used' => 'integer',
        'keputusan_at' => 'datetime',
        'purge_after_at' => 'datetime',
        'pii_purged_at' => 'datetime',
    ];

    public static function normalizeAdvisoryStatus(?string $status): string
    {
        return match (strtoupper(trim((string) $status))) {
            'ASLI', self::STATUS_NO_INDICATION => self::STATUS_NO_INDICATION,
            'PALSU', self::STATUS_STRONG_INDICATION => self::STATUS_STRONG_INDICATION,
            self::STATUS_CANNOT_ASSESS => self::STATUS_CANNOT_ASSESS,
            default => self::STATUS_NEEDS_REVIEW,
        };
    }

    public static function advisoryLabel(?string $status): string
    {
        return match (self::normalizeAdvisoryStatus($status)) {
            self::STATUS_NO_INDICATION => 'Tampilan Wajar (Belum Terverifikasi Sumber)',
            self::STATUS_STRONG_INDICATION => 'Indikasi Kuat Anomali',
            self::STATUS_CANNOT_ASSESS => 'Tidak Dapat Dinilai',
            default => 'Perlu Verifikasi Tambahan',
        };
    }

    public function isCryptoSourceVerified(): bool
    {
        return (bool) data_get($this->result_json, 'verifikasi_sumber.crypto_trusted', false);
    }

    public function isOfficerSourceVerified(): bool
    {
        $v = is_array($this->verifikasi_sumber_json) ? $this->verifikasi_sumber_json : [];

        return (bool) ($v['qr_checked'] ?? false)
            || (bool) ($v['siak_checked'] ?? false)
            || (bool) ($v['fisik_checked'] ?? false);
    }

    public function isSourceVerified(): bool
    {
        return $this->isCryptoSourceVerified() || $this->isOfficerSourceVerified();
    }

    public function publicService()
    {
        return $this->belongsTo(PublicService::class, 'public_service_id');
    }

    public function attachment()
    {
        return $this->belongsTo(PublicServiceAttachment::class, 'attachment_id');
    }

    public function screener()
    {
        return $this->belongsTo(User::class, 'screened_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'keputusan_oleh');
    }
}
