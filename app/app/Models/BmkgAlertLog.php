<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BmkgAlertLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'source_type',
        'alert_guid',
        'content_hash',
        'severity',
        'urgency',
        'headline',
        'area_matched',
        'effective_at',
        'expires_at',
        'raw_payload',
        'broadcast_status',
        'sent_groups_count',
        'failed_groups_count',
    ];

    protected $casts = [
        'effective_at' => 'datetime',
        'expires_at' => 'datetime',
        'raw_payload' => 'array',
        'sent_groups_count' => 'integer',
        'failed_groups_count' => 'integer',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WaBroadcastDelivery::class);
    }
}
