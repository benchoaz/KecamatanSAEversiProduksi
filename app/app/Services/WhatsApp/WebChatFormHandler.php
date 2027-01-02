<?php

namespace App\Services\WhatsApp;

use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\PublicService;
use App\Services\ApplicationProfileService;
use App\Services\Facility\FacilityScheduleService;
use App\Services\Wilayah\DesaMatcherService;
use App\Traits\HasWhatsAppNotifications;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Brings ConversationalFormAssistant & CancelIntentDetector into Website Chat
 * while keeping official web forms (/umkm-rakyat/daftar, /ekonomi/daftar, /#pengaduan) prioritized.
 *
 * - Normal info / general questions pass through to AiHandler::handleWebChat (returns null).
 * - Direct citizen complaint reports in web chat are handled conversationally (multi-slot
 *   extraction, Q&A selingan, field revision, multilingual cancel/confirm, Zero-AI Guard for
 *   sensitive reports) and saved directly to public_services (source: web_chat), while still
 *   offering /#pengaduan for photo attachments.
 * - Natural UMKM / Jasa registration details written in web chat are smartly extracted and
 *   summarized, then directed straight to the prioritized official web forms.
 */
class WebChatFormHandler
{
    use HasWhatsAppNotifications;

    private const CACHE_TTL_MINUTES = 30;

    /**
     * Try to handle an incoming web chat message if a form session is active
     * or if the visitor explicitly submits structured/natural report or registration details.
     *
     * @return array{reply: string, intent: string, source_engine: string}|null
     */
    public function tryHandle(string $sessionId, string $message, ?string $ipHash = null): ?array
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return null;
        }

        $cacheKey = $this->sessionKey($sessionId);
        $state = Cache::get($cacheKey);

        // 1. Continue an active web-chat complaint session
        if (is_array($state) && ($state['flow'] ?? '') === 'complaint') {
            $moderation = app(ContentModerationGuard::class);
            $isBlocked = (($state['step'] ?? '') === 'ask_name')
                ? $moderation->isBlockedPublicListing($trimmed)
                : $moderation->isProfane($trimmed);
            if ($isBlocked) {
                return [
                    'reply' => $moderation->politeWarning(),
                    'intent' => 'web_complaint_moderated',
                    'source_engine' => 'web_conversational_form',
                ];
            }

            return $this->handleActiveComplaint($cacheKey, $state, $trimmed);
        }

        // 1b. Continue Anti-IDOR 4-digit WA verification challenge for Facility Booking tracking (PJM-...)
        if (is_array($state) && ($state['flow'] ?? '') === 'facility_track_verify') {
            return $this->handleFacilityTrackVerify($cacheKey, $state, $trimmed);
        }

        // 2. Do NOT hijack normal info/FAQ/question queries (keep web info & web forms prioritized)
        $lower = mb_strtolower($trimmed);
        $wordCount = count(preg_split('/\s+/u', $lower) ?: []);

        // 2-0a. Facility Booking Tracking Code Lookup (PJM-YYYYMMDD-XXXX -> wajib 4 digit WA anti-IDOR)
        if (Schema::hasTable('facility_bookings') && preg_match('/\b(PJM-\d{8}-[A-Z0-9]{4,6})\b/iu', $trimmed, $fm)) {
            return $this->initiateFacilityTrackVerify($cacheKey, strtoupper($fm[1]));
        }

        // 2-0b. Hybrid Facility Booking / Slot Check in WebChat -> real-time check + pre-fill redirect to /fasilitas/{slug}/ajukan
        if (Schema::hasTable('facilities') && $this->looksLikeFacilityBookingOrCheck($lower)) {
            return $this->handleHybridFacilityAssist($trimmed, $lower);
        }

        // 2-0. Live Pelayanan / Berkas Tracking Code Lookup right inside Web Chat (UU PDP masked)
        $statusHandler = app(StatusHandler::class);
        $trackingCode = $statusHandler->extractTrackingCode($trimmed);
        if (
            $trackingCode !== null
            && (
                preg_match('/^(?:#|LAPOR-)?[A-Za-z0-9\-]{6,36}$/', $trimmed)
                || preg_match('/\b(status|cek|lacak|berkas|pin|kode|layanan|pengajuan)\b/u', $lower)
            )
        ) {
            return $statusHandler->lookupForWebChat($trackingCode, $sessionId, $ipHash);
        }

        // 2a. Explicit complaint intent (even short/abbreviated like "sya mau mengadu", "sy mo lapor", "mw ngadu")
        if ($this->looksLikeExplicitShortComplaint($lower)) {
            return $this->startBlankComplaint($cacheKey);
        }

        if ($wordCount < 4) {
            return null;
        }

        // 2b. Detailed complaint report written naturally in web chat
        if ($this->looksLikeDirectComplaintEntry($lower, $wordCount)) {
            return $this->tryStartComplaint($cacheKey, $trimmed);
        }

        // 2b. Detailed UMKM / Jasa registration pitch written in web chat -> smart extract + direct to web form
        if ($this->looksLikeDetailedUmkmPitch($lower, $wordCount)) {
            if (app(ContentModerationGuard::class)->isBlockedPublicListing($trimmed)) {
                return [
                    'reply' => app(ContentModerationGuard::class)->politeWarning(),
                    'intent' => 'web_umkm_moderated',
                    'source_engine' => 'web_conversational_form',
                ];
            }

            return $this->tryAssistUmkmToWebForm($trimmed);
        }

        if ($this->looksLikeDetailedJasaPitch($lower, $wordCount)) {
            if (app(ContentModerationGuard::class)->isBlockedPublicListing($trimmed)) {
                return [
                    'reply' => app(ContentModerationGuard::class)->politeWarning(),
                    'intent' => 'web_jasa_moderated',
                    'source_engine' => 'web_conversational_form',
                ];
            }

            return $this->tryAssistJasaToWebForm($trimmed);
        }

        return null;
    }

    /**
     * Public entry point called by AiHandler::handleWebChat() when AI detects
     * a complaint intent in any regional language/dialect via [START_COMPLAINT].
     *
     * @return array{reply: string, intent: string, source_engine: string}
     */
    public function startComplaintFromAiBackup(string $sessionId, string $message): array
    {
        $cacheKey = $this->sessionKey($sessionId);
        $wordCount = count(preg_split('/\s+/u', trim($message)) ?: []);

        if ($wordCount >= 6) {
            $started = $this->tryStartComplaint($cacheKey, $message);
            if ($started !== null) {
                return $started;
            }
        }

        return $this->startBlankComplaint($cacheKey);
    }

    protected function sessionKey(string $sessionId): string
    {
        return 'web_chat_form:'.$sessionId;
    }

    protected function initiateFacilityTrackVerify(string $cacheKey, string $code): array
    {
        Cache::put($cacheKey, [
            'flow' => 'facility_track_verify',
            'booking_code' => $code,
        ], now()->addMinutes(5));

        return [
            'reply' => "*VERIFIKASI LACAK PEMINJAMAN FASILITAS ({$code})*\n\nDemi keamanan privasi (UU PDP), silakan ketik *4 digit terakhir Nomor WhatsApp* pemohon yang didaftarkan (contoh: *7890*).\n\n_(Ketik BATAL untuk keluar)_",
            'intent' => 'web_facility_track_challenge',
            'source_engine' => 'facility_local_db',
        ];
    }

    protected function handleFacilityTrackVerify(string $cacheKey, array $state, string $message): array
    {
        $lower = mb_strtolower(trim($message));
        if (in_array($lower, ['batal', 'cancel', 'keluar', '0'], true)) {
            Cache::forget($cacheKey);

            return [
                'reply' => 'Verifikasi lacak peminjaman fasilitas dibatalkan.',
                'intent' => 'web_facility_track_cancelled',
                'source_engine' => 'facility_local_db',
            ];
        }

        $code = (string) ($state['booking_code'] ?? '');
        $digits = preg_replace('/[^0-9]/', '', $message) ?? '';
        if (strlen($digits) !== 4) {
            return [
                'reply' => "Mohon masukkan tepat *4 digit angka terakhir* nomor WhatsApp pemohon untuk kode *{$code}* (atau ketik *BATAL*).",
                'intent' => 'web_facility_track_retry',
                'source_engine' => 'facility_local_db',
            ];
        }

        Cache::forget($cacheKey);
        $booking = FacilityBooking::with('facility')
            ->where('booking_code', $code)
            ->where('booking_type', FacilityBooking::TYPE_PUBLIC)
            ->first();

        if (! $booking || ! $booking->matchesLastFourPhone($digits)) {
            return [
                'reply' => "Kode booking *{$code}* atau 4 digit terakhir nomor WA tidak cocok. Silakan periksa kembali.",
                'intent' => 'web_facility_track_denied',
                'source_engine' => 'facility_local_db',
            ];
        }

        $url = $this->getPublicUrl();
        $range = $booking->start_at->timezone('Asia/Jakarta')->translatedFormat('l, d M Y H:i')
            .'–'.$booking->end_at->timezone('Asia/Jakarta')->format('H:i').' WIB';

        $lines = [
            "*STATUS PEMINJAMAN FASILITAS ({$booking->booking_code})*",
            '• Fasilitas: *'.($booking->facility?->name ?? '-').'*',
            "• Kegiatan: {$booking->event_title}",
            "• Jadwal: {$range}",
            "• Status: *{$booking->status_label}*",
        ];
        if ($booking->decision_note) {
            $lines[] = "• Catatan Petugas: {$booking->decision_note}";
        }
        $lines[] = "\nKelola atau unduh Bukti Izin PDF di:\n{$url}/fasilitas/lacak?code={$booking->booking_code}";

        return [
            'reply' => implode("\n", $lines),
            'intent' => 'web_facility_track_found',
            'source_engine' => 'facility_local_db',
        ];
    }

    protected function looksLikeFacilityBookingOrCheck(string $lower): bool
    {
        if (! preg_match('/\b(aula|pendopo|lapangan|fasilitas)\b/u', $lower)) {
            return false;
        }

        return (bool) preg_match('/\b(pinjam|pesan|booking|sewa|ajukan|jadwal|kosong|dipakai|terpakai|tersedia|cek|penggunaan)\b/u', $lower);
    }

    protected function handleHybridFacilityAssist(string $message, string $lower): array
    {
        $scheduleSvc = app(FacilityScheduleService::class);
        if (! $scheduleSvc->isModuleActive()) {
            return [
                'reply' => 'Layanan peminjaman fasilitas daring sedang dinonaktifkan sementara oleh admin.',
                'intent' => 'web_facility_disabled',
                'source_engine' => 'facility_local_db',
            ];
        }

        $isBookingIntent = (bool) preg_match('/\b(pinjam|pesan|booking|sewa|ajukan)\b/u', $lower);
        if (! $isBookingIntent) {
            return [
                'reply' => $scheduleSvc->formatPublicScheduleReply($message, 'website'),
                'intent' => 'web_facility_schedule_lookup',
                'source_engine' => 'facility_local_db',
            ];
        }

        $facilities = Facility::bookable()->get();
        $selected = null;
        if (preg_match('/\b(pendopo|aula)\b/u', $lower)) {
            $selected = $facilities->first(fn (Facility $f) => str_contains(mb_strtolower($f->slug.' '.$f->name), 'pendopo') || str_contains(mb_strtolower($f->slug.' '.$f->name), 'aula'));
        } elseif (preg_match('/\blapangan\b/u', $lower)) {
            $selected = $facilities->first(fn (Facility $f) => str_contains(mb_strtolower($f->slug.' '.$f->name), 'lapangan'));
        }
        $selected = $selected ?? $facilities->first();

        $url = $this->getPublicUrl();
        if (! $selected) {
            return [
                'reply' => "Saat ini belum ada fasilitas yang aktif untuk dipinjam.\nLihat informasi terbaru di {$url}/fasilitas",
                'intent' => 'web_facility_none',
                'source_engine' => 'facility_local_db',
            ];
        }

        // Parse optional date & session for real-time check + pre-fill URL
        $now = Carbon::now('Asia/Jakarta');
        $date = null;
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $message, $m)) {
            $date = Carbon::parse($m[1], 'Asia/Jakarta')->startOfDay();
        } elseif (preg_match('/\b(?:tgl|tanggal)?\s*(\d{1,2})\s+(jan(?:uari)?|feb(?:ruari)?|mar(?:et)?|apr(?:il)?|mei|jun(?:i)?|jul(?:i)?|agu(?:stus)?|ags|sep(?:tember)?|okt(?:ober)?|nov(?:ember)?|des(?:ember)?)(?:\s+(\d{4}))?\b/iu', $message, $m)) {
            $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'ags' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'des' => 12];
            $mon = $months[mb_substr(mb_strtolower($m[2]), 0, 3)] ?? $now->month;
            $yr = ! empty($m[3]) ? (int) $m[3] : (int) $now->year;
            $date = Carbon::createFromDate($yr, $mon, (int) $m[1], 'Asia/Jakarta')->startOfDay();
        } elseif (str_contains($lower, 'lusa')) {
            $date = $now->copy()->addDays(2)->startOfDay();
        } elseif (str_contains($lower, 'besok')) {
            $date = $now->copy()->addDay()->startOfDay();
        }

        $sesi = 'pagi';
        if (str_contains($lower, 'seharian')) {
            $sesi = 'seharian';
        } elseif (str_contains($lower, 'malam')) {
            $sesi = 'malam';
        } elseif (str_contains($lower, 'siang') || str_contains($lower, 'sore')) {
            $sesi = 'siang';
        }

        $preset = FacilityScheduleService::SESSION_PRESETS[$sesi];
        $queryParams = [];
        $slotStatusNote = '';

        if ($date !== null) {
            $startAt = Carbon::parse($date->toDateString().' '.$preset['start'], 'Asia/Jakarta');
            $endAt = Carbon::parse($date->toDateString().' '.$preset['end'], 'Asia/Jakarta');
            $check = $scheduleSvc->checkSlotAvailability($selected, $startAt, $endAt);
            $dateLabel = $date->translatedFormat('l, d F Y');

            if ($check['hard_blocked']) {
                return [
                    'reply' => "*SLOT BELUM TERSEDIA — {$selected->name}*\n"
                        ."Tanggal *{$dateLabel}* sesi *{$preset['label']}* belum dapat diajukan:\n"
                        .'• '.implode("\n• ", $check['errors'])."\n\n"
                        ."Silakan cek tanggal/jam lain yang masih kosong pada kalender resmi:\n{$url}/fasilitas/{$selected->slug}",
                    'intent' => 'web_facility_slot_blocked',
                    'source_engine' => 'facility_local_db',
                ];
            }

            $queryParams = ['tanggal' => $date->toDateString(), 'sesi' => $sesi];
            $slotStatusNote = "• Cek Slot *{$dateLabel}* ({$preset['label']}): *TERSEDIA*\n";
            if (! empty($check['warnings'])) {
                $slotStatusNote .= "• Catatan: {$check['warnings'][0]}\n";
            }
        }

        $applyUrl = "{$url}/fasilitas/{$selected->slug}/ajukan".($queryParams !== [] ? '?'.http_build_query($queryParams) : '');
        $letterReq = $selected->require_letter ? 'Wajib unggah surat permohonan (PDF/JPG/PNG maks 3 MB)' : 'Surat permohonan opsional';

        return [
            'reply' => "*PENGAJUAN PEMAKAIAN — {$selected->name}*\n"
                .$slotStatusNote
                ."• Jam Operasional: {$selected->operating_hours_label} (min. H-{$selected->min_lead_days})\n"
                ."• Persyaratan: {$letterReq}\n\n"
                ."Silakan lanjutkan pengisian formulir resmi (tanggal & sesi sudah kami siapkan otomatis) di:\n{$applyUrl}",
            'intent' => 'web_facility_hybrid_prefill',
            'source_engine' => 'facility_local_db',
        ];
    }

    protected function getPublicUrl(): string
    {
        return rtrim((string) app(ApplicationProfileService::class)->getPublicUrl(), '/');
    }

    protected function looksLikeExplicitShortComplaint(string $lower): bool
    {
        return (bool) preg_match(
            '/^(?:(?:saya|sy|sya|aku|ak|kulo|kaula)\s+)?(?:(?:mau|mo|mw|ingin|pengen|pingin|pgn|buat|bikin|ajukan|kirim|sampaikan)\s+)?(?:pengaduan|lapor|melapor|mengadu|ngadu|aduan)(?:\s+(?:warga|masyarakat|kecamatan|pak|bu|mas|mbak|min|dong|ya|nih|di\s+sini|langsung))*[\!\.\?]*$/u',
            trim($lower)
        );
    }

    protected function startBlankComplaint(string $cacheKey): array
    {
        $data = [
            'flow' => 'complaint',
            'step' => 'ask_name',
            'nama' => null,
            'is_anonim' => false,
            'desa_id' => null,
            'desa_label' => null,
            'uraian' => null,
            'whatsapp' => null,
            'is_sensitive' => false,
        ];

        Cache::put($cacheKey, $data, now()->addMinutes(self::CACHE_TTL_MINUTES));
        $url = $this->getPublicUrl();

        return [
            'reply' => "*LAYANAN PENGADUAN MASYARAKAT*\n\n".
                "Baik Bapak/Ibu, Anda dapat menyampaikan pengaduan melalui 2 cara:\n".
                "1. *Formulir Resmi Web* (disarankan jika ingin melampirkan foto bukti):\n{$url}/#pengaduan\n".
                "2. *Langsung di Chat Ini:* Cukup ketik *Nama Lengkap* Anda (atau ketik *ANONIM*), atau langsung ceritakan keluhan Anda beserta nama desanya.\n\n".
                '_(Ketik BATAL kapan saja untuk membatalkan)_',
            'intent' => 'web_complaint_initiate',
            'source_engine' => 'web_conversational_form',
        ];
    }

    protected function looksLikeDirectComplaintEntry(string $lower, int $wordCount): bool
    {
        // Exclude pure "how-to" questions ("cara lapor gimana?", "dimana form pengaduan?")
        if (preg_match('/\b(cara|bagaimana|gimana|dimana|link|tautan|alamat|syarat|nomor)\b/u', $lower) && str_contains($lower, '?')) {
            return false;
        }

        // Must express reporting intent + concrete context/issue
        return (bool) preg_match('/\b(lapor|melapor|mengadu|pengaduan|aduan)\b/u', $lower)
            && (
                $wordCount >= 6
                || (bool) preg_match('/\b(di\s+sini|langsung|rusak|mati|padam|banjir|sampah|bocor|jalan|lampu|saluran|jembatan|pungli|korupsi|bantuan|bansos)\b/u', $lower)
            );
    }

    protected function looksLikeDetailedUmkmPitch(string $lower, int $wordCount): bool
    {
        if ($wordCount < 6 || str_contains($lower, '?')) {
            return false;
        }

        return (bool) preg_match('/\b(promosi|daftar\s+umkm|iklan|titip\s+promosi|jualan|usaha)\b/u', $lower)
            && (bool) preg_match('/\b(desa|harga|rp\.?\s*\d+|\d+\s*(rb|ribu|k)|produk|warung|toko)\b/u', $lower);
    }

    protected function looksLikeDetailedJasaPitch(string $lower, int $wordCount): bool
    {
        if ($wordCount < 6 || str_contains($lower, '?')) {
            return false;
        }

        return (bool) preg_match('/\b(daftar\s+jasa|promosi\s+jasa|pasang\s+jasa|saya\s+tukang|jasa\s+servis|jasa\s+service)\b/u', $lower)
            && (bool) preg_match('/\b(desa|tarif|harga|rp\.?\s*\d+|\d+\s*(rb|ribu|k)|tukang|servis|service|ojek|sopir|pijat|laundry|jahit|montir|las)\b/u', $lower);
    }

    protected function tryStartComplaint(string $cacheKey, string $message): ?array
    {
        $classification = PublicService::classifyComplaintText($message);
        $data = [
            'flow' => 'complaint',
            'step' => 'collect',
            'nama' => null,
            'is_anonim' => false,
            'desa_id' => null,
            'desa_label' => null,
            'uraian' => null,
            'whatsapp' => null,
            'is_sensitive' => (bool) ($classification['is_sensitive'] ?? false),
        ];

        // Zero-AI Guard: if sensitive (corruption/pungli), do NOT call external AI
        if ($data['is_sensitive']) {
            $data['uraian'] = $message;
        } else {
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_COMPLAINT,
                'Pengaduan via Chat Website — tangkap data awal',
                $message,
                []
            );

            if ($ai === null || $ai['intent'] === 'QUESTION' || $ai['intent'] === 'CANCEL') {
                return null;
            }

            $ex = $ai['extracted'];
            if (! empty($ex['is_anonim'])) {
                $data['is_anonim'] = true;
                $data['nama'] = 'ANONIM';
            } elseif (! empty($ex['nama'])) {
                $data['nama'] = (string) $ex['nama'];
            }
            if (! empty($ex['desa'])) {
                $this->applyResolvedDesa($data, (string) $ex['desa']);
            }
            if (! empty($ex['uraian']) && mb_strlen((string) $ex['uraian']) >= 8) {
                $data['uraian'] = (string) $ex['uraian'];
            }
        }

        // Also extract phone number if visitor already included it
        if ($wa = $this->extractPhone($message)) {
            $data['whatsapp'] = $wa;
        }

        return $this->advanceComplaintState($cacheKey, $data, 'Baik Bapak/Ibu, laporan Anda sudah kami tangkap.');
    }

    protected function handleActiveComplaint(string $cacheKey, array $data, string $message): array
    {
        $detector = app(CancelIntentDetector::class);
        $isConfirmStep = ($data['step'] ?? '') === 'confirm';

        // 1. Multi-language cancel (Indonesian, Javanese, Madurese, English, typos)
        if ($detector->isCancel($message, 'Pengaduan via Chat Website ('.$data['step'].')', [
            'allow_simple_no' => $isConfirmStep,
            'skip_words' => ['lewati', 'skip', 'umum', 'tidak tahu', 'ga tau', 'gak tau', 'gk tau', 'tanpa wa'],
        ])) {
            Cache::forget($cacheKey);
            $url = $this->getPublicUrl();

            return [
                'reply' => "Baik Bapak/Ibu, pengisian pengaduan di chat dibatalkan.\n\nJika ingin melapor kapan saja (termasuk dengan lampiran foto), Anda juga dapat menggunakan formulir resmi di:\n{$url}/#pengaduan",
                'intent' => 'web_complaint_cancelled',
                'source_engine' => 'web_conversational_form',
            ];
        }

        // 2. Confirmation step
        if ($isConfirmStep) {
            if ($detector->isConfirm($message, 'Konfirmasi kirim pengaduan via Chat Website')) {
                return $this->finalizeWebComplaint($cacheKey, $data);
            }

            // Conversational AI for revisions or side questions at confirmation step (skipped if sensitive)
            if (empty($data['is_sensitive'])) {
                $ai = app(ConversationalFormAssistant::class)->analyze(
                    ConversationalFormAssistant::FLOW_COMPLAINT,
                    'Konfirmasi Pengaduan via Chat Website',
                    $message,
                    $this->toAssistantContext($data)
                );

                if ($ai !== null) {
                    if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                        Cache::forget($cacheKey);

                        return [
                            'reply' => 'Baik Bapak/Ibu, pengaduan dibatalkan dan belum dikirim ke petugas.',
                            'intent' => 'web_complaint_cancelled',
                            'source_engine' => 'web_conversational_form',
                        ];
                    }
                    if ($ai['intent'] === 'CONFIRM' && $ai['confidence'] >= 0.75) {
                        return $this->finalizeWebComplaint($cacheKey, $data);
                    }
                    if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                        return [
                            'reply' => $ai['reply_to_question']."\n\nBalas *YA* untuk mengirim pengaduan sekarang, atau *BATAL* untuk membatalkan.",
                            'intent' => 'web_complaint_qa',
                            'source_engine' => 'web_conversational_form',
                        ];
                    }
                    if ($ai['intent'] === 'REVISE' && ! empty($ai['extracted'])) {
                        $this->mergeExtractedComplaint($data, $ai['extracted']);
                        if ($wa = $this->extractPhone($message)) {
                            $data['whatsapp'] = $wa;
                        }
                        Cache::put($cacheKey, $data, now()->addMinutes(self::CACHE_TTL_MINUTES));

                        return $this->buildConfirmResponse($data, 'Data pengaduan sudah diperbarui.');
                    }
                }
            }

            // Check if visitor revised/provided WhatsApp number directly
            if ($wa = $this->extractPhone($message)) {
                $data['whatsapp'] = $wa;
                Cache::put($cacheKey, $data, now()->addMinutes(self::CACHE_TTL_MINUTES));

                return $this->buildConfirmResponse($data, 'Nomor WhatsApp sudah diperbarui.');
            }

            // Otherwise append as additional detail
            $data['uraian'] = trim((string) ($data['uraian'] ?? ''))."\n".$message;
            Cache::put($cacheKey, $data, now()->addMinutes(self::CACHE_TTL_MINUTES));

            return $this->buildConfirmResponse($data, 'Keterangan tambahan sudah ditambahkan.');
        }

        // 3. Collecting missing fields
        $step = (string) ($data['step'] ?? 'collect');
        $lower = mb_strtolower($message);

        if ($wa = $this->extractPhone($message)) {
            $data['whatsapp'] = $wa;
        }

        // Step-specific fast paths
        if ($step === 'ask_wa' && in_array($lower, ['lewati', 'skip', 'tidak ada', 'ga ada', 'gak ada', 'gk ada', 'tanpa wa', '-'], true)) {
            $data['whatsapp'] = '-';

            return $this->advanceComplaintState($cacheKey, $data);
        }

        if ($step === 'ask_desa' && (in_array($lower, ['lewati', 'skip', 'umum', 'lanjut umum', 'tidak tahu', 'tidak tau', 'ga tau', 'gak tau', 'gk tau', 'luar desa', '-'], true) || ($lower === 'lanjut' && ! empty($data['outside_desa_candidate'])))) {
            $data['desa_id'] = null;
            $data['desa_label'] = 'Umum / Kecamatan';
            unset($data['outside_desa_candidate'], $data['outside_desa_suggestions']);

            return $this->advanceComplaintState($cacheKey, $data);
        }

        if ($step === 'ask_name' && preg_match('/\b(anonim|anonymous|rahasia|tanpa\s+nama|jangan\s+sebut\s+nama)\b/u', $lower)) {
            $data['is_anonim'] = true;
            $data['nama'] = 'ANONIM';

            return $this->advanceComplaintState($cacheKey, $data);
        }

        // Use ConversationalFormAssistant for natural input / Q&A (Zero-AI Guard respected)
        $isSensitiveNow = ! empty($data['is_sensitive']) || ! empty(PublicService::classifyComplaintText($message)['is_sensitive']);
        if ($isSensitiveNow) {
            $data['is_sensitive'] = true;
        } else {
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_COMPLAINT,
                "Pengaduan via Chat Website ({$step})",
                $message,
                $this->toAssistantContext($data)
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    Cache::forget($cacheKey);

                    return [
                        'reply' => 'Baik Bapak/Ibu, pengaduan dibatalkan.',
                        'intent' => 'web_complaint_cancelled',
                        'source_engine' => 'web_conversational_form',
                    ];
                }
                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    return [
                        'reply' => $ai['reply_to_question']."\n\n".$this->promptForCurrentStep($data),
                        'intent' => 'web_complaint_qa',
                        'source_engine' => 'web_conversational_form',
                    ];
                }
                if (in_array($ai['intent'], ['PROVIDE_DATA', 'REVISE'], true) && ! empty($ai['extracted'])) {
                    $this->mergeExtractedComplaint($data, $ai['extracted']);
                }
            }
        }

        // Direct fallback assignment based on the asked step if AI didn't populate it
        if ($step === 'ask_name' && empty($data['nama'])) {
            $data['nama'] = Str::limit($message, 100, '');
        } elseif ($step === 'ask_desa' && empty($data['desa_label'])) {
            $this->applyResolvedDesa($data, $message);
        } elseif ($step === 'ask_uraian' && empty($data['uraian']) && mb_strlen($message) >= 8) {
            $data['uraian'] = $message;
        }

        return $this->advanceComplaintState($cacheKey, $data);
    }

    protected function advanceComplaintState(string $cacheKey, array $data, ?string $prefixNotice = null): array
    {
        if (empty($data['nama'])) {
            $data['step'] = 'ask_name';
        } elseif (empty($data['desa_label']) && ! empty($data['outside_desa_candidate'])) {
            $data['step'] = 'ask_desa';
            Cache::put($cacheKey, $data, now()->addMinutes(self::CACHE_TTL_MINUTES));
            $header = $prefixNotice ? "{$prefixNotice}\n\n" : '';

            return [
                'reply' => $header.app(DesaMatcherService::class)->buildOutsideVillageComplaintConfirmReply(
                    (string) $data['outside_desa_candidate'],
                    true,
                    (array) ($data['outside_desa_suggestions'] ?? [])
                ),
                'intent' => 'web_complaint_desa_outside',
                'source_engine' => 'web_conversational_form',
            ];
        } elseif (empty($data['desa_label'])) {
            $data['step'] = 'ask_desa';
        } elseif (empty($data['uraian'])) {
            $data['step'] = 'ask_uraian';
        } elseif (empty($data['whatsapp'])) {
            $data['step'] = 'ask_wa';
        } else {
            $data['step'] = 'confirm';
            Cache::put($cacheKey, $data, now()->addMinutes(self::CACHE_TTL_MINUTES));

            return $this->buildConfirmResponse($data, $prefixNotice);
        }

        Cache::put($cacheKey, $data, now()->addMinutes(self::CACHE_TTL_MINUTES));
        $header = $prefixNotice ? "{$prefixNotice}\n\n" : '';

        return [
            'reply' => $header.$this->promptForCurrentStep($data),
            'intent' => 'web_complaint_'.$data['step'],
            'source_engine' => 'web_conversational_form',
        ];
    }

    protected function promptForCurrentStep(array $data): string
    {
        $url = $this->getPublicUrl();

        return match ($data['step'] ?? 'ask_name') {
            'ask_name' => "Silakan ketik *Nama Lengkap* Anda (atau ketik *ANONIM* jika ingin identitas dirahasiakan).\n\n_Jika ingin melampirkan foto bukti, Anda juga dapat mengisi langsung melalui formulir resmi web di {$url}/#pengaduan (ketik BATAL untuk keluar)._",
            'ask_desa' => 'Kejadian/aduan ini berada di *Desa mana*? (contoh: '.implode(', ', array_map(fn ($d) => "*{$d}*", appProfile()->sampleDesaNames(2))).', atau ketik *LEWATI* jika umum/luar desa).',
            'ask_uraian' => 'Silakan tuliskan *isi pengaduan/laporan Anda* secara jelas agar petugas dapat segera menindaklanjuti.',
            'ask_wa' => 'Terakhir, silakan masukkan *nomor WhatsApp aktif* Anda (contoh: 0812xxxxxxxx) agar petugas dapat mengirim perkembangan & PIN lacak (atau ketik *LEWATI* jika tidak ingin mencantumkan).',
            default => 'Balas *YA* untuk mengirim pengaduan sekarang, atau *BATAL* untuk membatalkan.',
        };
    }

    protected function buildConfirmResponse(array $data, ?string $notice = null): array
    {
        $url = $this->getPublicUrl();
        $pelapor = ! empty($data['is_anonim']) ? 'ANONIM (Dirahasiakan)' : (string) ($data['nama'] ?? 'Warga');
        $desa = (string) ($data['desa_label'] ?? 'Umum / Kecamatan');
        $uraian = (string) ($data['uraian'] ?? '-');
        $wa = ($data['whatsapp'] ?? '-') === '-' ? 'Tidak dicantumkan' : (string) $data['whatsapp'];
        $header = $notice ? "{$notice}\n\n" : '';

        return [
            'reply' => $header.
                "*KONFIRMASI PENGADUAN (CHAT WEB)*\n\n".
                "• Pelapor: *{$pelapor}*\n".
                "• Lokasi: *{$desa}*\n".
                "• Isi Laporan: {$uraian}\n".
                "• WhatsApp: {$wa}\n\n".
                "Jika sudah sesuai, balas *YA* untuk mengirim sekarang. Jika ada yang ingin diubah, cukup ketik koreksinya (atau ketik *BATAL*).\n".
                "_Perlu melampirkan foto bukti? Gunakan formulir web resmi di {$url}/#pengaduan_",
            'intent' => 'web_complaint_confirm_prompt',
            'source_engine' => 'web_conversational_form',
        ];
    }

    protected function finalizeWebComplaint(string $cacheKey, array $data): array
    {
        $uraian = trim((string) ($data['uraian'] ?? ''));
        $classification = PublicService::classifyComplaintText($uraian);
        $isSensitive = ! empty($data['is_sensitive']) || ! empty($classification['is_sensitive']);

        $privacy = ! empty($data['is_anonim'])
            ? PublicService::PRIVACY_ANONIM
            : ($isSensitive ? PublicService::PRIVACY_RAHASIA : PublicService::PRIVACY_NORMAL);

        $desaId = $data['desa_id'] ?? null;
        $desaLabel = (string) ($data['desa_label'] ?? 'Umum / Kecamatan');
        $fullUraian = ($desaId === null && $desaLabel !== 'Umum' && $desaLabel !== 'Umum / Kecamatan')
            ? "[Lokasi: {$desaLabel}] {$uraian}"
            : $uraian;

        $waRaw = (string) ($data['whatsapp'] ?? '');
        $waClean = ($waRaw !== '' && $waRaw !== '-') ? $waRaw : null;

        $service = PublicService::create([
            'uuid' => (string) Str::uuid(),
            'nama_pemohon' => $privacy === PublicService::PRIVACY_ANONIM ? 'ANONIM' : (string) ($data['nama'] ?: 'Warga (Chat Web)'),
            'desa_id' => $desaId,
            'jenis_layanan' => 'Pengaduan Masyarakat (Chat Website)',
            'uraian' => $fullUraian,
            'whatsapp' => $waClean,
            'is_agreed' => true,
            'status' => PublicService::STATUS_MENUNGGU,
            'category' => PublicService::CATEGORY_PENGADUAN,
            'source' => 'web_chat',
            'privacy_type' => $privacy,
            'urgency' => $classification['urgency'] ?? PublicService::URGENCY_BIASA,
            'is_sensitive' => $isSensitive,
        ]);

        Cache::forget($cacheKey);

        try {
            $this->sendToOperator($service);
        } catch (\Throwable $e) {
            Log::warning('[WebChatFormHandler] Gagal kirim notifikasi operator: '.$e->getMessage());
        }

        $trackUrl = $this->getPublicUrl().'/layanan?q='.$service->tracking_code;

        if ($service->is_sensitive) {
            $reply = "*LAPORAN TERCATAT — JALUR RAHASIA PIMPINAN*\n\n".
                "Terima kasih Bapak/Ibu. Laporan Anda dicatat secara *RAHASIA* dan diteruskan langsung ke *Pimpinan Kecamatan*.\n\n".
                "• PIN Lacak: *{$service->tracking_code}*\n".
                "• Lokasi: {$desaLabel}\n\n".
                "Anda juga dapat melaporkan ke SP4N-LAPOR!: https://www.lapor.go.id\n".
                "Cek progres: {$trackUrl}";
        } else {
            $reply = "*PENGADUAN BERHASIL DICATAT*\n\n".
                "Terima kasih Bapak/Ibu, laporan Anda telah resmi masuk ke sistem kami.\n\n".
                "• PIN Lacak: *{$service->tracking_code}*\n".
                "• Lokasi: {$desaLabel}\n".
                "• Estimasi tindak lanjut awal: maksimal *2x24 jam*\n\n".
                "Simpan PIN di atas untuk memantau perkembangan di:\n{$trackUrl}";
        }

        return [
            'reply' => $reply,
            'intent' => 'web_complaint_recorded',
            'source_engine' => 'web_conversational_form',
        ];
    }

    /**
     * Smartly extract UMKM details from natural web chat pitch and direct visitor to the prioritized official web form.
     */
    protected function tryAssistUmkmToWebForm(string $message): ?array
    {
        $ai = app(ConversationalFormAssistant::class)->analyze(
            ConversationalFormAssistant::FLOW_UMKM,
            'Bantuan Pendaftaran Promosi UMKM via Chat Website',
            $message,
            []
        );

        if ($ai === null || $ai['intent'] !== 'PROVIDE_DATA' || count($ai['extracted']) < 2) {
            return null;
        }

        $ex = $ai['extracted'];
        $desaDisplay = null;
        if (! empty($ex['desa'])) {
            $matcher = app(DesaMatcherService::class);
            if ($matcher->hasKnownDesas()) {
                $match = $matcher->match((string) $ex['desa']);
                if (! $match['matched'] || $match['desa'] === null) {
                    return [
                        'reply' => $matcher->buildOutsideVillageRegistrationReply(
                            $match['cleaned_input'] ?: (string) $ex['desa'],
                            'Promosi UMKM',
                            'Nama Usaha - Nama Desa',
                            $match['suggested_names']
                        ),
                        'intent' => 'web_umkm_outside_village',
                        'source_engine' => 'web_conversational_form',
                    ];
                }
                $desaDisplay = $match['desa']->nama_desa;
            } else {
                $desaDisplay = (string) $ex['desa'];
            }
        }

        $url = $this->getPublicUrl().'/umkm-rakyat/daftar';
        $lines = ['Baik Bapak/Ibu, informasi usaha Anda sudah kami rangkum:'];
        if (! empty($ex['nama_usaha'])) {
            $lines[] = '• Usaha: *'.$ex['nama_usaha'].'*';
        }
        if ($desaDisplay !== null) {
            $lines[] = '• Desa: *Desa '.$desaDisplay.'*';
        }
        if (! empty($ex['nama_produk'])) {
            $lines[] = '• Produk: *'.$ex['nama_produk'].'*';
        }
        if (isset($ex['harga']) && (int) $ex['harga'] > 0) {
            $lines[] = '• Harga: *Rp '.number_format((int) $ex['harga'], 0, ',', '.').'*';
        }
        if (! empty($ex['deskripsi'])) {
            $lines[] = '• Keunggulan: '.$ex['deskripsi'];
        }
        $lines[] = '';
        $lines[] = 'Untuk melengkapi *foto produk* dan nomor WhatsApp (100% gratis), silakan lanjutkan melalui formulir resmi website kami berikut:';
        $lines[] = $url;

        return [
            'reply' => implode("\n", $lines),
            'intent' => 'web_umkm_form_assist',
            'source_engine' => 'web_conversational_form',
        ];
    }

    /**
     * Smartly extract Jasa details from natural web chat pitch and direct visitor to the prioritized official web form.
     */
    protected function tryAssistJasaToWebForm(string $message): ?array
    {
        $ai = app(ConversationalFormAssistant::class)->analyze(
            ConversationalFormAssistant::FLOW_JASA,
            'Bantuan Pendaftaran Jasa via Chat Website',
            $message,
            []
        );

        if ($ai === null || $ai['intent'] !== 'PROVIDE_DATA' || count($ai['extracted']) < 2) {
            return null;
        }

        $ex = $ai['extracted'];
        $desaDisplay = null;
        if (! empty($ex['service_area'])) {
            $matcher = app(DesaMatcherService::class);
            if ($matcher->hasKnownDesas()) {
                $match = $matcher->match((string) $ex['service_area']);
                if (! $match['matched'] || $match['desa'] === null) {
                    return [
                        'reply' => $matcher->buildOutsideVillageRegistrationReply(
                            $match['cleaned_input'] ?: (string) $ex['service_area'],
                            'Direktori Jasa & Tenaga Ahli',
                            'Nama Anda - Nama Desa',
                            $match['suggested_names']
                        ),
                        'intent' => 'web_jasa_outside_village',
                        'source_engine' => 'web_conversational_form',
                    ];
                }
                $desaDisplay = $match['desa']->nama_desa;
            } else {
                $desaDisplay = (string) $ex['service_area'];
            }
        }

        $url = $this->getPublicUrl().'/ekonomi/daftar';
        $lines = ['Baik Bapak/Ibu, informasi layanan jasa Anda sudah kami rangkum:'];
        if (! empty($ex['display_name'])) {
            $lines[] = '• Nama: *'.$ex['display_name'].'*';
        }
        if ($desaDisplay !== null) {
            $lines[] = '• Desa: *Desa '.$desaDisplay.'*';
        }
        if (! empty($ex['job_title'])) {
            $lines[] = '• Jenis Jasa: *'.$ex['job_title'].'*';
        }
        if (isset($ex['price']) && (int) $ex['price'] > 0) {
            $lines[] = '• Tarif: *Mulai Rp '.number_format((int) $ex['price'], 0, ',', '.').'*';
        }
        if (! empty($ex['short_description'])) {
            $lines[] = '• Keterangan: '.$ex['short_description'];
        }
        $lines[] = '';
        $lines[] = 'Untuk melengkapi verifikasi, persetujuan tampil publik (UU PDP), dan foto opsional, silakan lanjutkan melalui formulir resmi website berikut:';
        $lines[] = $url;

        return [
            'reply' => implode("\n", $lines),
            'intent' => 'web_jasa_form_assist',
            'source_engine' => 'web_conversational_form',
        ];
    }

    protected function mergeExtractedComplaint(array &$data, array $ex): void
    {
        if (! empty($ex['is_anonim'])) {
            $data['is_anonim'] = true;
            $data['nama'] = 'ANONIM';
        } elseif (! empty($ex['nama'])) {
            $data['is_anonim'] = false;
            $data['nama'] = (string) $ex['nama'];
        }
        if (! empty($ex['desa'])) {
            $this->applyResolvedDesa($data, (string) $ex['desa']);
        }
        if (! empty($ex['uraian']) && mb_strlen((string) $ex['uraian']) >= 8) {
            $data['uraian'] = (string) $ex['uraian'];
        }
    }

    protected function applyResolvedDesa(array &$data, string $rawDesa): void
    {
        $lower = mb_strtolower(trim($rawDesa));
        $skip = ['lewati', 'skip', '-', 'umum', 'lanjut umum', 'umum / kecamatan', 'tidak tahu', 'tidak tau', 'ga tau', 'gak tau', 'gk tau', 'luar desa', 'kecamatan'];
        if (in_array($lower, $skip, true) || ($lower === 'lanjut' && ! empty($data['outside_desa_candidate']))) {
            $data['desa_id'] = null;
            $data['desa_label'] = 'Umum / Kecamatan';
            unset($data['outside_desa_candidate'], $data['outside_desa_suggestions']);

            return;
        }

        $matcher = app(DesaMatcherService::class);
        $match = $matcher->match($rawDesa);
        if ($match['matched'] && $match['desa'] !== null) {
            $data['desa_id'] = $match['desa']->id;
            $data['desa_label'] = 'Desa '.$match['desa']->nama_desa;
            unset($data['outside_desa_candidate'], $data['outside_desa_suggestions']);
        } elseif ($matcher->hasKnownDesas()) {
            $data['desa_id'] = null;
            $data['desa_label'] = null;
            $data['outside_desa_candidate'] = Str::limit($match['cleaned_input'] ?: trim($rawDesa), 80, '');
            $data['outside_desa_suggestions'] = $match['suggested_names'];
        } else {
            $data['desa_id'] = null;
            $data['desa_label'] = Str::limit(trim($rawDesa), 80, '');
            unset($data['outside_desa_candidate'], $data['outside_desa_suggestions']);
        }
    }

    protected function extractPhone(string $text): ?string
    {
        if (preg_match('/(?:\+?62|0)8\d{7,12}\b/', str_replace(['-', ' '], '', $text), $m)) {
            $p = preg_replace('/[^0-9]/', '', $m[0]);
            if (str_starts_with($p, '0')) {
                $p = '62'.substr($p, 1);
            }

            return $p;
        }

        return null;
    }

    protected function toAssistantContext(array $data): array
    {
        return [
            'complaint_name' => $data['nama'] ?? null,
            'complaint_privacy' => ! empty($data['is_anonim']) ? 'anonim' : 'normal',
            'complaint_desa_label' => $data['desa_label'] ?? null,
            'complaint_uraian' => $data['uraian'] ?? null,
        ];
    }
}
