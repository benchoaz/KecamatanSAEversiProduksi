<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Desa extends Model
{
    protected $table = 'desa';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $clearCache = static function (): void {
            Cache::forget('app_profile_desa_count');
            Cache::forget('app_profile_sample_desas');
        };

        static::saved($clearCache);
        static::deleted($clearCache);
    }

    const STATUS_AKTIF = 'aktif';

    const STATUS_TIDAK_AKTIF = 'tidak_aktif';

    protected $casts = [
        'is_active' => 'boolean',
        'stat_pendidikan' => 'array',
        'stat_pekerjaan' => 'array',
        'stat_agama' => 'array',
        'stat_kesehatan' => 'array',
        'stat_desil' => 'array',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_AKTIF);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function beritas()
    {
        return $this->hasMany(Berita::class, 'desa_id');
    }

    public function submissions()
    {
        return $this->hasMany(Submission::class);
    }

    public function personil()
    {
        return $this->hasMany(PersonilDesa::class, 'desa_id');
    }

    public function lembaga()
    {
        return $this->hasMany(LembagaDesa::class, 'desa_id');
    }

    public function inventaris()
    {
        return $this->hasMany(InventarisDesa::class, 'desa_id');
    }

    public function perencanaan()
    {
        return $this->hasMany(PerencanaanDesa::class, 'desa_id');
    }

    public function dokumens()
    {
        return $this->hasMany(DokumenDesa::class, 'desa_id');
    }

    public function trantibumKejadians()
    {
        return $this->hasMany(TrantibumKejadian::class, 'desa_id');
    }

    public function relawans()
    {
        return $this->hasMany(TrantibumRelawan::class, 'desa_id');
    }
}
