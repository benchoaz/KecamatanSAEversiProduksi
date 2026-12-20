<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentScreening extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'input_context' => 'array',
        'result_json' => 'array',
        'lapisan0_json' => 'array',
        'forensik_json' => 'array',
        'ekstraksi_json' => 'array',
        'consensus_used' => 'boolean',
        'skor' => 'integer',
        'keyakinan' => 'integer',
        'attachments_count' => 'integer',
    ];

    public function publicService()
    {
        return $this->belongsTo(PublicService::class, 'public_service_id');
    }

    public function attachment()
    {
        return $this->belongsTo(PublicServiceAttachment::class, 'attachment_id');
    }

    public function screener()
    {
        return $this->belongsTo(User::class, 'screened_by');
    }
}
