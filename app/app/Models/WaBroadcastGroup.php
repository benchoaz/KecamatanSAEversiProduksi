<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WaBroadcastGroup extends Model
{
    use HasFactory;

    protected $fillable = [
        'group_jid',
        'group_name',
        'category',
        'participant_count',
        'is_active',
        'receive_earthquake_alert',
        'last_synced_at',
    ];

    protected $casts = [
        'participant_count' => 'integer',
        'is_active' => 'boolean',
        'receive_earthquake_alert' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WaBroadcastDelivery::class);
    }
}
