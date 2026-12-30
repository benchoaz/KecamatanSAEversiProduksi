<?php

namespace App\Console\Commands;

use App\Models\AiTrustedNumber;
use App\Models\ComplaintDisposition;
use App\Models\PublicService;
use App\Models\WaComplaintMessageLink;
use App\Services\WhatsApp\WhatsAppManager;
use App\Services\WhatsApp\WorkingHoursGuard;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessComplaintSla extends Command
{
    protected $signature = 'app:process-complaint-sla {--morning-recap : Kirim rekap pagi pengaduan terbuka ke operator}';

    protected $description = 'Proses pengingat SLA 3 tingkat (Darurat/Tinggi/Normal), eskalasi pimpinan, dan rekap pagi pengaduan';

    public function handle(): int
    {
        if ($this->option('morning-recap')) {
            return $this->sendMorningRecap();
        }

        $now = Carbon::now('Asia/Jakarta');
        $inWorkingHours = ! app(WorkingHoursGuard::class)->isQuietHours($now);

        $openComplaints = PublicService::with('desa')
            ->where('category', PublicService::CATEGORY_PENGADUAN)
            ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
            ->orderBy('created_at')
            ->get();

        if ($openComplaints->isEmpty()) {
            $this->info('Tidak ada pengaduan terbuka.');

            return self::SUCCESS;
        }

        $operatorPhones = $this->getComplaintOperatorPhones();
        $pimpinanPhones = $this->getPimpinanPhones();
        $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');

        $reminded = 0;
        $escalated = 0;
        $breached = 0;

        foreach ($openComplaints as $item) {
            $ageMinutes = $item->created_at ? (int) $item->created_at->diffInMinutes($now, true) : 0;
            $thresholds = $item->slaThresholdsMinutes();
            $isDarurat = ($item->urgency === PublicService::URGENCY_DARURAT);

            // Non-darurat hanya mengirim notifikasi di jam kerja (07.00 - 20.00 WIB)
            if (! $isDarurat && ! $inWorkingHours) {
                continue;
            }

            $detailUrl = "{$baseUrl}/kecamatan/pelayanan/pengaduan/{$item->id}";
            $desaLabel = $item->desa?->nama_desa ? "Desa {$item->desa->nama_desa}" : 'Umum';
            $urgencyLabel = strtoupper((string) ($item->urgency ?? 'normal'));

            // 1. BREACH (SLA Lewat)
            if ($item->sla_breached_at === null && $ageMinutes >= $thresholds['breach']) {
                $item->update(['sla_breached_at' => $now]);
                $breached++;

                $targets = $item->is_sensitive ? $pimpinanPhones : array_values(array_unique(array_merge($pimpinanPhones, $operatorPhones)));
                $msg = "*PERINGATAN SLA PENGADUAN LEWAT*\n\n".
                    "• ID: *LAPOR-{$item->tracking_code}* | Urgensi: *{$urgencyLabel}*\n".
                    "• Lokasi: {$desaLabel}\n".
                    "• Status: *{$item->status_label}*\n".
                    '• Usia aduan: *'.$this->formatAge($ageMinutes)."*\n\n".
                    "Mohon segera ditindaklanjuti:\n{$detailUrl}";

                $this->broadcast($targets, $msg, $item->id);

                continue;
            }

            // 2. ESKALASI PIMPINAN
            if ($item->sla_escalated_at === null && $ageMinutes >= $thresholds['escalate']) {
                $item->update(['sla_escalated_at' => $now]);
                $escalated++;

                $targets = $item->is_sensitive ? $pimpinanPhones : array_values(array_unique(array_merge($pimpinanPhones, $operatorPhones)));
                $msg = "*ESKALASI PENGADUAN KE PIMPINAN*\n\n".
                    "• ID: *LAPOR-{$item->tracking_code}* | Urgensi: *{$urgencyLabel}*\n".
                    "• Lokasi: {$desaLabel}\n".
                    "• Status: *{$item->status_label}*\n".
                    '• Belum tuntas sejak *'.$this->formatAge($ageMinutes)."* lalu.\n\n".
                    "Buka detail:\n{$detailUrl}";

                $this->broadcast($targets, $msg, $item->id);

                continue;
            }

            // 3. PENGINGAT OPERATOR (hanya untuk yang masih menunggu_verifikasi)
            if (
                $item->status === PublicService::STATUS_MENUNGGU
                && $item->sla_reminded_at === null
                && $ageMinutes >= $thresholds['remind']
            ) {
                $item->update(['sla_reminded_at' => $now]);
                $reminded++;

                $targets = $item->is_sensitive ? $pimpinanPhones : $operatorPhones;
                $msg = "*PENGINGAT PENGADUAN BELUM DIVERIFIKASI*\n\n".
                    "• ID: *LAPOR-{$item->tracking_code}* | Urgensi: *{$urgencyLabel}*\n".
                    "• Lokasi: {$desaLabel}\n".
                    '• Masuk *'.$this->formatAge($ageMinutes)."* lalu dan belum disentuh.\n\n".
                    "Klik untuk proses:\n{$detailUrl}";

                $this->broadcast($targets, $msg, $item->id);
            }
        }

        // 4. Pengingat SLA Disposisi Mitra (> 24 jam masih 'dikirim' & belum diingatkan)
        $partnerReminded = 0;
        $staleDisps = ComplaintDisposition::with(['partner', 'service'])
            ->where('status', ComplaintDisposition::STATUS_DIKIRIM)
            ->whereNull('reminded_at')
            ->where('dispatched_at', '<=', $now->copy()->subHours(24))
            ->get();

        foreach ($staleDisps as $disp) {
            if (! $disp->partner || ! $disp->partner->is_active || ! $disp->service) {
                continue;
            }
            if ($disp->partner->working_hours_only && ! $inWorkingHours) {
                continue;
            }

            $disp->update(['reminded_at' => $now]);
            $partnerReminded++;

            $pMsg = "*PENGINGAT DISPOSISI PENGADUAN — DISP-{$disp->dispatch_code}*\n\n".
                "Yth. *{$disp->partner->name}* ({$disp->partner->institution_name}),\n".
                "Mohon berkenan memberikan konfirmasi atau perkembangan atas disposisi pengaduan *LAPOR-{$disp->service->tracking_code}* yang dikirim lebih dari 24 jam lalu.\n\n".
                'Cukup klik *Reply* pesan ini dengan bahasa biasa (mis. _"sedang ditangani"_ atau _"sudah selesai"_). Terima kasih.';

            try {
                $res = WhatsAppManager::driver()->sendMessage($disp->partner->whatsapp_number, $pMsg);
                $waMsgId = data_get($res, 'data.results.message_id') ?? data_get($res, 'data.message_id') ?? data_get($res, 'message_id');
                if (is_string($waMsgId) && trim($waMsgId) !== '') {
                    WaComplaintMessageLink::create([
                        'wa_message_id' => trim($waMsgId),
                        'phone' => $disp->partner->whatsapp_number,
                        'actor_type' => 'partner',
                        'public_service_id' => $disp->public_service_id,
                        'disposition_id' => $disp->id,
                        'created_at' => now(),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('[ProcessComplaintSla] Gagal kirim pengingat mitra: '.$e->getMessage());
            }
        }

        $this->info("SLA Pengaduan selesai — Pengingat: {$reminded}, Eskalasi: {$escalated}, SLA Lewat: {$breached}, Pengingat Mitra: {$partnerReminded}.");

        return self::SUCCESS;
    }

    protected function sendMorningRecap(): int
    {
        $open = PublicService::with('desa')
            ->where('category', PublicService::CATEGORY_PENGADUAN)
            ->where('is_sensitive', false)
            ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
            ->orderByRaw("FIELD(urgency, 'darurat', 'tinggi', 'normal')")
            ->orderBy('created_at')
            ->limit(10)
            ->get();

        if ($open->isEmpty()) {
            $this->info('Rekap pagi dilewati: tidak ada pengaduan terbuka.');

            return self::SUCCESS;
        }

        $operatorPhones = $this->getComplaintOperatorPhones();
        if (empty($operatorPhones)) {
            $this->warn('Rekap pagi dilewati: nomor WA operator pengaduan belum diisi.');

            return self::SUCCESS;
        }

        $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');
        $waiting = $open->where('status', PublicService::STATUS_MENUNGGU)->count();
        $processing = $open->where('status', PublicService::STATUS_DIPROSES)->count();

        $lines = [];
        foreach ($open as $idx => $item) {
            $n = $idx + 1;
            $desa = $item->desa?->nama_desa ?? 'Umum';
            $overdueTag = $item->isSlaOverdue() ? ' [SLA LEWAT]' : '';
            $lines[] = "{$n}. *{$item->tracking_code}* ({$desa}, {$item->status_label}){$overdueTag}";
        }

        $msg = "*REKAP PAGI PENGADUAN MASYARAKAT*\n".
            'Tanggal: '.Carbon::now('Asia/Jakarta')->translatedFormat('l, d F Y')."\n\n".
            "• Menunggu verifikasi: *{$waiting}*\n".
            "• Sedang diproses: *{$processing}*\n\n".
            "*Daftar Terbuka:*\n".implode("\n", $lines)."\n\n".
            "Buka dashboard pengaduan:\n{$baseUrl}/kecamatan/pelayanan/pengaduan";

        $this->broadcast($operatorPhones, $msg);
        $this->info('Rekap pagi terkirim ke '.count($operatorPhones).' operator.');

        return self::SUCCESS;
    }

    protected function getComplaintOperatorPhones(): array
    {
        $profile = appProfile();
        $phones = [];
        if ($profile) {
            if (! empty($profile->whatsapp_complaint)) {
                $n = PhoneNormalizer::toIndonesian((string) $profile->whatsapp_complaint, true);
                if ($n !== '') {
                    $phones[] = $n;
                }
            }
            if (! empty($profile->whatsapp_complaint_backup)) {
                foreach (preg_split('/[,;\s]+/', (string) $profile->whatsapp_complaint_backup) ?: [] as $bp) {
                    $n = PhoneNormalizer::toIndonesian($bp, true);
                    if ($n !== '') {
                        $phones[] = $n;
                    }
                }
            }
        }

        return array_values(array_unique($phones));
    }

    protected function getPimpinanPhones(): array
    {
        $phones = [];
        foreach (AiTrustedNumber::where('is_active', true)->where('role', AiTrustedNumber::ROLE_SUPER_ADMIN)->pluck('phone_number') as $p) {
            $n = PhoneNormalizer::toIndonesian((string) $p, true);
            if ($n !== '') {
                $phones[] = $n;
            }
        }

        return array_values(array_unique($phones));
    }

    protected function broadcast(array $phones, string $message, ?int $serviceId = null): void
    {
        if (empty($phones)) {
            return;
        }
        try {
            $driver = WhatsAppManager::driver();
            foreach ($phones as $phone) {
                $res = $driver->sendMessage($phone, $message);
                $waMsgId = data_get($res, 'data.results.message_id')
                    ?? data_get($res, 'data.message_id')
                    ?? data_get($res, 'message_id');

                if ($serviceId && is_string($waMsgId) && trim($waMsgId) !== '') {
                    WaComplaintMessageLink::create([
                        'wa_message_id' => trim($waMsgId),
                        'phone' => $phone,
                        'actor_type' => 'operator',
                        'public_service_id' => $serviceId,
                        'created_at' => now(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('[ProcessComplaintSla] Gagal kirim WA: '.$e->getMessage());
        }
    }

    protected function formatAge(int $minutes): string
    {
        if ($minutes < 60) {
            return "{$minutes} menit";
        }
        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;

        return $rem > 0 ? "{$hours} jam {$rem} menit" : "{$hours} jam";
    }
}
