<?php

namespace App\Services\WhatsApp;

use App\Actions\Facility\CancelFacilityBookingAction;
use App\Actions\Facility\SubmitFacilityBookingAction;
use App\Contracts\WaBotFlowInterface;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\WhatsappSession;
use App\Services\Facility\FacilityScheduleService;
use App\Services\Wilayah\DesaMatcherService;
use App\Support\PhoneNormalizer;
use App\Support\WaMediaDownloader;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * End-to-End WhatsApp Bot Flow untuk Peminjaman Fasilitas (Aula/Pendopo Kantor & Lapangan):
 * 1. Cek jadwal & ketersediaan cepat (Zero-PII)
 * 2. Pengajuan penuh 6 langkah (termasuk upload foto/PDF surat permohonan via WaMediaDownloader)
 * 3. Lacak kode PJM-YYYYMMDD-XXXX & pembatalan mandiri terverifikasi nomor WA pengirim
 */
class FacilityBookingBotHandler implements WaBotFlowInterface
{
    public const STATE_FACILITY = 'FAC_BOOK_FACILITY';

    public const STATE_DATETIME = 'FAC_BOOK_DATETIME';

    public const STATE_IDENTITY = 'FAC_BOOK_IDENTITY';

    public const STATE_EVENT = 'FAC_BOOK_EVENT';

    public const STATE_LETTER = 'FAC_BOOK_LETTER';

    public const STATE_CONFIRM = 'FAC_BOOK_CONFIRM';

    public const STATE_CANCEL_CONFIRM = 'FAC_CANCEL_CONFIRM';

    public function __construct(
        protected FacilityScheduleService $scheduleService,
        protected SubmitFacilityBookingAction $submitAction,
        protected CancelFacilityBookingAction $cancelAction
    ) {}

    public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
    {
        if (! Schema::hasTable('facilities') || ! $this->scheduleService->isModuleActive()) {
            return null;
        }

        $trimmed = trim($message);
        $lower = mb_strtolower($trimmed);
        $session = WhatsappSession::where('phone', $phone)->first();

        $wizardStates = [
            self::STATE_FACILITY,
            self::STATE_DATETIME,
            self::STATE_IDENTITY,
            self::STATE_EVENT,
            self::STATE_LETTER,
            self::STATE_CONFIRM,
            self::STATE_CANCEL_CONFIRM,
        ];

        // 1. Continue active booking/cancel wizard
        if ($session && in_array($session->state, $wizardStates, true)) {
            return $this->handleActiveStep($phone, $trimmed, $mediaInput, $session);
        }

        if ($trimmed === '') {
            return null;
        }

        // 2. Self-cancel by booking code ("batal PJM-YYYYMMDD-XXXX")
        if (preg_match('/^(?:batal|batalkan|cancel)\s+(PJM-\d{8}-[A-Z0-9]{4,6})$/iu', $trimmed, $m)) {
            return $this->initiateSelfCancel($phone, strtoupper($m[1]), $session);
        }

        // 3. Track booking by code ("PJM-..." or "cek PJM-...")
        if (preg_match('/\b(PJM-\d{8}-[A-Z0-9]{4,6})\b/iu', $trimmed, $m)) {
            return $this->handleTrackingLookup($phone, strtoupper($m[1]));
        }

        // 4. Start full booking wizard ("pinjam pendopo", "pesan lapangan", "pinjam fasilitas", "booking aula")
        if (preg_match('/\b(pinjam|pesan|booking|ajukan|sewa)\b/u', $lower) && preg_match('/\b(fasilitas|aula|pendopo|lapangan)\b/u', $lower)) {
            return $this->startBookingWizard($phone, $lower, $session);
        }

        // 5. Fast deterministic Zero-PII schedule check ("jadwal pendopo besok", "lapangan kosong minggu ini?")
        if (
            preg_match('/\b(aula|pendopo|lapangan|fasilitas)\b/u', $lower)
            && preg_match('/\b(jadwal|kosong|dipakai|terpakai|tersedia|cek|penggunaan|peminjaman|bisa|hari\s+ini|besok|lusa|minggu)\b/u', $lower)
        ) {
            return [
                'success' => true,
                'intent' => 'facility_schedule_lookup',
                'reply' => $this->scheduleService->formatPublicScheduleReply($trimmed, 'whatsapp'),
                'state_update' => null,
            ];
        }

        return null;
    }

    protected function startBookingWizard(string $phone, string $lowerMessage, ?WhatsappSession $session): array
    {
        $facilities = Facility::bookable()->get();
        if ($facilities->isEmpty()) {
            return [
                'success' => true,
                'intent' => 'facility_none_available',
                'reply' => 'Mohon maaf Bapak/Ibu, saat ini belum ada fasilitas yang aktif untuk dipinjam.',
                'state_update' => null,
            ];
        }

        $session = $session ?? WhatsappSession::getOrCreate($phone);

        // Auto-select if user already named pendopo/aula or lapangan
        $preselected = null;
        if (preg_match('/\b(pendopo|aula)\b/u', $lowerMessage)) {
            $preselected = $facilities->first(fn (Facility $f) => str_contains(mb_strtolower($f->slug.' '.$f->name), 'pendopo') || str_contains(mb_strtolower($f->slug.' '.$f->name), 'aula'));
        } elseif (preg_match('/\blapangan\b/u', $lowerMessage)) {
            $preselected = $facilities->first(fn (Facility $f) => str_contains(mb_strtolower($f->slug.' '.$f->name), 'lapangan'));
        }

        if ($preselected) {
            $session->updateState(self::STATE_DATETIME, [
                'facility_id' => $preselected->id,
                'facility_name' => $preselected->name,
            ]);

            return [
                'success' => true,
                'intent' => 'facility_wizard_datetime',
                'reply' => "*PENGAJUAN PEMINJAMAN — {$preselected->name}*\n"
                    ."Jam operasional: {$preselected->operating_hours_label} | Minimal H-{$preselected->min_lead_days}\n"
                    ."Ketik *BATAL* kapan saja untuk berhenti.\n\n"
                    ."(Langkah 2/6) Kapan *Tanggal & Jam/Sesi* pemakaian?\n"
                    ."Contoh:\n• *15 Jan 2027 pagi* (08:00–12:00)\n• *2027-01-20 09.00-14.00*",
                'state_update' => self::STATE_DATETIME,
            ];
        }

        $lines = [
            '*PENGAJUAN PEMINJAMAN FASILITAS*',
            'Ketik *BATAL* kapan saja untuk berhenti.',
            '',
            '(Langkah 1/6) Silakan pilih fasilitas dengan membalas angkanya:',
        ];
        $map = [];
        foreach ($facilities->values() as $idx => $fac) {
            $num = $idx + 1;
            $map[$num] = $fac->id;
            $lines[] = "{$num}. *{$fac->name}* ({$fac->operating_hours_label}, min H-{$fac->min_lead_days})";
        }

        $session->updateState(self::STATE_FACILITY, ['facility_map' => $map]);

        return [
            'success' => true,
            'intent' => 'facility_wizard_start',
            'reply' => implode("\n", $lines),
            'state_update' => self::STATE_FACILITY,
        ];
    }

    protected function handleActiveStep(string $phone, string $message, ?string $mediaInput, WhatsappSession $session): array
    {
        $isConfirm = in_array($session->state, [self::STATE_CONFIRM, self::STATE_CANCEL_CONFIRM], true);
        if ($message !== '' && app(CancelIntentDetector::class)->isCancel($message, 'Wizard peminjaman fasilitas', ['allow_simple_no' => $isConfirm])) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'facility_wizard_cancelled',
                'reply' => "Pengajuan peminjaman fasilitas dibatalkan.\nKetik *MENU* untuk kembali ke layanan utama.",
                'state_update' => null,
            ];
        }

        $data = is_array($session->temp_data) ? $session->temp_data : [];

        if ($session->state === self::STATE_CANCEL_CONFIRM) {
            if (in_array(mb_strtolower($message), ['ya', 'ok', 'setuju', 'lanjut'], true)) {
                $booking = FacilityBooking::find((int) ($data['booking_id'] ?? 0));
                $session->clear();
                if (! $booking) {
                    return ['success' => false, 'intent' => 'facility_cancel_missing', 'reply' => 'Data booking tidak ditemukan.', 'state_update' => null];
                }
                $res = $this->cancelAction->execute($booking, 'Dibatalkan mandiri oleh pemohon melalui WhatsApp.', null, true);

                return ['success' => $res['success'], 'intent' => 'facility_self_cancelled', 'reply' => $res['message'], 'state_update' => null];
            }

            return [
                'success' => true,
                'intent' => 'facility_cancel_reminder',
                'reply' => 'Balas *YA* untuk membatalkan pengajuan tersebut, atau *BATAL* untuk tetap melanjutkan jadwal.',
                'state_update' => self::STATE_CANCEL_CONFIRM,
            ];
        }

        if ($session->state === self::STATE_FACILITY) {
            $map = $data['facility_map'] ?? [];
            $choice = (int) preg_replace('/[^0-9]/', '', $message);
            $facilityId = $map[$choice] ?? null;
            $facility = $facilityId ? Facility::bookable()->find($facilityId) : null;

            if (! $facility) {
                return [
                    'success' => false,
                    'intent' => 'facility_wizard_retry_choice',
                    'reply' => 'Pilihan tidak valid. Silakan balas dengan angka fasilitas yang tersedia (atau ketik *BATAL*).',
                    'state_update' => self::STATE_FACILITY,
                ];
            }

            $data['facility_id'] = $facility->id;
            $data['facility_name'] = $facility->name;
            $session->updateState(self::STATE_DATETIME, $data);

            return [
                'success' => true,
                'intent' => 'facility_wizard_datetime',
                'reply' => "Fasilitas dipilih: *{$facility->name}*\n\n(Langkah 2/6) Kapan *Tanggal & Jam/Sesi* pemakaian?\nContoh:\n• *15 Jan 2027 pagi* (08:00–12:00)\n• *2027-01-20 09.00-14.00*",
                'state_update' => self::STATE_DATETIME,
            ];
        }

        $facility = Facility::find((int) ($data['facility_id'] ?? 0));
        if (! $facility) {
            $session->clear();

            return ['success' => false, 'intent' => 'facility_wizard_lost', 'reply' => 'Sesi fasilitas berakhir. Silakan ketik *PINJAM FASILITAS* untuk memulai lagi.', 'state_update' => null];
        }

        if ($session->state === self::STATE_DATETIME) {
            $parsed = $this->parseDateAndSlot($message);
            if (! $parsed['valid']) {
                return [
                    'success' => false,
                    'intent' => 'facility_wizard_datetime_retry',
                    'reply' => $parsed['error'],
                    'state_update' => self::STATE_DATETIME,
                ];
            }

            $check = $this->scheduleService->checkSlotAvailability($facility, $parsed['start_at'], $parsed['end_at']);
            if ($check['hard_blocked']) {
                return [
                    'success' => false,
                    'intent' => 'facility_wizard_slot_blocked',
                    'reply' => "*Slot Belum Tersedia:*\n• ".implode("\n• ", $check['errors'])."\n\nSilakan kirim tanggal atau jam lain yang masih kosong (atau ketik *BATAL*).",
                    'state_update' => self::STATE_DATETIME,
                ];
            }

            $data['start_at'] = $parsed['start_at']->format('Y-m-d H:i:s');
            $data['end_at'] = $parsed['end_at']->format('Y-m-d H:i:s');
            $data['warnings'] = $check['warnings'];
            $session->updateState(self::STATE_IDENTITY, $data);

            $warnPrefix = ! empty($check['warnings'])
                ? "⚠️ *Catatan Antrean:* {$check['warnings'][0]}\n\n"
                : "✅ Slot *{$parsed['start_at']->translatedFormat('l, d M Y H:i')}–{$parsed['end_at']->format('H:i')} WIB* tersedia.\n\n";

            $regionName = (string) (appProfile()?->full_region_name ?: 'Kecamatan');

            $sampleDesa = appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju';

            return [
                'success' => true,
                'intent' => 'facility_wizard_identity',
                'reply' => $warnPrefix."(Langkah 3/6) Tulis *Nama Pemohon - Organisasi/Instansi (opsional) - Nama Desa*:\nContoh: *Budi Santoso - Karang Taruna - Desa {$sampleDesa}*\n(Jika perorangan cukup: *Budi Santoso - Desa {$sampleDesa}*)\n_Catatan: Pemohon dari desa wilayah {$regionName} tidak perlu surat izin pinjam._",
                'state_update' => self::STATE_IDENTITY,
            ];
        }

        if ($session->state === self::STATE_IDENTITY) {
            $parts = array_values(array_filter(array_map('trim', explode('-', $message))));
            if (count($parts) < 1 || mb_strlen($parts[0]) < 2) {
                return [
                    'success' => false,
                    'intent' => 'facility_wizard_identity_retry',
                    'reply' => 'Format belum lengkap. Contoh: *Budi Santoso - Karang Taruna - Desa '.(appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju').'*',
                    'state_update' => self::STATE_IDENTITY,
                ];
            }

            $data['applicant_name'] = mb_substr($parts[0], 0, 120);
            if (count($parts) >= 3) {
                $data['applicant_type'] = 'organisasi';
                $data['organization_name'] = mb_substr($parts[1], 0, 150);
                $desaRaw = $parts[2];
            } elseif (count($parts) === 2) {
                $data['applicant_type'] = 'perorangan';
                $data['organization_name'] = null;
                $desaRaw = $parts[1];
            } else {
                $data['applicant_type'] = 'perorangan';
                $data['organization_name'] = null;
                $desaRaw = '';
            }

            $data['desa_id'] = null;
            $data['outside_region_label'] = null;
            if ($desaRaw !== '') {
                $matched = app(DesaMatcherService::class)->match($desaRaw);
                if ($matched && ! empty($matched['desa']?->id)) {
                    $data['desa_id'] = (int) $matched['desa']->id;
                    $data['desa_label'] = (string) $matched['desa']->nama_desa;
                } else {
                    $data['outside_region_label'] = mb_substr($desaRaw, 0, 120);
                    $data['desa_label'] = $data['outside_region_label'];
                }
            }

            $session->updateState(self::STATE_EVENT, $data);

            return [
                'success' => true,
                'intent' => 'facility_wizard_event',
                'reply' => "(Langkah 4/6) Apa *Nama Kegiatan* dan *Estimasi Jumlah Peserta*?\nContoh: *Pengajian Akbar - 150 orang*",
                'state_update' => self::STATE_EVENT,
            ];
        }

        if ($session->state === self::STATE_EVENT) {
            $parts = array_values(array_filter(array_map('trim', explode('-', $message, 2))));
            $eventTitle = mb_substr($parts[0] ?? $message, 0, 180);
            $attendees = isset($parts[1]) ? (int) preg_replace('/[^0-9]/', '', $parts[1]) : null;
            if ($attendees !== null && $attendees <= 0) {
                $attendees = null;
            }

            $data['event_title'] = $eventTitle;
            $data['estimated_attendees'] = $attendees;

            $desaId = ! empty($data['desa_id']) ? (int) $data['desa_id'] : null;
            if ($facility->isLocalVillageApplicant($desaId)) {
                $data['letter_file_path'] = null;
                $session->updateState(self::STATE_CONFIRM, $data);

                return [
                    'success' => true,
                    'intent' => 'facility_wizard_confirm',
                    'reply' => $this->buildConfirmationSummary($facility, $data, true),
                    'state_update' => self::STATE_CONFIRM,
                ];
            }

            $session->updateState(self::STATE_LETTER, $data);

            $needsLetter = $facility->requiresLetterFor($desaId);
            $letterPrompt = $needsLetter
                ? '(Langkah 5/6) *WAJIB (Pemohon Luar Wilayah):* Silakan kirim *foto atau file PDF Surat Permohonan* langsung di chat ini (maks 3 MB).'
                : '(Langkah 5/6) *Opsional:* Kirim *foto/PDF Surat Permohonan* di chat ini, atau ketik *LEWATI* jika belum ada.';

            return [
                'success' => true,
                'intent' => 'facility_wizard_letter',
                'reply' => $letterPrompt,
                'state_update' => self::STATE_LETTER,
            ];
        }

        if ($session->state === self::STATE_LETTER) {
            $lower = mb_strtolower($message);
            $desaId = ! empty($data['desa_id']) ? (int) $data['desa_id'] : null;
            $needsLetter = $facility->requiresLetterFor($desaId);

            if ($mediaInput !== null && trim($mediaInput) !== '') {
                $savedPath = $this->storeIncomingWaLetter($mediaInput);
                if ($savedPath === null) {
                    return [
                        'success' => false,
                        'intent' => 'facility_wizard_letter_invalid',
                        'reply' => 'Berkas surat tidak valid atau melebihi 3 MB (hanya menerima PDF/JPG/PNG). Silakan kirim ulang.',
                        'state_update' => self::STATE_LETTER,
                    ];
                }
                $data['letter_file_path'] = $savedPath;
            } elseif (! $needsLetter && in_array($lower, ['lewati', 'skip', '-', 'tidak ada'], true)) {
                $data['letter_file_path'] = null;
            } else {
                return [
                    'success' => false,
                    'intent' => 'facility_wizard_letter_required',
                    'reply' => $needsLetter
                        ? "Untuk {$facility->name}, pemohon di luar wilayah desa wajib melampirkan surat permohonan. Silakan kirim foto/PDF surat (atau ketik *BATAL*)."
                        : 'Silakan kirim foto/PDF surat permohonan, atau ketik *LEWATI* untuk melanjutkan.',
                    'state_update' => self::STATE_LETTER,
                ];
            }

            $session->updateState(self::STATE_CONFIRM, $data);

            return [
                'success' => true,
                'intent' => 'facility_wizard_confirm',
                'reply' => $this->buildConfirmationSummary($facility, $data, false),
                'state_update' => self::STATE_CONFIRM,
            ];
        }

        // STATE_CONFIRM
        if (in_array(mb_strtolower($message), ['ya', 'ok', 'setuju', 'kirim'], true)) {
            $payload = [
                'start_at' => $data['start_at'],
                'end_at' => $data['end_at'],
                'applicant_type' => $data['applicant_type'] ?? 'perorangan',
                'applicant_name' => $data['applicant_name'] ?? 'Pemohon WA',
                'organization_name' => $data['organization_name'] ?? null,
                'applicant_phone' => $phone,
                'desa_id' => $data['desa_id'] ?? null,
                'outside_region_label' => $data['outside_region_label'] ?? null,
                'event_title' => $data['event_title'] ?? 'Kegiatan Masyarakat',
                'estimated_attendees' => $data['estimated_attendees'] ?? null,
                'letter_file_path' => $data['letter_file_path'] ?? null,
                'source_channel' => FacilityBooking::SOURCE_WHATSAPP,
            ];

            $res = $this->submitAction->execute($facility, $payload);
            $session->clear();

            if (! $res['success']) {
                return [
                    'success' => false,
                    'intent' => 'facility_wizard_submit_failed',
                    'reply' => "Maaf Bapak/Ibu, pengajuan belum dapat disimpan:\n• {$res['message']}",
                    'state_update' => null,
                ];
            }

            /** @var FacilityBooking $booking */
            $booking = $res['booking'];
            $pubUrl = rtrim((string) (appProfile()?->public_url ?: config('app.url')), '/');

            return [
                'success' => true,
                'intent' => 'facility_wizard_submitted',
                'reply' => "*PENGAJUAN BERHASIL DIKIRIM*\n"
                    ."• Kode Booking: *{$booking->booking_code}*\n"
                    ."• Status: *Menunggu Verifikasi Petugas*\n\n"
                    ."Petugas akan segera memverifikasi dan mengirim hasil melalui WhatsApp ini.\n"
                    ."Cek status kapan saja dengan mengetik *{$booking->booking_code}* atau buka:\n{$pubUrl}/fasilitas/lacak?code={$booking->booking_code}",
                'state_update' => null,
            ];
        }

        return [
            'success' => true,
            'intent' => 'facility_wizard_confirm_reminder',
            'reply' => 'Balas *YA* untuk mengirim pengajuan, atau *BATAL* untuk membatalkan.',
            'state_update' => self::STATE_CONFIRM,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function buildConfirmationSummary(Facility $facility, array $data, bool $exemptLocalVillage): string
    {
        $startLbl = Carbon::parse($data['start_at'], 'Asia/Jakarta')->translatedFormat('l, d F Y H:i');
        $endLbl = Carbon::parse($data['end_at'], 'Asia/Jakarta')->format('H:i');
        $desaName = (string) ($data['desa_label'] ?? '-');

        $letterStatus = ! empty($data['letter_file_path'])
            ? 'Terlampir'
            : ($exemptLocalVillage ? "Tidak diperlukan (Bebas surat — Desa {$desaName})" : 'Tidak ada');

        $prefix = $exemptLocalVillage
            ? "Pemohon dari *Desa {$desaName}* tidak memerlukan surat izin pinjam.\n\n"
            : '';

        return $prefix."*RINGKASAN PENGAJUAN (KONFIRMASI)*\n"
            ."• Fasilitas: *{$facility->name}*\n"
            ."• Jadwal: *{$startLbl}–{$endLbl} WIB*\n"
            ."• Pemohon: {$data['applicant_name']}".(! empty($data['organization_name']) ? " ({$data['organization_name']})" : '')."\n"
            ."• Wilayah: {$desaName}\n"
            ."• Kegiatan: *{$data['event_title']}*".(! empty($data['estimated_attendees']) ? " (±{$data['estimated_attendees']} peserta)" : '')."\n"
            ."• Surat Permohonan: {$letterStatus}\n\n"
            ."Dengan membalas *YA*, Anda menyetujui tata tertib kebersihan, ketertiban, dan kesiapan penjadwalan ulang bila ada agenda dinas darurat.\n\n"
            .'Balas *YA* untuk mengirim pengajuan, atau *BATAL* untuk membatalkan.';
    }

    protected function handleTrackingLookup(string $phone, string $code): array
    {
        $booking = FacilityBooking::with('facility')
            ->where('booking_code', $code)
            ->where('booking_type', FacilityBooking::TYPE_PUBLIC)
            ->first();

        if (! $booking) {
            return [
                'success' => false,
                'intent' => 'facility_track_not_found',
                'reply' => "Kode booking *{$code}* tidak ditemukan. Pastikan penulisan kode sudah benar.",
                'state_update' => null,
            ];
        }

        $senderNorm = PhoneNormalizer::toIndonesian($phone);
        $ownerNorm = PhoneNormalizer::toIndonesian($booking->applicant_phone);
        if ($senderNorm === '' || $senderNorm !== $ownerNorm) {
            $pubUrl = rtrim((string) (appProfile()?->public_url ?: config('app.url')), '/');

            return [
                'success' => false,
                'intent' => 'facility_track_phone_mismatch',
                'reply' => "Demi keamanan privasi (UU PDP), status kode *{$code}* hanya dapat dicek dari nomor WhatsApp pemohon terdaftar atau melalui halaman lacak resmi (dengan verifikasi 4 digit terakhir WA):\n{$pubUrl}/fasilitas/lacak?code={$code}",
                'state_update' => null,
            ];
        }

        $pubUrl = rtrim((string) (appProfile()?->public_url ?: config('app.url')), '/');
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
        if ($booking->status === FacilityBooking::STATUS_APPROVED) {
            $lines[] = "\nUnduh Bukti Izin PDF: {$pubUrl}/fasilitas/lacak?code={$booking->booking_code}";
            $lines[] = "Verifikasi QR: {$pubUrl}/fasilitas/verifikasi/{$booking->uuid}";
        }
        if (in_array($booking->status, [FacilityBooking::STATUS_PENDING, FacilityBooking::STATUS_APPROVED], true)) {
            $lines[] = "\nJika ingin membatalkan, ketik: *BATAL {$booking->booking_code}*";
        }

        return [
            'success' => true,
            'intent' => 'facility_track_found',
            'reply' => implode("\n", $lines),
            'state_update' => null,
        ];
    }

    protected function initiateSelfCancel(string $phone, string $code, ?WhatsappSession $session): array
    {
        $booking = FacilityBooking::with('facility')
            ->where('booking_code', $code)
            ->where('booking_type', FacilityBooking::TYPE_PUBLIC)
            ->first();

        if (! $booking) {
            return ['success' => false, 'intent' => 'facility_cancel_not_found', 'reply' => "Kode booking *{$code}* tidak ditemukan.", 'state_update' => null];
        }

        if (PhoneNormalizer::toIndonesian($phone) !== PhoneNormalizer::toIndonesian($booking->applicant_phone)) {
            return [
                'success' => false,
                'intent' => 'facility_cancel_unauthorized',
                'reply' => "Pembatalan kode *{$code}* hanya dapat dilakukan dari nomor WhatsApp pemohon yang terdaftar.",
                'state_update' => null,
            ];
        }

        $session = $session ?? WhatsappSession::getOrCreate($phone);
        $session->updateState(self::STATE_CANCEL_CONFIRM, ['booking_id' => $booking->id]);

        return [
            'success' => true,
            'intent' => 'facility_cancel_confirm',
            'reply' => "*KONFIRMASI PEMBATALAN ({$booking->booking_code})*\n• Fasilitas: ".($booking->facility?->name ?? '-')."\n• Kegiatan: {$booking->event_title}\n\nBalas *YA* untuk membatalkan pengajuan ini, atau *BATAL* untuk tetap mempertahankan jadwal.",
            'state_update' => self::STATE_CANCEL_CONFIRM,
        ];
    }

    /**
     * @return array{valid: bool, error?: string, start_at?: Carbon, end_at?: Carbon}
     */
    protected function parseDateAndSlot(string $input): array
    {
        $now = Carbon::now('Asia/Jakarta');
        $text = trim(preg_replace('/\s+/', ' ', $input) ?? '');
        $lower = mb_strtolower($text);

        $date = null;
        $timeText = $text;
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $text, $m)) {
            $date = Carbon::parse($m[1], 'Asia/Jakarta')->startOfDay();
            $timeText = trim(str_replace($m[0], '', $text));
        } elseif (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})\b/', $text, $m)) {
            $y = (int) $m[3];
            $date = Carbon::createFromDate($y < 100 ? $y + 2000 : $y, (int) $m[2], (int) $m[1], 'Asia/Jakarta')->startOfDay();
            $timeText = trim(str_replace($m[0], '', $text));
        } elseif (preg_match('/\b(\d{1,2})\s+(jan(?:uari)?|feb(?:ruari)?|mar(?:et)?|apr(?:il)?|mei|jun(?:i)?|jul(?:i)?|agu(?:stus)?|ags|sep(?:tember)?|okt(?:ober)?|nov(?:ember)?|des(?:ember)?)(?:\s+(\d{4}))?\b/iu', $text, $m)) {
            $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'ags' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'des' => 12];
            $mon = $months[mb_substr(mb_strtolower($m[2]), 0, 3)] ?? $now->month;
            $yr = ! empty($m[3]) ? (int) $m[3] : (int) $now->year;
            $date = Carbon::createFromDate($yr, $mon, (int) $m[1], 'Asia/Jakarta')->startOfDay();
            $timeText = trim(str_replace($m[0], '', $text));
        } elseif (str_contains($lower, 'lusa')) {
            $date = $now->copy()->addDays(2)->startOfDay();
            $timeText = trim((string) preg_replace('/\blusa\b/iu', '', $text));
        } elseif (str_contains($lower, 'besok')) {
            $date = $now->copy()->addDay()->startOfDay();
            $timeText = trim((string) preg_replace('/\bbesok\b/iu', '', $text));
        }

        if (! $date) {
            return [
                'valid' => false,
                'error' => 'Tanggal belum terbaca. Contoh: *15 Jan 2027 pagi* atau *2027-01-20 09.00-14.00*.',
            ];
        }

        $startTime = '08:00';
        $endTime = '12:00';
        if (preg_match('/\b(\d{1,2})(?:[:.](\d{2}))?\s*(?:-|–|s\/d|sd|sampai)\s*(\d{1,2})(?:[:.](\d{2}))?\b/u', $timeText, $tm)) {
            $startTime = sprintf('%02d:%02d', min(23, (int) $tm[1]), isset($tm[2]) && $tm[2] !== '' ? min(59, (int) $tm[2]) : 0);
            $endTime = sprintf('%02d:%02d', min(23, (int) $tm[3]), isset($tm[4]) && $tm[4] !== '' ? min(59, (int) $tm[4]) : 0);
        } elseif (str_contains($lower, 'seharian')) {
            $startTime = '08:00';
            $endTime = '17:00';
        } elseif (str_contains($lower, 'malam')) {
            $startTime = '18:30';
            $endTime = '21:00';
        } elseif (str_contains($lower, 'siang') || str_contains($lower, 'sore')) {
            $startTime = '13:00';
            $endTime = '17:00';
        }

        return [
            'valid' => true,
            'start_at' => Carbon::parse($date->toDateString().' '.$startTime, 'Asia/Jakarta'),
            'end_at' => Carbon::parse($date->toDateString().' '.$endTime, 'Asia/Jakarta'),
        ];
    }

    protected function storeIncomingWaLetter(string $mediaInput): ?string
    {
        try {
            $bytes = null;
            $ext = 'jpg';

            if (Storage::disk('public')->exists($mediaInput)) {
                $bytes = Storage::disk('public')->get($mediaInput);
                $ext = strtolower(pathinfo($mediaInput, PATHINFO_EXTENSION) ?: 'jpg');
            } elseif (is_file($mediaInput)) {
                $bytes = file_get_contents($mediaInput);
                $ext = strtolower(pathinfo($mediaInput, PATHINFO_EXTENSION) ?: 'jpg');
            } elseif (class_exists(WaMediaDownloader::class)) {
                $dl = app(WaMediaDownloader::class)->download($mediaInput);
                if (is_array($dl) && ! empty($dl['contents'])) {
                    $bytes = $dl['contents'];
                    $ext = strtolower((string) ($dl['extension'] ?? 'jpg'));
                }
            }

            if (! is_string($bytes) || $bytes === '' || strlen($bytes) > 3 * 1024 * 1024) {
                return null;
            }

            if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                $ext = str_starts_with($bytes, '%PDF') ? 'pdf' : 'jpg';
            }

            $path = 'facility_letters/'.Carbon::now('Asia/Jakarta')->format('Y/m').'/'.Str::uuid().'.'.$ext;
            Storage::disk('public')->put($path, $bytes);

            return $path;
        } catch (\Throwable) {
            return null;
        }
    }
}
