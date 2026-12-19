<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaBroadcastDelivery extends Model
{
    use HasFactory;

    protected $fillable = [
        'bmkg_alert_log_id',
        'wa_broadcast_group_id',
        'group_jid',
        'message_type',
        'status',
        'provider_response',
        'sent_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    public function alertLog(): BelongsTo
    {
        return $this->belongsTo(BmkgAlertLog::class, 'bmkg_alert_log_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(WaBroadcastGroup::class, 'wa_broadcast_group_id');
    }
}
