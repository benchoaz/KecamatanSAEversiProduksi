<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class SocialAudioTrack extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'slug',
        'file_path',
        'mime_type',
        'size_bytes',
        'duration_sec',
        'bpm',
        'mood_category',
        'domain_scope',
        'default_volume_db',
        'license_source',
        'license_note',
        'is_default_mode_a',
        'is_default_mode_b',
        'is_active',
        'uploaded_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'duration_sec' => 'float',
        'bpm' => 'integer',
        'default_volume_db' => 'float',
        'is_default_mode_a' => 'boolean',
        'is_default_mode_b' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $appends = ['file_url'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForDomain(Builder $query, string $domain): Builder
    {
        $domain = in_array($domain, ['berita', 'umkm'], true) ? $domain : 'all';
        if ($domain === 'all') {
            return $query;
        }

        return $query->whereIn('domain_scope', ['all', $domain]);
    }

    public function getFileUrlAttribute(): ?string
    {
        if (empty($this->file_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->file_path);
    }

    public static function resolveDefault(string $mode, string $domain = 'all'): ?self
    {
        $flagColumn = $mode === 'editorial_vo' ? 'is_default_mode_b' : 'is_default_mode_a';

        $preferred = static::query()
            ->active()
            ->forDomain($domain)
            ->where($flagColumn, true)
            ->orderByDesc('id')
            ->first();

        if ($preferred) {
            return $preferred;
        }

        return static::query()
            ->active()
            ->forDomain($domain)
            ->orderByDesc('id')
            ->first();
    }
}
