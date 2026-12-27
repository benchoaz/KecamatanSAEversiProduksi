<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class ApiAccessLog extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = [
        'api_token_id',
        'method',
        'endpoint',
        'status_code',
        'ip_address',
        'duration_ms',
        'created_at',
    ];

    protected $casts = [
        'status_code' => 'integer',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];

    public function apiToken()
    {
        return $this->belongsTo(ApiToken::class);
    }

    /**
     * Auto-prune API access logs older than 30 days.
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<=', now()->subDays(30));
    }
}
