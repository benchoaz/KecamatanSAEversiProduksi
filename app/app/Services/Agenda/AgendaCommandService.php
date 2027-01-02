<?php

namespace App\Services\Agenda;

use App\Actions\Agenda\CancelAgendaAction;
use App\Actions\Agenda\SaveAgendaAction;
use App\Models\Agenda;
use App\Models\Facility;
use App\Models\User;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class AgendaCommandService
{
    public function __construct(
        protected SaveAgendaAction $saveAgendaAction,
        protected CancelAgendaAction $cancelAgendaAction
    ) {}

    /**
     * Format list of agendas for Admin/Operator via WhatsApp or WebChat Operator Mode.
     */
    public function formatAdminList(string $scope = 'upcoming'): string
    {
        if (! Schema::hasTable('agendas')) {
            return '*AGENDA KECAMATAN*'."\nTabel agenda belum tersedia.";
        }

        $now = Carbon::now('Asia/Jakarta');
        $cleanScope = mb_strtolower(trim($scope));

        $query = Agenda::query()->whereIn('status', [Agenda::STATUS_SCHEDULED, Agenda::STATUS_ONGOING]);

        if (in_array($cleanScope, ['hari ini', 'today', 'sekarang'], true)) {
            $title = 'AGENDA HARI INI ('.$now->translatedFormat('d M Y').')';
            $query->forDate($now);
        } elseif (in_array($cleanScope, ['besok', 'tomorrow'], true)) {
            $target = $now->copy()->addDay();
            $title = 'AGENDA BESOK ('.$target->translatedFormat('d M Y').')';
            $query->forDate($target);
        } else {
            $title = 'AGENDA AKTIF (HARI INI S.D. 14 HARI KE DEPAN)';
            $query->upcoming(14);
        }

        $items = $query->ordered()->limit(15)->get();

        $lines = ["*{$title}*"];
        if ($items->isEmpty()) {
            $lines[] = 'Belum ada agenda terjadwal pada periode ini.';
        } else {
            foreach ($items as $ag) {
                $dateLbl = $ag->agenda_date?->translatedFormat('D, d M') ?? '-';
                $vis = $ag->is_public ? 'Publik' : 'Internal';
                $fac = $ag->blocks_facility_slot && $ag->facility_badge_label ? " | Kunci: {$ag->facility_badge_label}" : '';
                $lines[] = "• *#AGD-{$ag->id}* [{$dateLbl} {$ag->time_range_label}] {$ag->title} — {$ag->location} ({$vis}{$fac})";
            }
        }

        $lines[] = '';
        $lines[] = 'Tambah cepat: *#agenda tambah besok 09.00-12.00 Rakor Kades di Pendopo*';
        $lines[] = 'Mode panduan: *#agenda tambah* | Batalkan: *#agenda batal <ID>*';

        return implode("\n", $lines);
    }

    /**
     * Deterministic smart parser for natural Indonesian agenda commands.
     * Example: "besok jam 09.00-12.00 Rapat Koordinasi Kades di Pendopo Kecamatan"
     *
     * @return array{valid: bool, error?: string, draft?: array<string, mixed>}
     */
    public function parseNaturalAgendaInput(string $rawText): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $rawText) ?? '');
        if (mb_strlen($text) < 4) {
            return [
                'valid' => false,
                'error' => 'Format terlalu singkat. Contoh: *#agenda tambah besok 09.00-12.00 Rakor Kades di Pendopo Kantor*',
            ];
        }

        $now = Carbon::now('Asia/Jakarta');
        $working = $text;

        // 1. Visibility flag (optional keyword: [internal] / internal)
        $isPublic = true;
        if (preg_match('/\b(internal|rahasia|khusus\s+pegawai)\b/iu', $working)) {
            $isPublic = false;
            $working = trim((string) preg_replace('/\b(internal|rahasia|khusus\s+pegawai)\b/iu', '', $working));
        }

        // 2. Parse Date
        $date = $now->copy()->startOfDay();
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $working, $m)) {
            $date = Carbon::parse($m[1], 'Asia/Jakarta')->startOfDay();
            $working = trim(str_replace($m[0], '', $working));
        } elseif (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})\b/', $working, $m)) {
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }
            try {
                $date = Carbon::createFromDate($year, (int) $m[2], (int) $m[1], 'Asia/Jakarta')->startOfDay();
            } catch (\Throwable) {
                return ['valid' => false, 'error' => 'Tanggal tidak valid. Gunakan format seperti *besok*, *15 Jan 2027*, atau *2027-01-15*.'];
            }
            $working = trim(str_replace($m[0], '', $working));
        } elseif (preg_match('/\b(?:tgl|tanggal)?\s*(\d{1,2})\s+(jan(?:uari)?|feb(?:ruari)?|mar(?:et)?|apr(?:il)?|mei|jun(?:i)?|jul(?:i)?|agu(?:stus)?|ags|sep(?:tember)?|okt(?:ober)?|nov(?:ember)?|des(?:ember)?)(?:\s+(\d{4}))?\b/iu', $working, $m)) {
            $monthMap = [
                'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'jun' => 6,
                'jul' => 7, 'agu' => 8, 'ags' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'des' => 12,
            ];
            $mKey = mb_substr(mb_strtolower($m[2]), 0, 3);
            $month = $monthMap[$mKey] ?? (int) $now->month;
            $year = ! empty($m[3]) ? (int) $m[3] : (int) $now->year;
            try {
                $date = Carbon::createFromDate($year, $month, (int) $m[1], 'Asia/Jakarta')->startOfDay();
                if (empty($m[3]) && $date->lt($now->copy()->startOfDay()->subDays(1))) {
                    $date->addYear();
                }
            } catch (\Throwable) {
                return ['valid' => false, 'error' => 'Tanggal yang dimasukkan tidak valid.'];
            }
            $working = trim(str_replace($m[0], '', $working));
        } elseif (preg_match('/\blusa\b/iu', $working, $m)) {
            $date = $now->copy()->addDays(2)->startOfDay();
            $working = trim(str_replace($m[0], '', $working));
        } elseif (preg_match('/\bbesok\b/iu', $working, $m)) {
            $date = $now->copy()->addDay()->startOfDay();
            $working = trim(str_replace($m[0], '', $working));
        } elseif (preg_match('/\bhari\s+ini\b/iu', $working, $m)) {
            $date = $now->copy()->startOfDay();
            $working = trim(str_replace($m[0], '', $working));
        }

        // 3. Parse Time Range (e.g. "jam 09.00-12.00", "08:30 s/d 11:00", "pukul 09.00")
        $startTime = '08:00';
        $endTime = null;
        if (preg_match('/\b(?:jam|pukul)?\s*(\d{1,2})(?:[:.](\d{2}))?\s*(?:-|–|s\/d|sd|sampai|hingga)\s*(\d{1,2})(?:[:.](\d{2}))?(?:\s*wib)?\b/iu', $working, $m)) {
            $sh = min(23, max(0, (int) $m[1]));
            $sm = isset($m[2]) && $m[2] !== '' ? min(59, max(0, (int) $m[2])) : 0;
            $eh = min(23, max(0, (int) $m[3]));
            $em = isset($m[4]) && $m[4] !== '' ? min(59, max(0, (int) $m[4])) : 0;
            $startTime = sprintf('%02d:%02d', $sh, $sm);
            $endTime = sprintf('%02d:%02d', $eh, $em);
            $working = trim(str_replace($m[0], '', $working));
        } elseif (preg_match('/\b(?:jam|pukul)\s*(\d{1,2})(?:[:.](\d{2}))?(?:\s*wib)?\b/iu', $working, $m)) {
            $sh = min(23, max(0, (int) $m[1]));
            $sm = isset($m[2]) && $m[2] !== '' ? min(59, max(0, (int) $m[2])) : 0;
            $startTime = sprintf('%02d:%02d', $sh, $sm);
            $working = trim(str_replace($m[0], '', $working));
        } elseif (preg_match('/\b(\d{1,2})[:.](\d{2})(?:\s*wib)?\b/iu', $working, $m)) {
            $sh = min(23, max(0, (int) $m[1]));
            $sm = min(59, max(0, (int) $m[2]));
            $startTime = sprintf('%02d:%02d', $sh, $sm);
            $working = trim(str_replace($m[0], '', $working));
        }

        if ($endTime !== null && $endTime <= $startTime) {
            return [
                'valid' => false,
                'error' => "Jam selesai ({$endTime}) harus lebih besar dari jam mulai ({$startTime}).",
            ];
        }

        // 4. Split Location via "di <lokasi>" or pipe "|"
        $location = (string) (appProfile()?->full_region_name ? 'Kantor '.appProfile()->full_region_name : 'Kantor Kecamatan');
        $title = trim($working, ' ,.;:-');

        if (str_contains($working, '|')) {
            $pipeParts = array_values(array_filter(array_map('trim', explode('|', $working))));
            $title = $pipeParts[0] ?? $title;
            if (! empty($pipeParts[1])) {
                $location = $pipeParts[1];
            }
        } elseif (preg_match('/^(.+?)\s+\bdi\s+(.+)$/iu', $working, $m)) {
            $title = trim($m[1], ' ,.;:-');
            $location = trim($m[2], ' ,.;:-');
        }

        if (mb_strlen($title) < 3) {
            return [
                'valid' => false,
                'error' => 'Judul kegiatan belum terbaca. Contoh: *#agenda tambah besok 09.00-12.00 Rakor Kades di Pendopo Kantor*',
            ];
        }

        // 5. Auto-detect category
        $lowerAll = mb_strtolower($title.' '.$location);
        $category = Agenda::CATEGORY_KEGIATAN;
        if (preg_match('/\b(rapat|rakor|musrenbang|briefing|evaluasi|koordinasi)\b/u', $lowerAll)) {
            $category = Agenda::CATEGORY_RAPAT;
        } elseif (preg_match('/\b(apel|upacara|senam)\b/u', $lowerAll)) {
            $category = Agenda::CATEGORY_APEL_UPACARA;
        } elseif (preg_match('/\b(sosialisasi|pelayanan|jemput\s+bola|perekaman|dukcapil|vaksin|posyandu)\b/u', $lowerAll)) {
            $category = Agenda::CATEGORY_PELAYANAN;
        } elseif (preg_match('/\b(kunjungan|monev|monitoring|sidak|peninjauan)\b/u', $lowerAll)) {
            $category = Agenda::CATEGORY_KUNJUNGAN;
        }

        // 6. Auto-detect facility reference (Aula/Pendopo or Lapangan)
        $facilitySlug = null;
        $facilityId = null;
        $blocksFacilitySlot = false;

        if (preg_match('/\b(pendopo|aula)\b/u', mb_strtolower($location))) {
            $facilitySlug = 'aula-pendopo-kantor';
            $blocksFacilitySlot = true;
        } elseif (preg_match('/\blapangan\b/u', mb_strtolower($location))) {
            $facilitySlug = 'lapangan-kecamatan';
            $blocksFacilitySlot = true;
        }

        if ($facilitySlug !== null && Schema::hasTable('facilities') && class_exists(Facility::class)) {
            $facilityId = Facility::where('slug', $facilitySlug)->value('id');
        }

        return [
            'valid' => true,
            'draft' => [
                'title' => mb_substr($title, 0, 180),
                'category' => $category,
                'agenda_date' => $date->toDateString(),
                'start_time' => $startTime,
                'end_time' => $endTime,
                'location' => mb_substr($location, 0, 180),
                'is_public' => $isPublic,
                'facility_slug' => $facilitySlug,
                'facility_id' => $facilityId,
                'blocks_facility_slot' => $blocksFacilitySlot,
            ],
        ];
    }

    /**
     * Check if a staged agenda draft collides with an approved citizen facility booking (Stage 2).
     *
     * @param  array<string, mixed>  $draft
     * @return array<int, array<string, string>>
     */
    public function detectFacilityConflicts(array $draft): array
    {
        if (
            empty($draft['blocks_facility_slot'])
            || empty($draft['facility_slug'])
            || ! Schema::hasTable('facilities')
            || ! Schema::hasTable('facility_bookings')
            || ! class_exists(FacilityScheduleService::class)
        ) {
            return [];
        }

        $facility = Facility::where('slug', $draft['facility_slug'])->first();
        if (! $facility) {
            return [];
        }

        $startAt = Carbon::parse($draft['agenda_date'].' '.$draft['start_time'], 'Asia/Jakarta');
        $endAt = ! empty($draft['end_time'])
            ? Carbon::parse($draft['agenda_date'].' '.$draft['end_time'], 'Asia/Jakarta')
            : $startAt->copy()->addHours(2);

        $check = app(FacilityScheduleService::class)
            ->checkSlotAvailability($facility, $startAt, $endAt);

        $conflicts = [];
        foreach ($check['hard_conflicts'] ?? [] as $booking) {
            $conflicts[] = [
                'booking_code' => (string) $booking->booking_code,
                'event_title' => (string) $booking->event_title,
                'time' => $booking->start_at->format('H:i').'–'.$booking->end_at->format('H:i').' WIB',
                'type' => (string) $booking->booking_type,
            ];
        }

        return $conflicts;
    }

    /**
     * Build structured Level-2 confirmation preview message with absolute date.
     *
     * @param  array<string, mixed>  $draft
     */
    public function formatConfirmationPreview(array $draft): string
    {
        $dateLabel = Carbon::parse($draft['agenda_date'], 'Asia/Jakarta')->translatedFormat('l, d F Y');
        $timeLabel = ! empty($draft['end_time'])
            ? "{$draft['start_time']}–{$draft['end_time']} WIB"
            : "{$draft['start_time']} WIB–Selesai";
        $visLabel = ! empty($draft['is_public']) ? 'Publik (tampil di Beranda, WA & WebChat)' : 'Internal Dashboard';
        $catLabel = Agenda::CATEGORIES[$draft['category'] ?? 'kegiatan'] ?? 'Kegiatan';

        $lines = [
            '*KONFIRMASI TAMBAH AGENDA (LEVEL 2)*',
            "• Judul: *{$draft['title']}*",
            "• Hari/Tanggal: *{$dateLabel}*",
            "• Waktu: *{$timeLabel}*",
            "• Lokasi: {$draft['location']}",
            "• Kategori: {$catLabel}",
            "• Visibilitas: {$visLabel}",
        ];

        if (! empty($draft['blocks_facility_slot']) && ! empty($draft['facility_slug'])) {
            $facName = $draft['facility_slug'] === 'lapangan-kecamatan' ? 'Lapangan Kecamatan' : 'Aula / Pendopo Kantor';
            $lines[] = "• Kunci Fasilitas: *Ya ({$facName})*";
        }

        $lines[] = '';
        $lines[] = 'Balas *YA* dalam 5 menit untuk menyimpan, atau *BATAL* untuk membatalkan.';

        return implode("\n", $lines);
    }

    /**
     * Format rejection warning when agenda collides with an approved citizen facility booking.
     *
     * @param  array<int, array<string, string>>  $conflicts
     */
    public function formatConflictRejection(array $draft, array $conflicts): string
    {
        $facName = ($draft['facility_slug'] ?? '') === 'lapangan-kecamatan' ? 'Lapangan Kecamatan' : 'Aula / Pendopo Kantor';
        $lines = [
            '*BENTROK JADWAL FASILITAS TERDETEKSI*',
            "Agenda *{$draft['title']}* tidak dapat mengunci *{$facName}* secara otomatis karena menabrak jadwal aktif berikut:",
        ];
        foreach ($conflicts as $c) {
            $lines[] = "• *{$c['booking_code']}* — {$c['event_title']} ({$c['time']})";
        }
        $lines[] = '';
        $lines[] = 'Demi menjaga kepastian jadwal warga, silakan selesaikan penjadwalan ulang/pembatalan resmi melalui Dashboard Kecamatan agar pemohon menerima notifikasi WA resmi.';

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{success: bool, message: string, agenda?: Agenda}
     */
    public function executeCreate(array $draft, ?User $actor, string $sourceChannel = Agenda::SOURCE_WHATSAPP): array
    {
        $conflicts = $this->detectFacilityConflicts($draft);
        if ($conflicts !== []) {
            return [
                'success' => false,
                'message' => $this->formatConflictRejection($draft, $conflicts),
            ];
        }

        $draft['source_channel'] = $sourceChannel;
        $result = $this->saveAgendaAction->execute($draft, $actor);

        if (! $result['success']) {
            return [
                'success' => false,
                'message' => (string) ($result['message'] ?? 'Gagal menyimpan agenda.'),
            ];
        }

        /** @var Agenda $agenda */
        $agenda = $result['agenda'];
        $dateLabel = $agenda->agenda_date?->translatedFormat('l, d F Y') ?? '-';
        $syncNote = $agenda->facility_booking_id
            ? "\n• Slot fasilitas otomatis dikunci (blokir dinas)."
            : '';

        return [
            'success' => true,
            'agenda' => $agenda,
            'message' => "Agenda *#AGD-{$agenda->id}* berhasil disimpan.\n• Judul: *{$agenda->title}*\n• Waktu: {$dateLabel}, {$agenda->time_range_label}\n• Lokasi: {$agenda->location}{$syncNote}",
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeCancel(int $agendaId, ?User $actor): array
    {
        $agenda = Agenda::find($agendaId);
        if (! $agenda) {
            return [
                'success' => false,
                'message' => "Agenda *#AGD-{$agendaId}* tidak ditemukan.",
            ];
        }

        if ($agenda->status === Agenda::STATUS_CANCELLED) {
            return [
                'success' => true,
                'message' => "Agenda *#AGD-{$agenda->id}* sudah berstatus dibatalkan sebelumnya.",
            ];
        }

        $this->cancelAgendaAction->execute($agenda, $actor);

        return [
            'success' => true,
            'message' => "Agenda *#AGD-{$agenda->id}* (\"{$agenda->title}\") berhasil *dibatalkan* dan dihapus dari tampilan publik.",
        ];
    }
}
