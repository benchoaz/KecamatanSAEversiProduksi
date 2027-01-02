<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Berita extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'berita';

    protected $fillable = [
        'judul',
        'slug',
        'ringkasan',
        'konten',
        'kategori',
        'thumbnail',
        'youtube_url',
        'social_video_path',
        'social_video_delete_at',
        'status',
        'view_count',
        'author_id',
        'published_at',
        'desa_id',
        'scope',
        'source_type',
        'external_url',
        'external_source',
        'external_id',
        'clickbait_headline',
        'priority_level',
        'five_w_one_h',
        'gallery_images',
        'social_captions',
        'input_channel',
        'source_trusted_number_id',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'scheduled_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'social_video_delete_at' => 'datetime',
        'five_w_one_h' => 'array',
        'gallery_images' => 'array',
        'social_captions' => 'array',
    ];

    /**
     * Scope a query to only include published news.
     */
    public function scopePublished($query)
    {
        return $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    protected $appends = ['thumbnail_url'];

    /**
     * Get the robust thumbnail URL with fallback support.
     */
    public function getThumbnailUrlAttribute(): string
    {
        $thumb = $this->thumbnail;

        // 1. If empty, try extracting the first image from HTML content before falling back to placeholder
        if (empty($thumb)) {
            if (! empty($this->konten) && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $this->konten, $m)) {
                $thumb = $m[1];
            } else {
                return $this->getFallbackImage();
            }
        }

        // 2. Handle relative paths (legacy or local uploads)
        if (! Str::startsWith($thumb, ['http://', 'https://', 'data:'])) {
            return asset('storage/'.$thumb);
        }

        // 3. Robustness: Check for common placeholder patterns or broken indicators
        $placeholders = ['placeholder', 'loading', 'pixel', 'blank', 'no-image'];
        foreach ($placeholders as $p) {
            if (Str::contains(strtolower($thumb), $p)) {
                return $this->getFallbackImage();
            }
        }

        return $thumb;
    }

    /**
     * Internal helper for beautiful fallback images.
     */
    private function getFallbackImage(): string
    {
        $category = strtolower($this->kategori ?? '');

        if (Str::contains($category, 'umkm')) {
            return 'https://images.unsplash.com/photo-1542838132-92c53300491e?auto=format&fit=crop&q=80&w=800'; // Market/Produce
        }

        if (Str::contains($category, 'desa')) {
            return 'https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&q=80&w=800'; // Rural/Field
        }

        // Default: Professional Government/Building
        return 'https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?auto=format&fit=crop&q=80&w=800';
    }

    /**
     * Relationship to the author (User).
     */
    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Relationship to the village (Desa).
     */
    public function desa()
    {
        return $this->belongsTo(Desa::class, 'desa_id');
    }

    /**
     * Log distribusi omnichannel (website eksternal & medsos).
     */
    public function distributionLogs()
    {
        return $this->hasMany(NewsDistributionLog::class, 'berita_id')->latest();
    }

    /**
     * Agregasi klik berita harian per kanal sumber (Zero-PII).
     */
    public function socialClicks()
    {
        return $this->hasMany(NewsSocialClick::class, 'berita_id');
    }

    /**
     * Riwayat render video pendek 9:16 (Mode A/B/C).
     */
    public function videoRenders()
    {
        return $this->morphMany(SocialVideoRender::class, 'renderable')->latest();
    }

    /**
     * Render video pendek terbaru.
     */
    public function latestVideoRender()
    {
        return $this->morphOne(SocialVideoRender::class, 'renderable')->latestOfMany();
    }

    /**
     * Daftar URL publik seluruh foto galeri berita.
     *
     * @return array<int, string>
     */
    public function galleryImageUrls(): array
    {
        $items = is_array($this->gallery_images) ? $this->gallery_images : [];
        $urls = [];
        foreach ($items as $item) {
            $path = is_string($item) ? trim($item) : '';
            if ($path === '') {
                continue;
            }
            $urls[] = Str::startsWith($path, ['http://', 'https://', 'data:'])
                ? $path
                : asset('storage/'.ltrim($path, '/'));
        }

        return $urls;
    }

    /**
     * Nomor khusus WA sumber berita (jika berasal dari bot WA).
     */
    public function sourceTrustedNumber()
    {
        return $this->belongsTo(AiTrustedNumber::class, 'source_trusted_number_id');
    }

    /**
     * Editor yang menyetujui/menolak berita.
     */
    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Generate slug before saving if not provided.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($berita) {
            if (! $berita->slug) {
                $berita->slug = Str::slug($berita->judul).'-'.Str::random(5);
            }
        });
    }
}
