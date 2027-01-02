<?php

namespace App\Actions\Facility;

use App\Jobs\SendFacilityBookingNotificationJob;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilityBookingLog;
use App\Models\User;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RescheduleFacilityBookingAction
{
    public function __construct(
        protected FacilityScheduleService $scheduleService
    ) {}

    /**
     * @return array{success: bool, message: string, booking?: FacilityBooking}
     */
    public function execute(
        FacilityBooking $booking,
        Carbon $newStartAt,
        Carbon $newEndAt,
        User $actor,
        ?string $note = null
    ): array {
        $result = DB::transaction(function () use ($booking, $newStartAt, $newEndAt, $actor, $note) {
            $lockedFacility = Facility::whereKey($booking->facility_id)->lockForUpdate()->firstOrFail();
            $fresh = FacilityBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            $check = $this->scheduleService->checkSlotAvailability(
                $lockedFacility,
                $newStartAt,
                $newEndAt,
                $fresh->id,
                true
            );

            if ($check['hard_conflicts']->isNotEmpty()) {
                $first = $check['hard_conflicts']->first();

                return [
                    'success' => false,
                    'message' => "Jadwal baru bertabrakan dengan {$first->booking_code} ({$first->start_at->format('d M H:i')}–{$first->end_at->format('H:i')} WIB).",
                ];
            }

            $oldRange = $fresh->start_at->format('Y-m-d H:i').' s.d. '.$fresh->end_at->format('Y-m-d H:i');
            $newRange = $newStartAt->format('Y-m-d H:i').' s.d. '.$newEndAt->format('Y-m-d H:i');

            $fresh->update([
                'start_at' => $newStartAt,
                'end_at' => $newEndAt,
                'effective_end_at' => $check['effective_end_at'],
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $note ?: "Dijadwalkan ulang dari {$oldRange} ke {$newRange}.",
            ]);

            FacilityBookingLog::create([
                'facility_booking_id' => $fresh->id,
                'actor_user_id' => $actor->id,
                'actor_label' => $actor->nama_lengkap ?? $actor->name ?? $actor->username ?? 'Operator',
                'action' => 'rescheduled',
                'from_status' => $fresh->status,
                'to_status' => $fresh->status,
                'note' => $note ?: 'Penjadwalan ulang oleh operator.',
                'meta' => ['old_range' => $oldRange, 'new_range' => $newRange],
                'created_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => "Jadwal {$fresh->booking_code} berhasil diubah ke {$newRange}.",
                'booking' => $fresh->fresh(),
            ];
        });

        if ($result['success'] && isset($result['booking'])) {
            SendFacilityBookingNotificationJob::dispatch($result['booking']->id, 'rescheduled')->onQueue('whatsapp');
        }

        return $result;
    }
}
