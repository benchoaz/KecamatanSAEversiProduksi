<?php

namespace App\Jobs;

use App\Models\AiTrustedNumber;
use App\Models\FacilityBooking;
use App\Models\WaDecisionMessageLink;
use App\Services\ModuleSettingsService;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PhoneNormalizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SendFacilityBookingNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public int $bookingId,
        public string $eventType
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("facility_notif:{$this->bookingId}:{$this->eventType}"))->dontRelease(),
        ];
    }

    public function handle(): void
    {
        $booking = FacilityBooking::with(['facility', 'desa'])->find($this->bookingId);
        if (! $booking || ! $booking->facility) {
            return;
        }

        $profile = appProfile();
        $regionName = (string) ($profile?->full_region_name ?: 'Kecamatan');
        $publicUrl = rtrim((string) ($profile?->public_url ?: config('app.url')), '/');
        $driver = WhatsAppManager::driver();

        // 1. Kirim notifikasi ke pemohon (kecuali internal_block)
        if ($booking->booking_type === FacilityBooking::TYPE_PUBLIC && ! empty($booking->applicant_phone) && $booking->applicant_phone !== '0000000000') {
            $applicantMsg = $this->buildApplicantMessage($booking, $regionName, $publicUrl);
            if ($applicantMsg !== '') {
                try {
                    $driver->sendMessage($booking->applicant_phone, WhatsAppManager::formatForWhatsApp($applicantMsg));
                } catch (\Throwable $e) {
                    Log::warning('[FacilityNotif] Gagal kirim ke pemohon: '.$e->getMessage());
                }
            }
        }

        // 2. Untuk pengajuan baru (`submitted`), kirim Kartu Keputusan ke operator WA
        if ($this->eventType === 'submitted' && $booking->status === FacilityBooking::STATUS_PENDING) {
            $this->dispatchOperatorDecisionCards($booking, $regionName, $publicUrl, $driver);
        }
    }

    protected function buildApplicantMessage(FacilityBooking $booking, string $regionName, string $publicUrl): string
    {
        $facName = $booking->facility->name;
        $dateRange = $booking->start_at->timezone('Asia/Jakarta')->translatedFormat('l, d F Y H:i')
            .' s.d. '
            .$booking->end_at->timezone('Asia/Jakarta')->format('H:i').' WIB';
        $trackUrl = "{$publicUrl}/fasilitas/lacak?code={$booking->booking_code}";
        $verifyUrl = "{$publicUrl}/fasilitas/verifikasi/{$booking->uuid}";

        return match ($this->eventType) {
            'submitted' => "*PENGAJUAN PEMINJAMAN FASILITAS DITERIMA*\n"
                ."Yth. Bapak/Ibu {$booking->applicant_name},\n\n"
                ."Pengajuan pemakaian fasilitas di {$regionName} telah kami terima dan sedang menunggu verifikasi petugas:\n"
                ."• Kode Booking: *{$booking->booking_code}*\n"
                ."• Fasilitas: *{$facName}*\n"
                ."• Kegiatan: {$booking->event_title}\n"
                ."• Jadwal: {$dateRange}\n"
                ."• Status: *Menunggu Verifikasi*\n\n"
                ."Lacak status kapan saja di:\n{$trackUrl}",

            'approved' => "*IZIN PEMAKAIAN FASILITAS DISETUJUI*\n"
                ."Yth. Bapak/Ibu {$booking->applicant_name},\n\n"
                ."Pengajuan pemakaian fasilitas Anda di {$regionName} telah *DISETUJUI*:\n"
                ."• Kode Booking: *{$booking->booking_code}*\n"
                ."• Fasilitas: *{$facName}*\n"
                ."• Kegiatan: {$booking->event_title}\n"
                ."• Jadwal: {$dateRange}\n"
                .($booking->decision_note ? "• Catatan Petugas: {$booking->decision_note}\n" : '')
                ."\nUnduh Bukti Izin (PDF + QR) melalui halaman lacak:\n{$trackUrl}\n"
                ."Tautan verifikasi QR lapangan:\n{$verifyUrl}",

            'rejected' => "*PENGAJUAN PEMINJAMAN FASILITAS BELUM DAPAT DISETUJUI*\n"
                ."Yth. Bapak/Ibu {$booking->applicant_name},\n\n"
                ."Mohon maaf, pengajuan *{$booking->booking_code}* (*{$facName}* — {$dateRange}) belum dapat disetujui.\n"
                .'• Alasan: '.($booking->decision_note ?: 'Slot tidak tersedia / persyaratan belum lengkap.')."\n\n"
                ."Silakan cek jadwal lain yang masih kosong di:\n{$publicUrl}/fasilitas/{$booking->facility->slug}",

            'rescheduled' => "*PERUBAHAN JADWAL PEMINJAMAN FASILITAS*\n"
                ."Yth. Bapak/Ibu {$booking->applicant_name},\n\n"
                ."Jadwal pemakaian *{$booking->booking_code}* (*{$facName}*) telah disesuaikan:\n"
                ."• Jadwal Baru: *{$dateRange}*\n"
                .($booking->decision_note ? "• Catatan: {$booking->decision_note}\n" : '')
                ."\nCek detail di:\n{$trackUrl}",

            'cancelled' => "*PEMBATALAN PEMINJAMAN FASILITAS*\n"
                ."Yth. Bapak/Ibu {$booking->applicant_name},\n\n"
                ."Pengajuan *{$booking->booking_code}* (*{$facName}* — {$dateRange}) telah berstatus *DIBATALKAN*.\n"
                .'• Keterangan: '.($booking->decision_note ?: 'Dibatalkan.')."\n\n"
                ."Informasi jadwal lainnya: {$publicUrl}/fasilitas",

            'reminder_h1' => "*PENGINGAT H-1 PEMAKAIAN FASILITAS*\n"
                ."Yth. Bapak/Ibu {$booking->applicant_name},\n\n"
                ."Mengingatkan jadwal pemakaian fasilitas *BESOK* di {$regionName}:\n"
                ."• Kode Booking: *{$booking->booking_code}*\n"
                ."• Fasilitas: *{$facName}*\n"
                ."• Kegiatan: {$booking->event_title}\n"
                ."• Jadwal: {$dateRange}\n\n"
                ."Mohon hadir tepat waktu, menjaga kebersihan, dan menyiapkan Bukti Izin QR:\n{$verifyUrl}",

            default => '',
        };
    }

    protected function dispatchOperatorDecisionCards(FacilityBooking $booking, string $regionName, string $publicUrl, object $driver): void
    {
        $targets = [];

        // 1. Ambil nomor petugas aktif dari AiTrustedNumber ber-scope pelayanan_capil / camat
        if (Schema::hasTable('ai_trusted_numbers')) {
            $trustedList = AiTrustedNumber::where('is_active', true)->where('on_duty', true)->get();
            foreach ($trustedList as $t) {
                if (
                    $t->role === AiTrustedNumber::ROLE_SUPER_ADMIN
                    || $t->hasScope(AiTrustedNumber::SCOPE_PELAYANAN_CAPIL)
                    || $t->hasScope(AiTrustedNumber::SCOPE_CAMAT)
                ) {
                    $targets[$t->phone_number] = $t->phone_number;
                }
            }
        }

        // 2. Gabungkan nomor tambahan dari module_settings `fasilitas.operator_wa_numbers`
        try {
            $extraNumbers = app(ModuleSettingsService::class)->get('fasilitas', 'operator_wa_numbers', []);
            if (is_array($extraNumbers)) {
                foreach ($extraNumbers as $num) {
                    $norm = PhoneNormalizer::toIndonesian((string) $num);
                    if ($norm !== '') {
                        $targets[$norm] = $norm;
                    }
                }
            }
        } catch (\Throwable) {
        }

        if ($targets === []) {
            return;
        }

        $dateRange = $booking->start_at->timezone('Asia/Jakarta')->translatedFormat('l, d M Y H:i')
            .'–'.$booking->end_at->timezone('Asia/Jakarta')->format('H:i').' WIB';
        $org = $booking->organization_name ?: ($booking->desa?->nama_desa ? 'Desa '.$booking->desa->nama_desa : 'Perorangan');
        $letterInfo = $booking->letter_file_path
            ? 'Terlampir (cek di Dashboard)'
            : ($booking->desa_id ? 'Bebas surat (Desa wilayah)' : 'Tidak ada lampiran');
        $adminUrl = "{$publicUrl}/kecamatan/fasilitas/bookings/{$booking->id}";

        $cardText = "*KARTU KEPUTUSAN — PEMINJAMAN FASILITAS*\n"
            ."• Kode: *{$booking->booking_code}*\n"
            ."• Fasilitas: *{$booking->facility->name}*\n"
            ."• Jadwal: {$dateRange}\n"
            ."• Kegiatan: {$booking->event_title}\n"
            ."• Pemohon: {$booking->applicant_name} ({$org})\n"
            ."• Surat: {$letterInfo}\n"
            ."• Detail Dashboard: {$adminUrl}\n\n"
            ."*Balas (Reply) kartu ini dengan:*\n"
            ."• *1* — Setujui pemakaian\n"
            ."• *2 <alasan>* — Tolak pemakaian\n"
            .'• *3* — Tunda / tinjau di Dashboard Web';

        $groupKey = "facility_booking:{$booking->id}";
        $formattedCard = WhatsAppManager::formatForWhatsApp($cardText);

        foreach ($targets as $phone) {
            try {
                $resp = $driver->sendMessage($phone, $formattedCard);
                $msgId = (string) ($resp['message_id'] ?? $resp['data']['message_id'] ?? $resp['results']['message_id'] ?? '');
                if ($msgId !== '' && Schema::hasTable('wa_decision_message_links')) {
                    WaDecisionMessageLink::create([
                        'wa_message_id' => $msgId,
                        'phone' => $phone,
                        'decision_group_key' => $groupKey,
                        'scope' => AiTrustedNumber::SCOPE_PELAYANAN_CAPIL,
                        'subject_type' => 'facility_booking',
                        'subject_id' => $booking->id,
                        'subject_uuid' => $booking->uuid,
                        'expires_at' => now()->addDays(7),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('[FacilityNotif] Gagal kirim kartu operator: '.$e->getMessage());
            }
        }
    }
}
