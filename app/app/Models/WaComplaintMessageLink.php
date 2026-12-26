<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaComplaintMessageLink extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'wa_message_id',
        'phone',
        'actor_type',
        'public_service_id',
        'disposition_id',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function service()
    {
        return $this->belongsTo(PublicService::class, 'public_service_id');
    }
}
