<?php

namespace App\Actions\Facility;

use App\Jobs\SendFacilityBookingNotificationJob;
use App\Models\FacilityBooking;
use App\Models\FacilityBookingLog;
use App\Models\User;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;

class CancelFacilityBookingAction
{
    public function __construct(
        protected FacilityScheduleService $scheduleService
    ) {}

    /**
     * @return array{success: bool, message: string, booking?: FacilityBooking}
     */
    public function execute(
        FacilityBooking $booking,
        string $reason,
        ?User $actor = null,
        bool $isSelfCancel = false
    ): array {
        if (! in_array($booking->status, [FacilityBooking::STATUS_PENDING, FacilityBooking::STATUS_APPROVED], true)) {
            return [
                'success' => false,
                'message' => "Pengajuan {$booking->booking_code} sudah berstatus {$booking->status_label} dan tidak dapat dibatalkan.",
            ];
        }

        if ($isSelfCancel) {
            $now = Carbon::now('Asia/Jakarta');
            $cutoffHours = $this->scheduleService->cancelCutoffHours();
            $hoursLeft = $booking->start_at->greaterThan($now)
                ? (int) $now->diffInHours($booking->start_at, true)
                : 0;

            if ($hoursLeft < $cutoffHours) {
                return [
                    'success' => false,
                    'message' => "Pembatalan mandiri hanya dapat dilakukan minimal {$cutoffHours} jam sebelum acara dimulai. Silakan hubungi petugas kecamatan.",
                ];
            }
        }

        $oldStatus = $booking->status;
        $cleanReason = trim($reason) !== '' ? trim($reason) : ($isSelfCancel ? 'Dibatalkan mandiri oleh pemohon.' : 'Dibatalkan oleh operator.');

        $booking->update([
            'status' => FacilityBooking::STATUS_CANCELLED,
            'decided_by' => $actor?->id ?? $booking->decided_by,
            'decided_at' => now(),
            'decision_note' => $cleanReason,
        ]);

        FacilityBookingLog::create([
            'facility_booking_id' => $booking->id,
            'actor_user_id' => $actor?->id,
            'actor_label' => $actor ? ($actor->nama_lengkap ?? $actor->name ?? 'Operator') : 'Pemohon',
            'action' => 'cancelled',
            'from_status' => $oldStatus,
            'to_status' => FacilityBooking::STATUS_CANCELLED,
            'note' => $cleanReason,
            'created_at' => now(),
        ]);

        if ($booking->booking_type === FacilityBooking::TYPE_PUBLIC) {
            SendFacilityBookingNotificationJob::dispatch($booking->id, 'cancelled')->onQueue('whatsapp');
        }

        return [
            'success' => true,
            'message' => "Pengajuan {$booking->booking_code} berhasil dibatalkan dan slot kembali tersedia.",
            'booking' => $booking->fresh(),
        ];
    }
}
