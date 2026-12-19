<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AiCommandLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'trusted_number_id',
        'phone_number',
        'raw_message',
        'parsed_action',
        'parsed_payload',
        'target_memory_id',
        'execution_status',
        'response_summary',
        'created_at',
    ];

    protected $casts = [
        'parsed_payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function trustedNumber()
    {
        return $this->belongsTo(AiTrustedNumber::class, 'trusted_number_id');
    }

    public function targetMemory()
    {
        return $this->belongsTo(AiGlobalMemory::class, 'target_memory_id');
    }
}
