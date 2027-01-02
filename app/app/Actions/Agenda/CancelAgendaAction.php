<?php

namespace App\Actions\Agenda;

use App\Models\Agenda;
use App\Models\User;
use App\Services\Facility\AgendaFacilitySyncService;
use Illuminate\Support\Facades\Schema;

class CancelAgendaAction
{
    public function execute(Agenda $agenda, ?User $actor = null): Agenda
    {
        $agenda->update([
            'status' => Agenda::STATUS_CANCELLED,
            'blocks_facility_slot' => false,
            'updated_by' => $actor?->id,
        ]);

        // Lepaskan internal_block fasilitas bila ada (Tahap 2)
        if (
            $agenda->facility_booking_id
            && Schema::hasTable('facility_bookings')
            && class_exists(AgendaFacilitySyncService::class)
        ) {
            app(AgendaFacilitySyncService::class)
                ->releaseFromAgenda($agenda, $actor);
        }

        return $agenda->fresh();
    }
}
