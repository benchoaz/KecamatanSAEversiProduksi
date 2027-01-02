<?php

namespace App\Actions\Agenda;

use App\Models\Agenda;
use App\Models\Facility;
use App\Models\User;
use App\Services\Facility\AgendaFacilitySyncService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SaveAgendaAction
{
    /**
     * Create or update an Agenda and optionally synchronize facility internal_block (Stage 2).
     *
     * @param  array<string, mixed>  $data
     * @return array{success: bool, agenda?: Agenda, message?: string, conflicts?: array<int, mixed>}
     */
    public function execute(array $data, ?User $actor = null, ?Agenda $existing = null, bool $forceResolveConflicts = false): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        $slug = $existing?->slug ?: $this->uniqueSlug($title);

        $facilitySlug = ! empty($data['facility_slug']) ? trim((string) $data['facility_slug']) : null;
        $facilityId = ! empty($data['facility_id']) ? (int) $data['facility_id'] : null;

        if ($facilityId === null && $facilitySlug !== null && Schema::hasTable('facilities') && class_exists(Facility::class)) {
            $facilityId = Facility::where('slug', $facilitySlug)->value('id');
        } elseif ($facilitySlug === null && $facilityId !== null && Schema::hasTable('facilities') && class_exists(Facility::class)) {
            $facilitySlug = Facility::whereKey($facilityId)->value('slug');
        }

        $blocksSlot = (bool) ($data['blocks_facility_slot'] ?? false) && ($facilitySlug !== null || $facilityId !== null);

        $payload = [
            'title' => $title,
            'slug' => $slug,
            'category' => (string) ($data['category'] ?? Agenda::CATEGORY_KEGIATAN),
            'description' => isset($data['description']) ? trim((string) $data['description']) : ($existing?->description),
            'agenda_date' => $data['agenda_date'],
            'start_time' => $data['start_time'],
            'end_time' => ! empty($data['end_time']) ? $data['end_time'] : null,
            'location' => trim((string) ($data['location'] ?? '')),
            'organizer' => isset($data['organizer']) ? trim((string) $data['organizer']) : ($existing?->organizer),
            'is_public' => array_key_exists('is_public', $data) ? (bool) $data['is_public'] : ($existing?->is_public ?? true),
            'status' => (string) ($data['status'] ?? ($existing?->status ?? Agenda::STATUS_SCHEDULED)),
            'source_channel' => (string) ($data['source_channel'] ?? ($existing?->source_channel ?? Agenda::SOURCE_WEB)),
            'facility_slug' => $facilitySlug,
            'facility_id' => $facilityId,
            'blocks_facility_slot' => $blocksSlot,
            'updated_by' => $actor?->id,
        ];

        if ($existing) {
            $existing->update($payload);
            $agenda = $existing->fresh();
        } else {
            $payload['created_by'] = $actor?->id;
            $agenda = Agenda::create($payload);
        }

        // Hook ke Stage 2: sinkronisasi otomatis Agenda <-> Facility internal_block
        if (
            Schema::hasTable('facilities')
            && Schema::hasTable('facility_bookings')
            && class_exists(AgendaFacilitySyncService::class)
        ) {
            $syncResult = app(AgendaFacilitySyncService::class)
                ->syncFromAgenda($agenda, $actor, $forceResolveConflicts);

            if (! ($syncResult['success'] ?? true)) {
                // Jangan biarkan agenda menandai blocks_facility_slot=true bila sinkronisasi ditolak konflik
                $agenda->update(['blocks_facility_slot' => false]);

                return [
                    'success' => false,
                    'agenda' => $agenda->fresh(),
                    'message' => $syncResult['message'] ?? 'Bentrok dengan jadwal fasilitas yang sudah disetujui.',
                    'conflicts' => $syncResult['conflicts'] ?? [],
                ];
            }
        }

        return [
            'success' => true,
            'agenda' => $agenda->fresh(),
        ];
    }

    protected function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'agenda';
        $slug = $base.'-'.strtolower(Str::random(5));

        while (Agenda::where('slug', $slug)->exists()) {
            $slug = $base.'-'.strtolower(Str::random(6));
        }

        return $slug;
    }
}
