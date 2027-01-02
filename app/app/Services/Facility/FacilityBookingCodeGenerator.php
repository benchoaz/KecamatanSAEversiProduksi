<?php

namespace App\Services\Facility;

use App\Models\FacilityBooking;
use Carbon\Carbon;

class FacilityBookingCodeGenerator
{
    /**
     * Unambiguous alphanumeric alphabet (excludes 0/O and 1/I).
     */
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function generate(?Carbon $date = null): string
    {
        $prefix = 'PJM-'.($date ?? Carbon::now('Asia/Jakarta'))->format('Ymd').'-';

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $suffix = $this->randomSuffix(4);
            $code = $prefix.$suffix;
            if (! FacilityBooking::where('booking_code', $code)->exists()) {
                return $code;
            }
        }

        return $prefix.$this->randomSuffix(6);
    }

    protected function randomSuffix(int $length): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }
}
