<?php

namespace App\Actions\Facility;

use App\Jobs\SendFacilityBookingNotificationJob;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilityBookingLog;
use App\Models\User;
use App\Services\Facility\FacilityScheduleService;
use Illuminate\Support\Facades\DB;

class ApproveFacilityBookingAction
{
    public function __construct(
        protected FacilityScheduleService $scheduleService
    ) {}

    /**
     * Atomically approve a facility booking with pessimistic locking on `facilities` row.
     *
     * @return array{success: bool, message: string, booking?: FacilityBooking, rejected_conflicts?: int}
     */
    public function execute(
        FacilityBooking $booking,
        User $actor,
        ?string $note = null,
        bool $rejectConflictingPending = false
    ): array {
        $result = DB::transaction(function () use ($booking, $actor, $note, $rejectConflictingPending) {
            $lockedFacility = Facility::whereKey($booking->facility_id)->lockForUpdate()->firstOrFail();
            $fresh = FacilityBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status === FacilityBooking::STATUS_APPROVED) {
                return [
                    'success' => true,
                    'message' => "Pengajuan {$fresh->booking_code} sudah berstatus Disetujui.",
                    'booking' => $fresh,
                    'rejected_conflicts' => 0,
                ];
            }

            if (! in_array($fresh->status, [FacilityBooking::STATUS_PENDING], true)) {
                return [
                    'success' => false,
                    'message' => "Pengajuan {$fresh->booking_code} tidak dapat disetujui karena berstatus {$fresh->status_label}.",
                ];
            }

            $check = $this->scheduleService->checkSlotAvailability(
                $lockedFacility,
                $fresh->start_at,
                $fresh->end_at,
                $fresh->id,
                true
            );

            if ($check['hard_conflicts']->isNotEmpty()) {
                $first = $check['hard_conflicts']->first();

                return [
                    'success' => false,
                    'message' => "Persetujuan ditolak: slot waktu bertabrakan dengan {$first->booking_code} ({$first->start_at->format('d M H:i')}–{$first->end_at->format('H:i')} WIB).",
                ];
            }

            $oldStatus = $fresh->status;
            $fresh->update([
                'status' => FacilityBooking::STATUS_APPROVED,
                'effective_end_at' => $check['effective_end_at'],
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $note ?: 'Disetujui oleh operator kecamatan.',
            ]);

            $actorLabel = $actor->nama_lengkap ?? $actor->name ?? $actor->username ?? 'Operator';

            FacilityBookingLog::create([
                'facility_booking_id' => $fresh->id,
                'actor_user_id' => $actor->id,
                'actor_label' => $actorLabel,
                'action' => 'approved',
                'from_status' => $oldStatus,
                'to_status' => FacilityBooking::STATUS_APPROVED,
                'note' => $note ?: 'Disetujui oleh operator.',
                'created_at' => now(),
            ]);

            $rejectedIds = [];
            if ($rejectConflictingPending && $check['pending_conflicts']->isNotEmpty()) {
                foreach ($check['pending_conflicts'] as $conflict) {
                    $conflict->update([
                        'status' => FacilityBooking::STATUS_REJECTED,
                        'decided_by' => $actor->id,
                        'decided_at' => now(),
                        'decision_note' => "Slot waktu telah disetujui untuk kegiatan lain ({$fresh->booking_code}). Silakan pilih jadwal lain yang tersedia.",
                    ]);
                    FacilityBookingLog::create([
                        'facility_booking_id' => $conflict->id,
                        'actor_user_id' => $actor->id,
                        'actor_label' => $actorLabel,
                        'action' => 'rejected',
                        'from_status' => FacilityBooking::STATUS_PENDING,
                        'to_status' => FacilityBooking::STATUS_REJECTED,
                        'note' => "Otomatis ditolak karena bentrok dengan persetujuan {$fresh->booking_code}.",
                        'created_at' => now(),
                    ]);
                    $rejectedIds[] = $conflict->id;
                }
            }

            return [
                'success' => true,
                'message' => "Pengajuan {$fresh->booking_code} resmi disetujui.",
                'booking' => $fresh->fresh(),
                'rejected_conflicts' => count($rejectedIds),
                'rejected_ids' => $rejectedIds,
            ];
        });

        if ($result['success'] && isset($result['booking'])) {
            SendFacilityBookingNotificationJob::dispatch($result['booking']->id, 'approved')->onQueue('whatsapp');
            foreach ($result['rejected_ids'] ?? [] as $rejId) {
                SendFacilityBookingNotificationJob::dispatch((int) $rejId, 'rejected')->onQueue('whatsapp');
            }
        }

        unset($result['rejected_ids']);

        return $result;
    }
}
