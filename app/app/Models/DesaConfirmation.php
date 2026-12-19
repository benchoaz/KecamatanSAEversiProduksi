<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesaConfirmation extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_service_id',
        'desa_id',
        'operator_id',
        'decision',
        'reason',
        'responded_from',
        'channel',
        'notified_at',
        'responded_at',
        'meta',
    ];

    protected $casts = [
        'notified_at' => 'datetime',
        'responded_at' => 'datetime',
        'meta' => 'array',
    ];

    public function publicService(): BelongsTo
    {
        return $this->belongsTo(PublicService::class, 'public_service_id');
    }

    public function desa(): BelongsTo
    {
        return $this->belongsTo(Desa::class, 'desa_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(DesaServiceOperator::class, 'operator_id');
    }
}
