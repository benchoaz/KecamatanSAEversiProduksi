<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PublicServiceAttachment extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'ai_screening_json' => 'array',
        'ai_score' => 'integer',
        'ai_confidence' => 'integer',
    ];

    public function service()
    {
        return $this->belongsTo(PublicService::class, 'public_service_id');
    }

    public function publicService()
    {
        return $this->service();
    }

    public function screenings()
    {
        return $this->hasMany(DocumentScreening::class, 'attachment_id')->orderByDesc('created_at');
    }
}
