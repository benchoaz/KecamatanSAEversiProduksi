<?php

namespace App\Models;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Model;

class ComplaintPartner extends Model
{
    public const DEFAULT_ROLES = [
        'kades' => 'Kepala Desa (Kades)',
        'polsek' => 'Polsek',
        'koramil' => 'Koramil',
        'puskesmas' => 'Kepala Puskesmas',
        'bidan_desa' => 'Bidan Desa',
        'kua' => 'KUA Kecamatan',
        'diknas' => 'Cabang / Korwil Dinas Pendidikan',
        'mui' => 'MUI Kecamatan',
    ];

    protected $fillable = [
        'role_type',
        'role_label',
        'name',
        'institution_name',
        'desa_id',
        'whatsapp_number',
        'secondary_whatsapp',
        'is_active',
        'working_hours_only',
        'notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'working_hours_only' => 'boolean',
    ];

    public function desa()
    {
        return $this->belongsTo(Desa::class);
    }

    public function dispositions()
    {
        return $this->hasMany(ComplaintDisposition::class, 'complaint_partner_id')->orderByDesc('dispatched_at');
    }

    public static function findActiveByPhone(string $phone): ?self
    {
        $norm = PhoneNormalizer::toIndonesian($phone, true);
        if ($norm === '') {
            return null;
        }

        return static::where('is_active', true)
            ->where(function ($q) use ($norm) {
                $q->where('whatsapp_number', $norm)
                    ->orWhere('secondary_whatsapp', $norm);
            })
            ->first();
    }
}
