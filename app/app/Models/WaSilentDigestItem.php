<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WaSilentDigestItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'scope',
        'subject_type',
        'subject_id',
        'subject_uuid',
        'priority',
        'title',
        'summary',
        'payload',
        'dispatched_at',
    ];

    protected $casts = [
        'subject_id' => 'integer',
        'payload' => 'array',
        'dispatched_at' => 'datetime',
    ];

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('dispatched_at');
    }
}
