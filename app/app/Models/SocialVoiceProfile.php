<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class SocialVoiceProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'provider',
        'voice_name',
        'gender_hint',
        'domain_scope',
        'style_instruction',
        'speaking_rate',
        'sample_preview_path',
        'is_default_berita',
        'is_default_umkm',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'speaking_rate' => 'float',
        'is_default_berita' => 'boolean',
        'is_default_umkm' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $appends = ['sample_preview_url'];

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

    public function getSamplePreviewUrlAttribute(): ?string
    {
        if (empty($this->sample_preview_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->sample_preview_path);
    }

    public static function resolveDefault(string $domain = 'all'): ?self
    {
        $flagColumn = $domain === 'umkm' ? 'is_default_umkm' : 'is_default_berita';

        $preferred = static::query()
            ->active()
            ->forDomain($domain)
            ->where($flagColumn, true)
            ->orderBy('sort_order')
            ->first();

        if ($preferred) {
            return $preferred;
        }

        return static::query()
            ->active()
            ->forDomain($domain)
            ->orderBy('sort_order')
            ->first();
    }
}
