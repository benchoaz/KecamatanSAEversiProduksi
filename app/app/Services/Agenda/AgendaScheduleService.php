<?php

namespace App\Services\Agenda;

use App\Models\Agenda;
use App\Models\Announcement;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AgendaScheduleService
{
    public const CACHE_LANDING_KEY = 'agenda_schedule:landing_v1';

    public const CACHE_AI_BLOCK_KEY = 'agenda_schedule:ai_block_v1';

    public static function clearCaches(): void
    {
        Cache::forget(self::CACHE_LANDING_KEY);
        Cache::forget(self::CACHE_AI_BLOCK_KEY);
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');
    }

    /**
     * Build unified payload for Landing Page (Tata Letak 1: Ringkas Bertumpuk) & merged ticker.
     *
     * @return array{
     *     announcements: Collection<int, Announcement>,
     *     top_announcements: Collection<int, Announcement>,
     *     extra_announcements_count: int,
     *     today_agendas: Collection<int, Agenda>,
     *     upcoming_agendas: Collection<int, Agenda>,
     *     panel_agendas: Collection<int, Agenda>,
     *     ticker_items: array<int, array{type: string, badge: string, text: string}>,
     *     today_label: string,
     *     facility_summary: array<int, array<string, mixed>>
     * }
     */
    public function getLandingInfoAndAgenda(): array
    {
        $now = Carbon::now('Asia/Jakarta');
        $todayStr = $now->toDateString();

        $announcements = Announcement::active()
            ->whereIn('target_type', ['public', 'service'])
            ->orderedByPriority()
            ->get()
            ->unique('id')
            ->values();

        $todayAgendas = collect();
        $upcomingAgendas = collect();

        if (Schema::hasTable('agendas')) {
            $todayAgendas = Agenda::public()
                ->activeSchedule()
                ->forDate($todayStr)
                ->ordered()
                ->get();

            $upcomingAgendas = Agenda::public()
                ->activeSchedule()
                ->whereDate('agenda_date', '>', $todayStr)
                ->whereDate('agenda_date', '<=', $now->copy()->addDays(7)->toDateString())
                ->ordered()
                ->limit(6)
                ->get();
        }

        // Panel kiri menampilkan hingga 3 agenda (prioritas hari ini, lalu dilengkapi mendatang)
        $panelAgendas = $todayAgendas->concat($upcomingAgendas)->take(3)->values();

        // Gabungkan sumber ticker (service + public + sorotan agenda hari ini) tanpa saling menimpa
        $tickerItems = [];
        foreach ($announcements->take(4) as $ann) {
            $p = strtolower((string) ($ann->priority ?? 'normal'));
            $badge = $p === 'urgent' ? 'DARURAT' : ($p === 'important' ? 'PENTING' : ($ann->target_type === 'service' ? 'LAYANAN' : 'INFO'));
            $tickerItems[] = [
                'type' => 'announcement',
                'badge' => $badge,
                'text' => $this->formatPlainSummary((string) $ann->title, (string) $ann->content, 160),
            ];
        }

        foreach ($todayAgendas->take(2) as $ag) {
            $tickerItems[] = [
                'type' => 'agenda',
                'badge' => 'AGENDA HARI INI',
                'text' => "{$ag->time_range_label} — {$ag->title} ({$ag->location})",
            ];
        }

        // Kesiapan Tahap 2: ringkasan ketersediaan fasilitas hari ini (Zero-PII)
        $facilitySummary = [];
        if (
            Schema::hasTable('facilities')
            && class_exists(FacilityScheduleService::class)
        ) {
            try {
                $facilitySummary = app(FacilityScheduleService::class)->getTodayFacilitySummary();
            } catch (\Throwable) {
                $facilitySummary = [];
            }
        }

        return [
            'announcements' => $announcements,
            'top_announcements' => $announcements->take(2)->values(),
            'extra_announcements_count' => max(0, $announcements->count() - 2),
            'today_agendas' => $todayAgendas,
            'upcoming_agendas' => $upcomingAgendas,
            'panel_agendas' => $panelAgendas,
            'ticker_items' => array_slice($tickerItems, 0, 5),
            'today_label' => $now->translatedFormat('l, d F Y'),
            'facility_summary' => $facilitySummary,
        ];
    }

    /**
     * Format raw announcement text (which may contain inline `*` bullets) into clean bullet array.
     *
     * @return array<int, string>
     */
    public function formatAnnouncementBullets(string $content): array
    {
        $clean = trim(str_replace(["\r\n", "\r"], "\n", $content));
        if ($clean === '') {
            return [];
        }

        // Split on newline or inline bullet `* ` / `• `
        if (preg_match('/(?:^|\s)\*\s+/', $clean)) {
            $parts = preg_split('/\s*\*\s+/', $clean) ?: [];
        } elseif (str_contains($clean, '•')) {
            $parts = preg_split('/\s*•\s*/u', $clean) ?: [];
        } else {
            $parts = preg_split('/\n+/', $clean) ?: [];
        }

        $items = [];
        foreach ($parts as $part) {
            $line = trim(preg_replace('/\s+/', ' ', ltrim((string) $part, "*-• \t")) ?? '');
            if ($line !== '') {
                $items[] = $line;
            }
        }

        return $items !== [] ? $items : [$clean];
    }

    /**
     * Clean word-safe excerpt for landing cards (no mid-word clipping, no raw `*`).
     */
    public function formatCardExcerpt(string $content, int $maxChars = 155): string
    {
        $bullets = $this->formatAnnouncementBullets($content);
        $joined = implode(' · ', $bullets);

        if (mb_strlen($joined) <= $maxChars) {
            return $joined;
        }

        $sliced = mb_substr($joined, 0, $maxChars);
        $lastSpace = mb_strrpos($sliced, ' ');
        if ($lastSpace !== false && $lastSpace > (int) ($maxChars * 0.6)) {
            $sliced = mb_substr($sliced, 0, $lastSpace);
        }

        return rtrim($sliced, ' ,.;:·-').'...';
    }

    public function formatPlainSummary(string $title, string $content, int $maxChars = 160): string
    {
        $excerpt = $this->formatCardExcerpt($content, $maxChars);
        $cleanTitle = trim($title);

        if ($cleanTitle === '' || str_starts_with(mb_strtolower($excerpt), mb_strtolower($cleanTitle))) {
            return $excerpt;
        }

        return Str::limit("{$cleanTitle}: {$excerpt}", $maxChars, '...');
    }

    /**
     * Build compact Zero-PII knowledge block injected into AiHandler for both WA & WebChat.
     */
    public function buildAiKnowledgeBlock(): string
    {
        return Cache::remember(self::CACHE_AI_BLOCK_KEY, 300, function (): string {
            $now = Carbon::now('Asia/Jakarta');
            $regionUpper = strtoupper((string) (appProfile()?->full_region_name ?: 'KECAMATAN'));
            $lines = [];

            $announcements = Announcement::active()
                ->whereIn('target_type', ['public', 'service'])
                ->orderedByPriority()
                ->limit(6)
                ->get();

            if ($announcements->isNotEmpty()) {
                $lines[] = "\nPENGUMUMAN & INFO LAYANAN RESMI AKTIF {$regionUpper}:";
                foreach ($announcements as $ann) {
                    $validUntil = $ann->end_date ? $ann->end_date->translatedFormat('d M Y') : '-';
                    $priority = strtoupper((string) ($ann->priority ?: 'normal'));
                    $cleanText = implode('; ', $this->formatAnnouncementBullets((string) $ann->content));
                    $lines[] = "- [{$priority} | s.d. {$validUntil}] {$ann->title}: {$cleanText}";
                }
            }

            if (Schema::hasTable('agendas')) {
                $agendas = Agenda::public()
                    ->activeSchedule()
                    ->upcoming(7)
                    ->ordered()
                    ->limit(10)
                    ->get();

                if ($agendas->isNotEmpty()) {
                    $lines[] = "\nAGENDA KEGIATAN RESMI {$regionUpper} (HARI INI S.D. 7 HARI KE DEPAN):";
                    foreach ($agendas as $ag) {
                        $dateLabel = $ag->agenda_date?->translatedFormat('l, d M Y') ?? '-';
                        $facNote = $ag->facility_badge_label ? " [Fasilitas: {$ag->facility_badge_label}]" : '';
                        $lines[] = "- [{$dateLabel} | {$ag->time_range_label}] {$ag->title} — Lokasi: {$ag->location}{$facNote}";
                    }
                } else {
                    $lines[] = "\nAGENDA KEGIATAN RESMI {$regionUpper}: Belum ada agenda publik terjadwal dalam 7 hari ke depan (per {$now->translatedFormat('d M Y')}).";
                }
            }

            return implode("\n", $lines);
        });
    }

    /**
     * Check if a citizen query is explicitly asking for Info Hari Ini / Agenda Kecamatan.
     */
    public function isPublicAgendaQuery(string $message): bool
    {
        $q = mb_strtolower(trim($message));
        if ($q === '' || str_starts_with($q, '#') || str_starts_with($q, '/')) {
            return false;
        }

        // Exclude facility-specific booking/check intents so Stage 2 FacilityBookingBotHandler handles them cleanly
        if (preg_match('/\b(pinjam|pesan|booking|sewa|ajukan)\b/u', $q) && preg_match('/\b(aula|pendopo|lapangan|fasilitas)\b/u', $q)) {
            return false;
        }

        return (bool) preg_match(
            '/\b(agenda|jadwal\s+(?:kegiatan|acara|kecamatan|camat|hari\s+ini|besok|minggu\s+ini)|info\s+hari\s+ini|pengumuman\s+(?:hari\s+ini|terbaru|resmi|kecamatan)|kegiatan\s+(?:hari\s+ini|besok|kecamatan|minggu\s+ini)|acara\s+(?:hari\s+ini|besok|di\s+kecamatan))\b/u',
            $q
        );
    }

    /**
     * Deterministic Zero-PII reply for WhatsApp Bot & WebChat (0 LLM tokens, always accurate).
     */
    public function getDeterministicPublicReply(string $query, string $channel = 'whatsapp'): string
    {
        $now = Carbon::now('Asia/Jakarta');
        $q = mb_strtolower(trim($query));
        $profile = appProfile();
        $regionName = (string) ($profile?->full_region_name ?: 'Kecamatan');
        $publicUrl = rtrim((string) ($profile?->public_url ?: config('app.url')), '/');

        $isTomorrow = str_contains($q, 'besok');
        $isWeek = (bool) preg_match('/\b(minggu\s+ini|pekan\s+ini|mendatang|semua)\b/u', $q);

        $announcements = Announcement::active()
            ->whereIn('target_type', ['public', 'service'])
            ->orderedByPriority()
            ->limit(3)
            ->get();

        $agendas = collect();
        $periodTitle = 'HARI INI ('.$now->translatedFormat('l, d F Y').')';

        if (Schema::hasTable('agendas')) {
            if ($isTomorrow) {
                $targetDate = $now->copy()->addDay();
                $periodTitle = 'BESOK ('.$targetDate->translatedFormat('l, d F Y').')';
                $agendas = Agenda::public()->activeSchedule()->forDate($targetDate)->ordered()->limit(8)->get();
            } elseif ($isWeek) {
                $periodTitle = '7 HARI KE DEPAN';
                $agendas = Agenda::public()->activeSchedule()->upcoming(7)->ordered()->limit(10)->get();
            } else {
                $agendas = Agenda::public()->activeSchedule()->forDate($now)->ordered()->limit(8)->get();
            }
        }

        $lines = ["*INFO & AGENDA {$regionName} — {$periodTitle}*"];

        if ($announcements->isNotEmpty() && ! $isTomorrow) {
            $lines[] = '';
            $lines[] = '*Pengumuman & Info Layanan Aktif:*';
            foreach ($announcements as $ann) {
                $valid = $ann->end_date ? ' (s.d. '.$ann->end_date->translatedFormat('d M Y').')' : '';
                $excerpt = $this->formatCardExcerpt((string) $ann->content, 130);
                $lines[] = "• *{$ann->title}*{$valid}: {$excerpt}";
            }
        }

        $lines[] = '';
        $lines[] = $isTomorrow ? '*Agenda Kegiatan Besok:*' : ($isWeek ? '*Agenda Kegiatan 7 Hari ke Depan:*' : '*Agenda Kegiatan Hari Ini:*');

        if ($agendas->isEmpty()) {
            $lines[] = '• Belum ada agenda kegiatan publik terjadwal pada periode ini.';

            if (! $isTomorrow && ! $isWeek && Schema::hasTable('agendas')) {
                $nextAgendas = Agenda::public()
                    ->activeSchedule()
                    ->whereDate('agenda_date', '>', $now->toDateString())
                    ->whereDate('agenda_date', '<=', $now->copy()->addDays(7)->toDateString())
                    ->ordered()
                    ->limit(3)
                    ->get();

                if ($nextAgendas->isNotEmpty()) {
                    $lines[] = '';
                    $lines[] = '*Agenda Mendatang Terdekat:*';
                    foreach ($nextAgendas as $ag) {
                        $dateLbl = $ag->agenda_date?->translatedFormat('D, d M Y') ?? '-';
                        $lines[] = "• {$dateLbl} ({$ag->time_range_label}) — *{$ag->title}* di {$ag->location}";
                    }
                }
            }
        } else {
            foreach ($agendas as $ag) {
                $datePrefix = $isWeek ? ($ag->agenda_date?->translatedFormat('D, d M').' · ') : '';
                $facSuffix = $ag->facility_badge_label ? " [{$ag->facility_badge_label}]" : '';
                $lines[] = "• {$datePrefix}{$ag->time_range_label} — *{$ag->title}* di {$ag->location}{$facSuffix}";
            }
        }

        // Lampirkan status fasilitas hari ini bila Tahap 2 sudah aktif
        if (
            ! $isTomorrow
            && Schema::hasTable('facilities')
            && class_exists(FacilityScheduleService::class)
        ) {
            try {
                $facSummary = app(FacilityScheduleService::class)->getTodayFacilitySummary();
                if (! empty($facSummary)) {
                    $lines[] = '';
                    $lines[] = '*Status Fasilitas Hari Ini:*';
                    foreach ($facSummary as $f) {
                        $lines[] = "• {$f['name']}: *{$f['status_label']}*".(! empty($f['detail_label']) ? " ({$f['detail_label']})" : '');
                    }
                    $lines[] = "Cek jadwal & ajukan pemakaian: {$publicUrl}/fasilitas";
                }
            } catch (\Throwable) {
            }
        }

        $lines[] = '';
        $lines[] = "Lihat info & jadwal lengkap: {$publicUrl}/info-agenda";
        if ($channel === 'whatsapp') {
            $lines[] = 'Ketik *MENU* untuk kembali ke layanan utama.';
        }

        return implode("\n", $lines);
    }
}
