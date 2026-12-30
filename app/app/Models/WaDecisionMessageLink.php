<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaDecisionMessageLink extends Model
{
    use HasFactory;

    protected $fillable = [
        'wa_message_id',
        'phone',
        'scope',
        'subject_type',
        'subject_id',
        'subject_uuid',
        'decision_group_key',
        'resolved_at',
        'resolved_by_trusted_id',
        'resolution_action',
        'expires_at',
    ];

    protected $casts = [
        'subject_id' => 'integer',
        'resolved_at' => 'datetime',
        'resolved_by_trusted_id' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function resolvedByTrusted(): BelongsTo
    {
        return $this->belongsTo(AiTrustedNumber::class, 'resolved_by_trusted_id');
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
