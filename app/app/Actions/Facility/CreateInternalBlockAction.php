<?php

namespace App\Actions\Facility;

use App\Jobs\SendFacilityBookingNotificationJob;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilityBookingLog;
use App\Models\User;
use App\Services\Facility\FacilityBookingCodeGenerator;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateInternalBlockAction
{
    public function __construct(
        protected FacilityScheduleService $scheduleService,
        protected FacilityBookingCodeGenerator $codeGenerator
    ) {}

    /**
     * Create an official internal/maintenance block on a facility (atomic with lockForUpdate).
     *
     * @return array{success: bool, message: string, booking?: FacilityBooking, conflicts?: array<int, array<string, string>>}
     */
    public function execute(
        Facility $facility,
        Carbon $startAt,
        Carbon $endAt,
        string $eventTitle,
        User $actor,
        ?string $note = null,
        bool $cancelAffectedApproved = false
    ): array {
        $result = DB::transaction(function () use ($facility, $startAt, $endAt, $eventTitle, $actor, $note, $cancelAffectedApproved) {
            $lockedFacility = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();

            $check = $this->scheduleService->checkSlotAvailability($lockedFacility, $startAt, $endAt, null, true);
            $affected = $check['hard_conflicts'];

            if ($affected->isNotEmpty() && ! $cancelAffectedApproved) {
                $conflicts = $affected->map(fn (FacilityBooking $b) => [
                    'booking_code' => $b->booking_code,
                    'event_title' => $b->event_title,
                    'time' => $b->start_at->format('d M H:i').'–'.$b->end_at->format('H:i').' WIB',
                ])->values()->all();

                return [
                    'success' => false,
                    'message' => 'Slot bertabrakan dengan '.count($conflicts).' jadwal disetujui. Centang konfirmasi pembatalan jadwal terdampak jika tetap ingin memblokir.',
                    'conflicts' => $conflicts,
                ];
            }

            $actorLabel = $actor->nama_lengkap ?? $actor->name ?? 'Operator';
            $cancelledIds = [];

            if ($affected->isNotEmpty() && $cancelAffectedApproved) {
                foreach ($affected as $b) {
                    $old = $b->status;
                    $b->update([
                        'status' => FacilityBooking::STATUS_CANCELLED,
                        'decided_by' => $actor->id,
                        'decided_at' => now(),
                        'decision_note' => 'Dibatalkan karena agenda kedinasan mendesak: '.$eventTitle.($note ? " ({$note})" : ''),
                    ]);
                    FacilityBookingLog::create([
                        'facility_booking_id' => $b->id,
                        'actor_user_id' => $actor->id,
                        'actor_label' => $actorLabel,
                        'action' => 'cancelled',
                        'from_status' => $old,
                        'to_status' => FacilityBooking::STATUS_CANCELLED,
                        'note' => "Terdampak blokir dinas: {$eventTitle}",
                        'created_at' => now(),
                    ]);
                    if ($b->booking_type === FacilityBooking::TYPE_PUBLIC) {
                        $cancelledIds[] = $b->id;
                    }
                }
            }

            $regionName = (string) (appProfile()?->full_region_name ?: 'Kecamatan');
            $block = FacilityBooking::create([
                'uuid' => (string) Str::uuid(),
                'booking_code' => $this->codeGenerator->generate($startAt),
                'facility_id' => $lockedFacility->id,
                'booking_type' => FacilityBooking::TYPE_INTERNAL_BLOCK,
                'source_channel' => FacilityBooking::SOURCE_WALK_IN,
                'status' => FacilityBooking::STATUS_APPROVED,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'effective_end_at' => $check['effective_end_at'],
                'applicant_type' => 'instansi',
                'applicant_name' => $actorLabel,
                'organization_name' => $regionName,
                'applicant_phone' => '0000000000',
                'event_title' => $eventTitle,
                'event_category' => 'Agenda Dinas',
                'is_public_activity' => true,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $note ?: 'Blokir jadwal dinas / pemeliharaan.',
            ]);

            FacilityBookingLog::create([
                'facility_booking_id' => $block->id,
                'actor_user_id' => $actor->id,
                'actor_label' => $actorLabel,
                'action' => 'blocked',
                'from_status' => null,
                'to_status' => FacilityBooking::STATUS_APPROVED,
                'note' => $note ?: $eventTitle,
                'created_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => "Blokir jadwal dinas {$block->booking_code} berhasil dibuat.",
                'booking' => $block,
                'cancelled_ids' => $cancelledIds,
            ];
        });

        if ($result['success']) {
            foreach ($result['cancelled_ids'] ?? [] as $cid) {
                SendFacilityBookingNotificationJob::dispatch((int) $cid, 'cancelled')->onQueue('whatsapp');
            }
        }
        unset($result['cancelled_ids']);

        return $result;
    }
}
