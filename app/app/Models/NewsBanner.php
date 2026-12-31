<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NewsBanner extends Model
{
    use Auditable, HasFactory;

    public const POSITION_AUTO = 'auto';

    public const POSITION_TOP = 'top';

    public const POSITION_IN_FEED = 'in_feed';

    public const POSITION_SIDEBAR = 'sidebar';

    public const POSITION_BOTTOM = 'bottom';

    public const POSITIONS = [
        self::POSITION_AUTO => 'Otomatis (Menyesuaikan Slot Kosong)',
        self::POSITION_TOP => 'Leaderboard Atas (1200×300 px · Rasio 4:1)',
        self::POSITION_IN_FEED => 'Tengah Daftar Berita (1200×320 px · Rasio 3:1 – 4:1)',
        self::POSITION_SIDEBAR => 'Sidebar Kanan (600×450 px · Rasio 4:3)',
        self::POSITION_BOTTOM => 'Bawah Artikel / Sebelum Footer (1200×300 px · Rasio 4:1)',
    ];

    public const POSITION_SPECS = [
        self::POSITION_AUTO => 'Rekomendasi 1200×300 px · Rasio 4:1 (atau menyesuaikan slot kosong, Maks. 2MB)',
        self::POSITION_TOP => 'Rekomendasi 1200×300 px · Rasio 4:1 (Maks. 2MB)',
        self::POSITION_IN_FEED => 'Rekomendasi 1200×320 px · Rasio 3:1 – 4:1 (Maks. 2MB)',
        self::POSITION_SIDEBAR => 'Rekomendasi 600×450 px · Rasio 4:3 (Maks. 2MB)',
        self::POSITION_BOTTOM => 'Rekomendasi 1200×300 px · Rasio 4:1 (Maks. 2MB)',
    ];

    protected $fillable = [
        'title',
        'image_path',
        'link_url',
        'position',
        'priority',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'priority' => 'integer',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->orderBy('priority', 'desc');
    }

    public function getPositionLabelAttribute(): string
    {
        $position = $this->position ?? self::POSITION_AUTO;

        return self::POSITIONS[$position] ?? self::POSITIONS[self::POSITION_AUTO];
    }

    public function getSafeLinkUrlAttribute(): ?string
    {
        $url = trim((string) ($this->link_url ?? ''));
        if ($url === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }

    public function getImageUrlAttribute(): string
    {
        return asset('storage/'.ltrim((string) $this->image_path, '/'));
    }
}
