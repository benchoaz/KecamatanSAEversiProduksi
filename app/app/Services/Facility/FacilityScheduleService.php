<?php

namespace App\Services\Facility;

use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Services\ModuleSettingsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class FacilityScheduleService
{
    public const CACHE_TODAY_SUMMARY_KEY = 'facility_schedule:today_summary_v1';

    public const CACHE_AI_BLOCK_KEY = 'facility_schedule:ai_block_v1';

    /**
     * @var array<string, array{label: string, start: string, end: string}>
     */
    public const SESSION_PRESETS = [
        'pagi' => ['label' => 'Pagi (08:00–12:00)', 'start' => '08:00', 'end' => '12:00'],
        'siang' => ['label' => 'Siang (13:00–17:00)', 'start' => '13:00', 'end' => '17:00'],
        'malam' => ['label' => 'Malam (18:30–21:00)', 'start' => '18:30', 'end' => '21:00'],
        'seharian' => ['label' => 'Seharian (08:00–17:00)', 'start' => '08:00', 'end' => '17:00'],
    ];

    public static function clearCaches(): void
    {
        Cache::forget(self::CACHE_TODAY_SUMMARY_KEY);
        Cache::forget(self::CACHE_AI_BLOCK_KEY);
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');
    }

    public function isModuleActive(): bool
    {
        if (! Schema::hasTable('facilities')) {
            return false;
        }

        try {
            return (bool) app(ModuleSettingsService::class)->get('fasilitas', 'is_active', true);
        } catch (\Throwable) {
            return true;
        }
    }

    public function isStrictBlockPending(): bool
    {
        try {
            return (bool) app(ModuleSettingsService::class)->get('fasilitas', 'strict_block_pending', false);
        } catch (\Throwable) {
            return false;
        }
    }

    public function cancelCutoffHours(): int
    {
        try {
            return max(1, (int) app(ModuleSettingsService::class)->get('fasilitas', 'cancel_cutoff_hours', 24));
        } catch (\Throwable) {
            return 24;
        }
    }

    /**
     * Calculate effective end time including cleaning buffer.
     */
    public function calculateEffectiveEnd(Facility $facility, Carbon $endAt): Carbon
    {
        return $endAt->copy()->addMinutes(max(0, (int) $facility->buffer_minutes));
    }

    /**
     * Validate booking rules (operating hours, lead days, max advance, max duration) & check overlap.
     * Uses Carbon 3 safe integer math (`(int) diffInDays(..., true)`).
     *
     * @return array{
     *     available: bool,
     *     hard_blocked: bool,
     *     has_pending_warning: bool,
     *     errors: array<int, string>,
     *     warnings: array<int, string>,
     *     hard_conflicts: Collection<int, FacilityBooking>,
     *     pending_conflicts: Collection<int, FacilityBooking>,
     *     effective_end_at: Carbon
     * }
     */
    public function checkSlotAvailability(
        Facility $facility,
        Carbon $startAt,
        Carbon $endAt,
        ?int $excludeBookingId = null,
        bool $bypassLeadRules = false
    ): array {
        $errors = [];
        $warnings = [];
        $now = Carbon::now('Asia/Jakarta');

        if ($facility->status !== Facility::STATUS_AKTIF && ! $bypassLeadRules) {
            $errors[] = "Fasilitas {$facility->name} sedang berstatus {$facility->status_label} dan belum dapat diajukan.";
        }

        if ($endAt->lessThanOrEqualTo($startAt)) {
            $errors[] = 'Waktu selesai harus lebih besar dari waktu mulai.';
        }

        $effectiveEnd = $this->calculateEffectiveEnd($facility, $endAt);

        if (! $bypassLeadRules) {
            $startDay = $startAt->copy()->timezone('Asia/Jakarta')->startOfDay();
            $today = $now->copy()->startOfDay();

            if ($startAt->lessThan($now)) {
                $errors[] = 'Waktu pemakaian tidak boleh berada di masa lalu.';
            } else {
                $leadDays = $startDay->greaterThanOrEqualTo($today)
                    ? (int) $today->diffInDays($startDay, true)
                    : -1;

                if ($leadDays < (int) $facility->min_lead_days) {
                    $errors[] = "Pengajuan {$facility->name} minimal H-{$facility->min_lead_days} sebelum acara.";
                }

                if ($leadDays > (int) $facility->max_advance_days) {
                    $errors[] = "Pengajuan {$facility->name} maksimal {$facility->max_advance_days} hari ke depan.";
                }
            }

            $durationDays = (int) $startAt->copy()->startOfDay()->diffInDays($endAt->copy()->startOfDay(), true) + 1;
            if ($durationDays > max(1, (int) $facility->max_duration_days)) {
                $errors[] = "Durasi pemakaian {$facility->name} maksimal {$facility->max_duration_days} hari.";
            }

            $openTimeStr = substr((string) $facility->open_time, 0, 5);
            $closeTimeStr = substr((string) $facility->close_time, 0, 5);
            $startClock = $startAt->copy()->timezone('Asia/Jakarta')->format('H:i');
            $endClock = $endAt->copy()->timezone('Asia/Jakarta')->format('H:i');

            if ($startClock < $openTimeStr || $endClock > $closeTimeStr) {
                $errors[] = "Jam pemakaian harus dalam jam operasional {$facility->name} ({$openTimeStr}–{$closeTimeStr} WIB).";
            }
        }

        // Strict overlap condition: start_at < newEffectiveEnd AND effective_end_at > newStart
        $hardConflicts = FacilityBooking::query()
            ->where('facility_id', $facility->id)
            ->where('status', FacilityBooking::STATUS_APPROVED)
            ->where('start_at', '<', $effectiveEnd)
            ->where('effective_end_at', '>', $startAt)
            ->when($excludeBookingId !== null, fn ($q) => $q->where('id', '!=', $excludeBookingId))
            ->orderBy('start_at')
            ->get();

        $pendingConflicts = FacilityBooking::query()
            ->where('facility_id', $facility->id)
            ->where('status', FacilityBooking::STATUS_PENDING)
            ->where('start_at', '<', $effectiveEnd)
            ->where('effective_end_at', '>', $startAt)
            ->when($excludeBookingId !== null, fn ($q) => $q->where('id', '!=', $excludeBookingId))
            ->orderBy('start_at')
            ->get();

        if ($hardConflicts->isNotEmpty()) {
            $first = $hardConflicts->first();
            $range = $first->start_at->format('d M H:i').'–'.$first->end_at->format('H:i').' WIB';
            $errors[] = "Slot waktu bentrok dengan jadwal terjadwal ({$range}, termasuk jeda pembersihan {$facility->buffer_minutes} menit).";
        }

        $strictPending = $this->isStrictBlockPending();
        if ($pendingConflicts->isNotEmpty()) {
            if ($strictPending && ! $bypassLeadRules) {
                $errors[] = 'Slot waktu sedang dalam antrean pengajuan lain yang menunggu verifikasi.';
            } else {
                $warnings[] = "Terdapat {$pendingConflicts->count()} pengajuan lain yang masih menunggu verifikasi pada rentang waktu ini (antrean FIFO — keputusan akhir di operator).";
            }
        }

        $hardBlocked = $errors !== [];

        return [
            'available' => ! $hardBlocked,
            'hard_blocked' => $hardBlocked,
            'has_pending_warning' => $pendingConflicts->isNotEmpty(),
            'errors' => $errors,
            'warnings' => $warnings,
            'hard_conflicts' => $hardConflicts,
            'pending_conflicts' => $pendingConflicts,
            'effective_end_at' => $effectiveEnd,
        ];
    }

    /**
     * Monthly Zero-PII calendar payload for public portal & SPBE Open Data.
     *
     * @return array<string, mixed>
     */
    public function getPublicMonthCalendar(Facility $facility, int $year, int $month): array
    {
        $monthStart = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $bookings = FacilityBooking::query()
            ->where('facility_id', $facility->id)
            ->whereIn('status', [FacilityBooking::STATUS_APPROVED, FacilityBooking::STATUS_PENDING])
            ->where('start_at', '<=', $monthEnd)
            ->where('end_at', '>=', $monthStart)
            ->orderBy('start_at')
            ->get();

        $days = [];
        $cursor = $monthStart->copy();
        while ($cursor->lessThanOrEqualTo($monthEnd)) {
            $dateStr = $cursor->toDateString();
            $dayStart = $cursor->copy()->startOfDay();
            $dayEnd = $cursor->copy()->endOfDay();

            $dayBookings = $bookings->filter(
                fn (FacilityBooking $b) => $b->start_at->lessThanOrEqualTo($dayEnd) && $b->end_at->greaterThanOrEqualTo($dayStart)
            );

            $hasInternal = $dayBookings->contains(fn (FacilityBooking $b) => $b->booking_type === FacilityBooking::TYPE_INTERNAL_BLOCK && $b->status === FacilityBooking::STATUS_APPROVED);
            $hasApproved = $dayBookings->contains(fn (FacilityBooking $b) => $b->booking_type === FacilityBooking::TYPE_PUBLIC && $b->status === FacilityBooking::STATUS_APPROVED);
            $hasPending = $dayBookings->contains(fn (FacilityBooking $b) => $b->status === FacilityBooking::STATUS_PENDING);

            $state = 'available';
            if ($facility->status === Facility::STATUS_MAINTENANCE) {
                $state = 'maintenance';
            } elseif ($hasInternal) {
                $state = 'blocked';
            } elseif ($hasApproved) {
                $state = 'booked';
            } elseif ($hasPending) {
                $state = 'pending';
            }

            $days[$dateStr] = [
                'date' => $dateStr,
                'state' => $state,
                'slots' => $dayBookings->map(fn (FacilityBooking $b) => $b->toZeroPiiArray())->values()->all(),
            ];

            $cursor->addDay();
        }

        return [
            'facility' => [
                'id' => $facility->id,
                'name' => $facility->name,
                'slug' => $facility->slug,
                'status' => $facility->status,
                'operating_hours' => $facility->operating_hours_label,
                'buffer_minutes' => (int) $facility->buffer_minutes,
            ],
            'year' => $year,
            'month' => $month,
            'month_label' => $monthStart->translatedFormat('F Y'),
            'days' => $days,
        ];
    }

    /**
     * Compact Zero-PII today status summary for Homepage (Stage 1+2) & bots.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTodayFacilitySummary(): array
    {
        if (! $this->isModuleActive()) {
            return [];
        }

        return Cache::remember(self::CACHE_TODAY_SUMMARY_KEY, 180, function (): array {
            $now = Carbon::now('Asia/Jakarta');
            $dayStart = $now->copy()->startOfDay();
            $dayEnd = $now->copy()->endOfDay();

            $facilities = Facility::visiblePublic()->get();
            $out = [];

            foreach ($facilities as $facility) {
                if ($facility->status === Facility::STATUS_MAINTENANCE) {
                    $out[] = [
                        'name' => $facility->name,
                        'slug' => $facility->slug,
                        'is_busy_now' => true,
                        'status_label' => 'Perawatan',
                        'detail_label' => 'Sedang pemeliharaan',
                    ];

                    continue;
                }

                $todayApproved = FacilityBooking::query()
                    ->where('facility_id', $facility->id)
                    ->where('status', FacilityBooking::STATUS_APPROVED)
                    ->where('start_at', '<=', $dayEnd)
                    ->where('end_at', '>=', $dayStart)
                    ->orderBy('start_at')
                    ->get();

                if ($todayApproved->isEmpty()) {
                    $out[] = [
                        'name' => $facility->name,
                        'slug' => $facility->slug,
                        'is_busy_now' => false,
                        'status_label' => 'Tersedia',
                        'detail_label' => $facility->operating_hours_label,
                    ];
                } else {
                    $ranges = $todayApproved->map(fn (FacilityBooking $b) => $b->start_at->format('H:i').'–'.$b->end_at->format('H:i'))->implode(', ');
                    $out[] = [
                        'name' => $facility->name,
                        'slug' => $facility->slug,
                        'is_busy_now' => true,
                        'status_label' => 'Terpakai ('.$todayApproved->count().' jadwal)',
                        'detail_label' => $ranges.' WIB',
                    ];
                }
            }

            return $out;
        });
    }

    /**
     * Zero-PII knowledge block for AiHandler (7 days ahead).
     */
    public function buildAiKnowledgeBlock(): string
    {
        if (! $this->isModuleActive()) {
            return '';
        }

        return Cache::remember(self::CACHE_AI_BLOCK_KEY, 300, function (): string {
            $now = Carbon::now('Asia/Jakarta');
            $until = $now->copy()->addDays(7)->endOfDay();
            $pubUrl = rtrim((string) (appProfile()?->public_url ?: config('app.url')), '/');

            $facilities = Facility::visiblePublic()->get();
            if ($facilities->isEmpty()) {
                return '';
            }

            $regionName = (string) (appProfile()?->full_region_name ?: 'Kecamatan');
            $lines = ["\nFASILITAS PUBLIK & JADWAL PEMAKAIAN RESMI (7 HARI KE DEPAN — ZERO PII):"];
            foreach ($facilities as $fac) {
                $letterText = $fac->require_letter
                    ? "Bebas surat izin pinjam untuk pemohon desa wilayah {$regionName}; wajib surat permohonan untuk pemohon luar wilayah"
                    : 'Surat permohonan opsional';
                $lines[] = "- *{$fac->name}* ({$fac->operating_hours_label}, min H-{$fac->min_lead_days}, maks {$fac->max_duration_days} hari, {$letterText}) | URL: {$pubUrl}/fasilitas/{$fac->slug}";

                $bookings = FacilityBooking::query()
                    ->where('facility_id', $fac->id)
                    ->where('status', FacilityBooking::STATUS_APPROVED)
                    ->where('start_at', '<=', $until)
                    ->where('end_at', '>=', $now->copy()->startOfDay())
                    ->orderBy('start_at')
                    ->limit(8)
                    ->get();

                if ($bookings->isEmpty()) {
                    $lines[] = '  • 7 hari ke depan belum ada jadwal terpakai (tersedia untuk pengajuan).';
                } else {
                    foreach ($bookings as $b) {
                        $z = $b->toZeroPiiArray();
                        $dateLbl = Carbon::parse($z['date'], 'Asia/Jakarta')->translatedFormat('D, d M');
                        $lines[] = "  • Terpakai: {$dateLbl} {$z['start_time']}–{$z['end_time']} WIB — {$z['event_title']} ({$z['organization_label']}) [{$z['status_label']}]";
                    }
                }
            }

            $lines[] = "Portal lengkap cek jadwal & ajukan fasilitas: {$pubUrl}/fasilitas";

            return implode("\n", $lines);
        });
    }

    /**
     * Format deterministic Zero-PII schedule reply for WhatsApp & WebChat.
     */
    public function formatPublicScheduleReply(string $query, string $channel = 'whatsapp'): string
    {
        $now = Carbon::now('Asia/Jakarta');
        $q = mb_strtolower(trim($query));
        $pubUrl = rtrim((string) (appProfile()?->public_url ?: config('app.url')), '/');

        $facilities = Facility::visiblePublic()->get();
        if (preg_match('/\b(pendopo|aula)\b/u', $q)) {
            $filtered = $facilities->filter(fn (Facility $f) => str_contains(mb_strtolower($f->name.' '.$f->slug), 'pendopo') || str_contains(mb_strtolower($f->name.' '.$f->slug), 'aula'));
            if ($filtered->isNotEmpty()) {
                $facilities = $filtered;
            }
        } elseif (preg_match('/\blapangan\b/u', $q)) {
            $filtered = $facilities->filter(fn (Facility $f) => str_contains(mb_strtolower($f->name.' '.$f->slug), 'lapangan'));
            if ($filtered->isNotEmpty()) {
                $facilities = $filtered;
            }
        }

        $targetDate = null;
        if (str_contains($q, 'besok')) {
            $targetDate = $now->copy()->addDay();
        } elseif (str_contains($q, 'lusa')) {
            $targetDate = $now->copy()->addDays(2);
        } elseif (str_contains($q, 'hari ini')) {
            $targetDate = $now->copy();
        }

        $rangeStart = $targetDate ? $targetDate->copy()->startOfDay() : $now->copy()->startOfDay();
        $rangeEnd = $targetDate ? $targetDate->copy()->endOfDay() : $now->copy()->addDays(7)->endOfDay();
        $periodHeader = $targetDate
            ? strtoupper($targetDate->translatedFormat('l, d F Y'))
            : '7 HARI KE DEPAN';

        $lines = ["*JADWAL PENGGUNAAN FASILITAS — {$periodHeader}*"];

        foreach ($facilities as $fac) {
            $lines[] = '';
            $lines[] = "*{$fac->name}* ({$fac->operating_hours_label})";

            if ($fac->status === Facility::STATUS_MAINTENANCE) {
                $lines[] = '• Status: *Sedang dalam perawatan/renovasi* (sementara tidak menerima peminjaman).';

                continue;
            }

            $bookings = FacilityBooking::query()
                ->where('facility_id', $fac->id)
                ->where('status', FacilityBooking::STATUS_APPROVED)
                ->where('start_at', '<=', $rangeEnd)
                ->where('end_at', '>=', $rangeStart)
                ->orderBy('start_at')
                ->limit(10)
                ->get();

            if ($bookings->isEmpty()) {
                $lines[] = '• Status: *Tersedia* (belum ada jadwal terpakai pada periode ini).';
            } else {
                foreach ($bookings as $b) {
                    $z = $b->toZeroPiiArray();
                    $datePrefix = $targetDate ? '' : (Carbon::parse($z['date'], 'Asia/Jakarta')->translatedFormat('D, d M').' · ');
                    $lines[] = "• {$datePrefix}{$z['start_time']}–{$z['end_time']} WIB — {$z['event_title']} ({$z['organization_label']}) [{$z['status_label']}]";
                }
            }
        }

        $lines[] = '';
        if ($channel === 'whatsapp') {
            $lines[] = 'Ingin mengajukan pemakaian? Ketik *PINJAM FASILITAS* langsung di chat ini, atau buka:';
            $lines[] = "{$pubUrl}/fasilitas";
        } else {
            $lines[] = "Cek kalender lengkap & ajukan pemakaian di:\n{$pubUrl}/fasilitas";
        }

        return implode("\n", $lines);
    }
}
