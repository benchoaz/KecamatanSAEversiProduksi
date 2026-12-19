<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UmkmBlastClick extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'campaign_id',
        'umkm_id',
        'source_platform',
        'event_type',
        'ip_hash',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(UmkmBlastCampaign::class, 'campaign_id');
    }

    public function umkm(): BelongsTo
    {
        return $this->belongsTo(Umkm::class, 'umkm_id', 'id');
    }
}
