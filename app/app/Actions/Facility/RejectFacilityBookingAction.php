<?php

namespace App\Actions\Facility;

use App\Jobs\SendFacilityBookingNotificationJob;
use App\Models\FacilityBooking;
use App\Models\FacilityBookingLog;
use App\Models\User;

class RejectFacilityBookingAction
{
    /**
     * @return array{success: bool, message: string, booking?: FacilityBooking}
     */
    public function execute(FacilityBooking $booking, User $actor, string $reason): array
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 3) {
            return ['success' => false, 'message' => 'Alasan penolakan wajib diisi minimal 3 karakter.'];
        }

        $oldStatus = $booking->status;
        $booking->update([
            'status' => FacilityBooking::STATUS_REJECTED,
            'decided_by' => $actor->id,
            'decided_at' => now(),
            'decision_note' => $cleanReason,
        ]);

        FacilityBookingLog::create([
            'facility_booking_id' => $booking->id,
            'actor_user_id' => $actor->id,
            'actor_label' => $actor->nama_lengkap ?? $actor->name ?? $actor->username ?? 'Operator',
            'action' => 'rejected',
            'from_status' => $oldStatus,
            'to_status' => FacilityBooking::STATUS_REJECTED,
            'note' => $cleanReason,
            'created_at' => now(),
        ]);

        SendFacilityBookingNotificationJob::dispatch($booking->id, 'rejected')->onQueue('whatsapp');

        return [
            'success' => true,
            'message' => "Pengajuan {$booking->booking_code} berhasil ditolak.",
            'booking' => $booking->fresh(),
        ];
    }
}
