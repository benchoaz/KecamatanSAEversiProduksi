<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NewsDistributionLog extends Model
{
    use HasFactory;

    public const CHANNEL_WEBSITE = 'website';

    public const CHANNEL_SOCIAL = 'social_media';

    public const STATUS_PENDING = 'pending';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PUBLISHING = 'publishing';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FAILED = 'failed';

    public const STATUS_MANUAL_REQUIRED = 'manual_required';

    public const TAKEDOWN_DELETED_API = 'deleted_api';

    public const TAKEDOWN_MANUAL_REQUIRED = 'manual_takedown_required';

    public const TAKEDOWN_DELETED_MANUAL = 'deleted_manual';

    public const TAKEDOWN_CANCELLED = 'cancelled';

    protected $fillable = [
        'berita_id',
        'channel_type',
        'target_id',
        'target_name_snapshot',
        'idempotency_key',
        'status',
        'takedown_status',
        'takedown_reason',
        'takedown_at',
        'takedown_by',
        'remote_post_id',
        'first_comment_id',
        'remote_url',
        'payload_snapshot',
        'response_excerpt',
        'error_message',
        'attempts',
        'published_at',
    ];

    protected $casts = [
        'payload_snapshot' => 'array',
        'attempts' => 'integer',
        'published_at' => 'datetime',
        'takedown_at' => 'datetime',
    ];

    public function berita()
    {
        return $this->belongsTo(Berita::class, 'berita_id');
    }

    public function websiteTarget()
    {
        return $this->belongsTo(NewsDistributionTarget::class, 'target_id');
    }

    public function socialAccount()
    {
        return $this->belongsTo(SocialMediaAccount::class, 'target_id');
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PUBLISHED => 'bg-success-subtle text-success',
            self::STATUS_QUEUED, self::STATUS_PUBLISHING, self::STATUS_PENDING => 'bg-info-subtle text-info',
            self::STATUS_MANUAL_REQUIRED => 'bg-warning-subtle text-warning',
            self::STATUS_FAILED => 'bg-danger-subtle text-danger',
            default => 'bg-secondary-subtle text-secondary',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PUBLISHED => 'Terbit',
            self::STATUS_QUEUED => 'Dalam Antrean',
            self::STATUS_PUBLISHING => 'Mengirim...',
            self::STATUS_PENDING => 'Menunggu',
            self::STATUS_MANUAL_REQUIRED => 'Perlu Tempel Manual',
            self::STATUS_FAILED => 'Gagal',
            default => ucfirst((string) $this->status),
        };
    }
}
