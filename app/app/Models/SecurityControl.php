<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityControl extends Model
{
    use HasFactory;

    public const TYPE_IP_BLOCK = 'ip_block';

    public const TYPE_PUBLIC_LOCKDOWN = 'public_lockdown';

    public const TYPE_GOWA_WEBHOOK_LOCK = 'gowa_webhook_lock';

    protected $fillable = [
        'type',
        'target',
        'reason',
        'expires_at',
        'is_active',
        'created_by_trusted_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'expires_at' => 'datetime',
        'created_by_trusted_id' => 'integer',
    ];

    public function scopeActiveNow(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function createdByTrusted(): BelongsTo
    {
        return $this->belongsTo(AiTrustedNumber::class, 'created_by_trusted_id');
    }
}
