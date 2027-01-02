<?php

namespace App\Console\Commands;

use App\Jobs\SendFacilityBookingNotificationJob;
use App\Models\FacilityBooking;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SendFacilityBookingRemindersCommand extends Command
{
    protected $signature = 'facility:send-reminders';

    protected $description = 'Kirim pengingat WhatsApp H-1 untuk peminjaman fasilitas yang sudah disetujui.';

    public function handle(): int
    {
        if (! Schema::hasTable('facility_bookings')) {
            return self::SUCCESS;
        }

        $tomorrowStart = Carbon::now('Asia/Jakarta')->addDay()->startOfDay();
        $tomorrowEnd = $tomorrowStart->copy()->endOfDay();

        $bookings = FacilityBooking::query()
            ->where('booking_type', FacilityBooking::TYPE_PUBLIC)
            ->where('status', FacilityBooking::STATUS_APPROVED)
            ->whereNull('reminded_h1_at')
            ->whereBetween('start_at', [$tomorrowStart, $tomorrowEnd])
            ->get();

        foreach ($bookings as $booking) {
            SendFacilityBookingNotificationJob::dispatch($booking->id, 'reminder_h1')->onQueue('whatsapp');
            $booking->update(['reminded_h1_at' => now()]);
        }

        $this->info("Dispatched {$bookings->count()} H-1 facility booking reminders.");

        return self::SUCCESS;
    }
}
