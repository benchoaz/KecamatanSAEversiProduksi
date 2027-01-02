<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityBookingLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'facility_booking_id',
        'actor_user_id',
        'actor_label',
        'action',
        'from_status',
        'to_status',
        'note',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(FacilityBooking::class, 'facility_booking_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
