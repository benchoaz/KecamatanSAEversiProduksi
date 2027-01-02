<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

class SocialVideoRender extends Model
{
    use HasFactory;

    public const MODE_MONTAGE_BEAT = 'montage_beat';

    public const MODE_EDITORIAL_VO = 'editorial_vo';

    public const MODE_RAW_OVERLAY = 'raw_overlay';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RENDERING = 'rendering';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'renderable_type',
        'renderable_id',
        'mode',
        'status',
        'timeline_json',
        'bgm_preset',
        'audio_track_id',
        'voice_source',
        'voice_profile_id',
        'output_video_path',
        'cover_image_path',
        'duration_sec',
        'size_bytes',
        'lufs_measured',
        'faststart_verified',
        'error_message',
        'requested_by',
        'started_at',
        'completed_at',
        'delete_after_at',
    ];

    protected $casts = [
        'timeline_json' => 'array',
        'duration_sec' => 'float',
        'size_bytes' => 'integer',
        'lufs_measured' => 'float',
        'faststart_verified' => 'boolean',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'delete_after_at' => 'datetime',
    ];

    protected $appends = ['output_video_url', 'cover_image_url'];

    public function renderable(): MorphTo
    {
        return $this->morphTo();
    }

    public function audioTrack(): BelongsTo
    {
        return $this->belongsTo(SocialAudioTrack::class, 'audio_track_id')->withTrashed();
    }

    public function voiceProfile(): BelongsTo
    {
        return $this->belongsTo(SocialVoiceProfile::class, 'voice_profile_id');
    }

    public function getOutputVideoUrlAttribute(): ?string
    {
        if (empty($this->output_video_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->output_video_path);
    }

    public function getCoverImageUrlAttribute(): ?string
    {
        if (empty($this->cover_image_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->cover_image_path);
    }
}
