<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UmkmBlastTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_id',
        'platform',
        'mode',
        'status',
        'external_post_id',
        'permalink_url',
        'error_message',
        'published_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(UmkmBlastCampaign::class, 'campaign_id');
    }
}
