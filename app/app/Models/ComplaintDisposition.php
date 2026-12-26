<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ComplaintDisposition extends Model
{
    public const STATUS_DIKIRIM = 'dikirim';

    public const STATUS_DITERIMA = 'diterima';

    public const STATUS_DIPROSES = 'diproses';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DITOLAK = 'ditolak';

    protected $fillable = [
        'public_service_id',
        'complaint_partner_id',
        'dispatch_code',
        'partner_wa_message_id',
        'dispatched_by',
        'instruction_note',
        'hide_reporter_identity',
        'status',
        'raw_partner_input',
        'partner_response',
        'partner_evidence_path',
        'partner_evidence_sha256',
        'dispatched_at',
        'acknowledged_at',
        'resolved_at',
        'reminded_at',
    ];

    protected $casts = [
        'hide_reporter_identity' => 'boolean',
        'dispatched_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
        'reminded_at' => 'datetime',
    ];

    public static function generateDispatchCode(): string
    {
        do {
            $code = strtoupper(Str::random(6));
        } while (static::where('dispatch_code', $code)->exists());

        return $code;
    }

    public function service()
    {
        return $this->belongsTo(PublicService::class, 'public_service_id');
    }

    public function partner()
    {
        return $this->belongsTo(ComplaintPartner::class, 'complaint_partner_id');
    }

    public function dispatcher()
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DIKIRIM => 'Terkirim ke Mitra',
            self::STATUS_DITERIMA => 'Diterima Mitra',
            self::STATUS_DIPROSES => 'Ditangani Mitra',
            self::STATUS_SELESAI => 'Selesai oleh Mitra',
            self::STATUS_DITOLAK => 'Dikembalikan Mitra',
            default => ucfirst((string) $this->status),
        };
    }
}
