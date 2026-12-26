<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComplaintAccessLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'public_service_id',
        'user_id',
        'action',
        'ip_address',
        'user_agent',
        'accessed_at',
    ];

    protected $casts = [
        'accessed_at' => 'datetime',
    ];

    public function service()
    {
        return $this->belongsTo(PublicService::class, 'public_service_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
