<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UmkmBlastCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'umkm_id',
        'umkm_product_id',
        'title',
        'status',
        'scheduled_at',
        'poster_square_path',
        'poster_vertical_path',
        'youtube_url',
        'social_video_path',
        'social_video_delete_at',
        'captions',
        'tiktok_video_script',
        'ai_source',
        'approved_by',
        'approved_at',
        'withdrawn_at',
        'withdrawn_by',
        'withdrawn_reason',
        'takedown_completed_at',
    ];

    protected $casts = [
        'captions' => 'array',
        'scheduled_at' => 'datetime',
        'approved_at' => 'datetime',
        'social_video_delete_at' => 'datetime',
        'withdrawn_at' => 'datetime',
        'takedown_completed_at' => 'datetime',
    ];

    public function isWithdrawn(): bool
    {
        return $this->status === 'withdrawn';
    }

    public function hasPendingManualTakedown(): bool
    {
        if ($this->relationLoaded('targets')) {
            return $this->targets->contains(fn ($t) => $t->status === 'manual_takedown_required');
        }

        return $this->targets()->where('status', 'manual_takedown_required')->exists();
    }

    public function umkm(): BelongsTo
    {
        return $this->belongsTo(Umkm::class, 'umkm_id', 'id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(UmkmProduct::class, 'umkm_product_id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(UmkmBlastTarget::class, 'campaign_id');
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(UmkmBlastClick::class, 'campaign_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function videoRenders()
    {
        return $this->morphMany(SocialVideoRender::class, 'renderable')->latest();
    }

    public function latestVideoRender()
    {
        return $this->morphOne(SocialVideoRender::class, 'renderable')->latestOfMany();
    }
}
