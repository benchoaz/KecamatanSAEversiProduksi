<?php

namespace App\Services\WhatsApp;

use App\Models\AiTrustedNumber;
use App\Models\Berita;
use App\Models\JobVacancy;
use App\Models\MasterLayanan;
use App\Models\PublicService;
use App\Models\ServiceNode;
use App\Models\SocialMediaAccount;
use App\Models\TrantibumKejadian;
use App\Models\TrantibumRelawan;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\WaDecisionMessageLink;
use App\Models\WorkDirectory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Routes public services, 2-stage Camat sign-off cards, complaints, and low-rating alerts
 * to the right active, on-duty WhatsApp managers via unified decision cards.
 */
class AiManagerDispatcher
{
    public function __construct(
        protected WorkingHoursGuard $hoursGuard
    ) {}

    public function isEnabled(): bool
    {
        $profile = appProfile();
        if ($profile && isset($profile->wa_manager_enabled) && ! $profile->wa_manager_enabled) {
            return false;
        }

        try {
            return Schema::hasTable('ai_trusted_numbers')
                && AiTrustedNumber::where('is_active', true)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Resolve target scope & requires_camat_sign for a PublicService:
     * priority ServiceNode override -> MasterLayanan -> safe keyword heuristic.
     *
     * @return array{scope: string, requires_camat_sign: bool}
     */
    public function resolveServiceRouting(PublicService $service): array
    {
        $scope = null;
        $requiresCamatSign = null;

        // 1. Check ServiceNode override
        if (! empty($service->service_node_id)) {
            $node = $service->relationLoaded('serviceNode')
                ? $service->serviceNode
                : ServiceNode::find($service->service_node_id);

            if ($node) {
                if (! empty($node->handler_scope)) {
                    $scope = (string) $node->handler_scope;
                }
                if ($node->requires_camat_sign !== null) {
                    $requiresCamatSign = (bool) $node->requires_camat_sign;
                }
                if ($scope === null || $requiresCamatSign === null) {
                    $master = $node->masterLayanan ?? MasterLayanan::find($node->master_layanan_id);
                    if ($master) {
                        $scope = $scope ?? ($master->handler_scope ?: null);
                        $requiresCamatSign = $requiresCamatSign ?? (bool) $master->requires_camat_sign;
                    }
                }
            }
        }

        // 2. Check MasterLayanan by name match
        if ($scope === null || $requiresCamatSign === null) {
            $jenis = strtolower(trim((string) ($service->jenis_layanan ?? '')));
            $baseName = trim((string) explode('—', $jenis)[0]);
            $master = MasterLayanan::query()
                ->whereRaw('LOWER(nama_layanan) = ?', [$jenis])
                ->orWhereRaw('LOWER(nama_layanan) = ?', [$baseName])
                ->first();

            if (! $master && $baseName !== '') {
                $master = MasterLayanan::query()
                    ->whereRaw('LOWER(nama_layanan) LIKE ?', ['%'.$baseName.'%'])
                    ->first();
            }

            if ($master) {
                $scope = $scope ?? ($master->handler_scope ?: null);
                $requiresCamatSign = $requiresCamatSign ?? (bool) $master->requires_camat_sign;
            }
        }

        // 3. Keyword fallback when no MasterLayanan configured yet
        $jenisLower = strtolower((string) ($service->jenis_layanan ?? ''));
        if ($scope === null || ! in_array($scope, AiTrustedNumber::ALL_SCOPES, true)) {
            if (Str::contains($jenisLower, ['nikah', 'sktm', 'bansos', 'kesra', 'beasiswa', 'kematian', 'yatim'])) {
                $scope = AiTrustedNumber::SCOPE_KESRA;
            } elseif (Str::contains($jenisLower, ['keramaian', 'trantibum', 'ketertiban', 'satpol'])) {
                $scope = AiTrustedNumber::SCOPE_TRANTIBUM;
            } elseif (Str::contains($jenisLower, ['umkm', 'usaha', 'ekbang', 'izin usaha'])) {
                $scope = AiTrustedNumber::SCOPE_UMKM_EKONOMI;
            } elseif (Str::contains($jenisLower, ['perangkat', 'desa', 'pemerintahan', 'bpd'])) {
                $scope = AiTrustedNumber::SCOPE_PEMERINTAHAN;
            } else {
                $scope = AiTrustedNumber::SCOPE_PELAYANAN_CAPIL;
            }
        }

        if ($requiresCamatSign === null) {
            $requiresCamatSign = Str::contains($jenisLower, ['nikah', 'rekomendasi camat', 'dispensasi']);
        }

        return [
            'scope' => $scope,
            'requires_camat_sign' => $requiresCamatSign,
        ];
    }

    /**
     * Resolve active recipients for a scope. Respects `on_duty` (cuti -> fallback to Camat/Super Admin).
     *
     * @return Collection<int, AiTrustedNumber>
     */
    public function resolveRecipientsForScope(string $scope, bool $sensitiveOnlySuperAdmin = false): Collection
    {
        try {
            if (! Schema::hasTable('ai_trusted_numbers')) {
                return collect();
            }

            $all = AiTrustedNumber::with('user')
                ->where('is_active', true)
                ->get()
                ->filter(fn (AiTrustedNumber $t) => $t->isEffectivelyActive());

            if ($sensitiveOnlySuperAdmin) {
                $pimpinan = $all->filter(fn (AiTrustedNumber $t) => $t->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $t->hasScope(AiTrustedNumber::SCOPE_CAMAT));
                $onDuty = $pimpinan->filter(fn (AiTrustedNumber $t) => (bool) ($t->on_duty ?? true));

                return ($onDuty->isNotEmpty() ? $onDuty : $pimpinan)->values();
            }

            $scoped = $all->filter(fn (AiTrustedNumber $t) => $t->hasScope($scope));
            $scopedOnDuty = $scoped->filter(fn (AiTrustedNumber $t) => (bool) ($t->on_duty ?? true));
            if ($scopedOnDuty->isNotEmpty()) {
                return $scopedOnDuty->values();
            }

            // Fallback when all scoped handlers are on leave: route to on-duty Camat / Super Admin
            $escalated = $all->filter(
                fn (AiTrustedNumber $t) => (bool) ($t->on_duty ?? true)
                    && ($t->hasScope(AiTrustedNumber::SCOPE_CAMAT) || $t->role === AiTrustedNumber::ROLE_SUPER_ADMIN)
            );
            if ($escalated->isNotEmpty()) {
                return $escalated->values();
            }

            // Last resort so nothing is silently dropped
            return $scoped->values();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Stage 1 decision card for incoming public services.
     *
     * @param  array<string, mixed>|null  $screeningSummary
     */
    public function dispatchServiceStage1(PublicService $service, ?array $screeningSummary = null): int
    {
        if ($service->desa_confirmation_status === PublicService::DESA_CONFIRM_MENUNGGU) {
            return 0;
        }

        $routing = $this->resolveServiceRouting($service);
        $scope = $routing['scope'];
        $desaName = $service->desa?->nama_desa ?? ($service->nama_desa_manual ?: 'Umum / Kecamatan');
        $attachmentsCount = (int) ($screeningSummary['attachments_count'] ?? $service->attachments()->count());
        $riskTag = ! empty($screeningSummary['risk_flag']) || ! empty($service->risk_flag) ? "\n• Peringatan: Risiko tinggi (cek keaslian berkas)" : '';
        $forensicNote = ! empty($screeningSummary['forensic_note']) ? "\n• Pra-cek berkas: {$screeningSummary['forensic_note']}" : '';
        $camatTag = $routing['requires_camat_sign'] ? "\n• Alur: Verifikasi Kasi lalu ACC/TTD Camat" : '';

        $title = "Permohonan {$service->jenis_layanan} ({$service->tracking_code})";
        $summary = "{$service->nama_pemohon} - Desa {$desaName} ({$attachmentsCount} lampiran)";

        if ($this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem($scope, 'public_service', $service->id, $title, $summary, 'normal', [
                'stage' => 'stage1',
                'tracking_code' => $service->tracking_code,
            ]);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope($scope);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $previewUrl = $this->safeSignedPreviewUrl('service', $service->id);
        $msg = "*KARTU VERIFIKASI LAYANAN BARU*\n".
            "Kode: *{$service->tracking_code}*\n".
            "──────────────────\n".
            "• Layanan: *{$service->jenis_layanan}*\n".
            "• Pemohon: {$service->nama_pemohon}\n".
            "• Desa: {$desaName}\n".
            "• Lampiran: {$attachmentsCount} berkas".
            $camatTag.
            $riskTag.
            $forensicNote."\n".
            "──────────────────\n".
            "Tinjau berkas: {$previewUrl}\n\n".
            "*Reply pesan ini dengan:*\n".
            '• *1* — Setujui / Proses'.($routing['requires_camat_sign'] ? ' (lanjut ACC Camat)' : '')."\n".
            "• *2 <alasan>* — Minta lengkapi berkas\n".
            "• *3 <alasan>* — Tolak permohonan\n".
            "• *SIAP AMBIL* — Surat fisik selesai diambil\n".
            '• Atau balas sambil *lampirkan PDF hasil*';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            $scope,
            'public_service',
            $service->id,
            "service:{$service->id}:stage1"
        );
    }

    /**
     * Stage 2 decision card specifically for Camat ACC / TTD.
     */
    public function dispatchCamatSignStage2(PublicService $service, ?string $verifiedByLabel = null, ?string $note = null): int
    {
        $desaName = $service->desa?->nama_desa ?? ($service->nama_desa_manual ?: 'Umum / Kecamatan');
        $verifLabel = $verifiedByLabel ?: 'Kasi Terkait';
        $noteLine = ($note !== null && trim($note) !== '') ? "\n• Catatan: ".trim($note) : '';
        $sourceLabel = $service->source === 'loket_kecamatan' ? 'Loket Tatap Muka (Walk-In)' : 'Pengajuan Online';

        $title = "ACC/TTD Camat: {$service->jenis_layanan} ({$service->tracking_code})";
        $summary = "{$service->nama_pemohon} - Desa {$desaName} (dicek {$verifLabel})";

        // Allow walk-in / daytime immediately; only queue during quiet hours if not flagged urgent
        if ($this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_CAMAT, 'public_service', $service->id, $title, $summary, 'high', [
                'stage' => 'camat_sign',
                'tracking_code' => $service->tracking_code,
            ]);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_CAMAT, true);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $previewUrl = $this->safeSignedPreviewUrl('service', $service->id);
        $msg = "*PERMOHONAN ACC / TTD CAMAT*\n".
            "Kode: *{$service->tracking_code}*\n".
            "──────────────────\n".
            "• Layanan: *{$service->jenis_layanan}*\n".
            "• Pemohon: {$service->nama_pemohon}\n".
            "• Desa: {$desaName}\n".
            "• Jalur: {$sourceLabel}\n".
            "• Diverifikasi oleh: {$verifLabel}".
            $noteLine."\n".
            "──────────────────\n".
            "Tinjau: {$previewUrl}\n\n".
            "*Reply pesan ini dengan:*\n".
            "• *1* — ACC / Setujui tanda tangan\n".
            "• *2 <alasan>* — Revisi ke Kasi\n".
            "• *3 <alasan>* — Tolak permohonan\n".
            '• Atau balas langsung dengan *lampiran PDF ber-TTE*';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            AiTrustedNumber::SCOPE_CAMAT,
            'public_service',
            $service->id,
            "service:{$service->id}:camat_sign"
        );
    }

    /**
     * Decision card for incoming citizen complaints (pengaduan).
     */
    public function dispatchComplaintCard(PublicService $service): int
    {
        $isSensitive = ! empty($service->is_sensitive);
        $isUrgent = ($service->urgency === PublicService::URGENCY_DARURAT);
        $desaName = $service->desa?->nama_desa ?? ($service->nama_desa_manual ?: 'Umum / Kecamatan');
        $urgency = strtoupper((string) ($service->urgency ?? 'normal'));

        $title = "Aduan LAPOR-{$service->tracking_code} ({$urgency})";
        $summary = $isSensitive ? 'Aduan rahasia pimpinan' : "{$service->nama_pemohon} - Desa {$desaName}";

        if (! $isSensitive && ! $isUrgent && $this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_PENGADUAN, 'complaint', $service->id, $title, $summary, 'normal', [
                'stage' => 'complaint',
                'tracking_code' => $service->tracking_code,
            ]);

            return 0;
        }

        $scope = $isSensitive ? AiTrustedNumber::SCOPE_CAMAT : AiTrustedNumber::SCOPE_PENGADUAN;
        $recipients = $this->resolveRecipientsForScope($scope, $isSensitive);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');
        $detailUrl = "{$baseUrl}/kecamatan/pelayanan/pengaduan/{$service->id}";

        if ($isSensitive) {
            $msg = "*ADUAN RAHASIA PIMPINAN (SENSITIF)*\n".
                "ID: *LAPOR-{$service->tracking_code}* | Urgensi: *{$urgency}*\n".
                "──────────────────\n".
                "• Status Privasi: RAHASIA (khusus Pimpinan)\n".
                "• Lokasi: Desa {$desaName}\n".
                "──────────────────\n".
                "Buka detail: {$detailUrl}\n\n".
                "*Reply pesan ini dengan:*\n".
                "• *1* — Tandai sedang diproses\n".
                "• *2 <tanggapan>* — Selesaikan aduan\n".
                '• *3 <alasan>* — Tolak aduan';
        } else {
            $snippet = Str::limit(trim((string) ($service->uraian ?? '-')), 260);
            $header = $isUrgent ? '*PENGADUAN DARURAT BARU*' : '*KARTU PENGADUAN WARGA BARU*';
            $msg = "{$header}\n".
                "ID: *LAPOR-{$service->tracking_code}* | Urgensi: *{$urgency}*\n".
                "──────────────────\n".
                "• Pelapor: {$service->nama_pemohon}\n".
                "• Lokasi: Desa {$desaName}\n".
                "• Isi: {$snippet}\n".
                "──────────────────\n".
                "Detail: {$detailUrl}\n\n".
                "*Reply pesan ini dengan:*\n".
                "• *1* — Tandai sedang diproses\n".
                "• *2 <jawaban>* — Selesai & kabari pelapor\n".
                "• *3 <alasan>* — Tolak aduan\n".
                '• *4 <nama mitra>* — Disposisi ke mitra';
        }

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            $scope,
            'complaint',
            $service->id,
            "complaint:{$service->id}:triage"
        );
    }

    /**
     * Immediate alert when citizen submits rating <= 2 stars.
     */
    public function dispatchLowRatingAlert(PublicService $service): int
    {
        $routing = $this->resolveServiceRouting($service);
        $recipients = $this->resolveRecipientsForScope($routing['scope'])
            ->merge($this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_CAMAT, true))
            ->unique('id')
            ->values();

        if ($recipients->isEmpty()) {
            return 0;
        }

        $desaName = $service->desa?->nama_desa ?? 'Umum';
        $feedback = trim((string) ($service->citizen_feedback ?: 'Tidak ada komentar tertulis.'));
        $msg = "*PERINGATAN RATING RENDAH ({$service->rating}/5)*\n".
            "Kode: *{$service->tracking_code}*\n".
            "• Layanan: {$service->jenis_layanan}\n".
            "• Desa: {$desaName}\n".
            "• Masukan warga: {$feedback}\n\n".
            'Mohon dilakukan evaluasi kualitas layanan.';

        $sent = 0;
        $driver = WhatsAppManager::driver();
        foreach ($recipients as $recipient) {
            try {
                $res = $driver->sendMessage($recipient->phone_number, $msg);
                if ($res['success'] ?? false) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                Log::warning('[AiManagerDispatcher] Gagal kirim alert rating rendah: '.$e->getMessage());
            }
        }

        return $sent;
    }

    /**
     * Dispatch verification card for new UMKM (UUID primary key stored in subject_uuid).
     */
    public function dispatchUmkmCard(Umkm $umkm): int
    {
        $title = "UMKM Baru: {$umkm->nama_usaha}";
        $summary = ($umkm->nama_pemilik ?: '-').' - Desa '.($umkm->desa ?: 'Umum');

        if ($this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_UMKM_EKONOMI, 'umkm', 0, $title, $summary, 'normal', [], (string) $umkm->id);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $previewUrl = $this->safeSignedPreviewUrl('umkm', (string) $umkm->id);
        $msg = "*KARTU VERIFIKASI UMKM BARU*\n".
            "──────────────────\n".
            "• Usaha: *{$umkm->nama_usaha}*\n".
            '• Pemilik: '.($umkm->nama_pemilik ?: '-')."\n".
            '• Desa: '.($umkm->desa ?: 'Umum')."\n".
            '• Jenis: '.($umkm->jenis_usaha ?: '-')."\n".
            "──────────────────\n".
            "Pratinjau: {$previewUrl}\n\n".
            "*Reply pesan ini dengan:*\n".
            "• *1* — Aktifkan & kirim link kelola mandiri\n".
            "• *2 <catatan>* — Minta lengkapi data\n".
            '• *3 <alasan>* — Nonaktifkan/tolak';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            AiTrustedNumber::SCOPE_UMKM_EKONOMI,
            'umkm',
            0,
            "umkm:{$umkm->id}:verify",
            (string) $umkm->id
        );
    }

    /**
     * Dispatch verification card for new WorkDirectory (Jasa Warga).
     */
    public function dispatchWorkDirectoryCard(WorkDirectory $work): int
    {
        $title = "Jasa Baru: {$work->job_title}";
        $summary = "{$work->display_name} ({$work->job_category})";

        if ($this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_UMKM_EKONOMI, 'work_directory', (int) $work->id, $title, $summary);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $msg = "*KARTU VERIFIKASI JASA WARGA*\n".
            "──────────────────\n".
            "• Jasa: *{$work->job_title}*\n".
            "• Nama: {$work->display_name}\n".
            '• Kategori: '.($work->job_category ?: '-')."\n".
            '• Area: '.($work->service_area ?: 'Kecamatan')."\n".
            "──────────────────\n".
            "*Reply pesan ini dengan:*\n".
            "• *1* — Aktifkan profil jasa\n".
            '• *3 <alasan>* — Tolak/nonaktifkan';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            AiTrustedNumber::SCOPE_UMKM_EKONOMI,
            'work_directory',
            (int) $work->id,
            "work:{$work->id}:verify"
        );
    }

    /**
     * Dispatch verification card for new JobVacancy (Loker) with anti-scam detection.
     */
    public function dispatchJobVacancyCard(JobVacancy $job): int
    {
        $flags = EconomyDecisionExecutor::detectScamFlags($job);
        $title = "Loker Baru: {$job->title}";
        $summary = ($job->company_name ?: '-').(! empty($flags) ? ' [PERINGATAN SCAM]' : '');

        if ($this->hoursGuard->isQuietHours() && empty($flags)) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_UMKM_EKONOMI, 'job_vacancy', (int) $job->id, $title, $summary);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $scamLine = ! empty($flags)
            ? "\n• PERINGATAN INDIKASI PENIPUAN: ".implode(', ', $flags)
            : '';

        $msg = "*KARTU VERIFIKASI LOWONGAN KERJA*\n".
            "──────────────────\n".
            "• Posisi: *{$job->title}*\n".
            '• Perusahaan: '.($job->company_name ?: '-').
            $scamLine."\n".
            "──────────────────\n".
            "*Reply pesan ini dengan:*\n".
            "• *1* — Aktifkan lowongan\n".
            '• *3 <alasan>* — Tolak/nonaktifkan';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            AiTrustedNumber::SCOPE_UMKM_EKONOMI,
            'job_vacancy',
            (int) $job->id,
            "loker:{$job->id}:verify"
        );
    }

    /**
     * Dispatch preview card for UMKM social media blasting campaign.
     */
    public function dispatchBlastPreviewCard(UmkmBlastCampaign $campaign): int
    {
        $campaign->loadMissing('umkm');
        $title = "Draf Blasting #BLAST-{$campaign->id}: {$campaign->title}";
        $summary = ($campaign->umkm?->nama_usaha ?: 'UMKM').' - Desa '.($campaign->umkm?->desa ?: '-');

        if ($this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_UMKM_EKONOMI, 'umkm_blast_campaign', (int) $campaign->id, $title, $summary);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        $snippet = Str::limit(trim((string) ($caps['facebook'] ?? $caps['instagram'] ?? '')), 180);
        $previewUrl = $this->safeSignedPreviewUrl('blast', (string) $campaign->id);

        $msg = "*DRAF PROMOSI UMKM SIAP TAYANG — #BLAST-{$campaign->id}*\n".
            "──────────────────\n".
            "• Judul: *{$campaign->title}*\n".
            '• Usaha: '.($campaign->umkm?->nama_usaha ?: '-').' (Desa '.($campaign->umkm?->desa ?: '-').")\n".
            ($snippet !== '' ? "• Cuplikan: {$snippet}\n" : '').
            "──────────────────\n".
            "Pratinjau: {$previewUrl}\n\n".
            "*Reply pesan ini dengan:*\n".
            "• *1* atau *TAYANGKAN* — post FB/IG & draf TikTok Inbox\n".
            "• *JADWALKAN BESOK 09:00* — tayang terjadwal\n".
            "• *2 <arahan>* atau *GANTI CAPTION <arahan>* — ubah teks\n".
            "• *3 <alasan>* atau *TARIK <alasan>* — tarik promosi (wajib PIN)\n".
            '• *4* atau *STUDIO WEB* — poles di web';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            AiTrustedNumber::SCOPE_UMKM_EKONOMI,
            'umkm_blast_campaign',
            (int) $campaign->id,
            "blast:{$campaign->id}:preview"
        );
    }

    /**
     * Dispatch editorial approval card for news articles.
     */
    public function dispatchBeritaCard(Berita $berita): int
    {
        $title = "Berita #BRT-{$berita->id}: ".Str::limit($berita->judul, 80);
        $summary = ($berita->kategori ?: 'Umum').' - '.($berita->source_type ?: 'kontributor');

        if ($this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_HUMAS_BERITA, 'berita', (int) $berita->id, $title, $summary);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_HUMAS_BERITA);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $previewUrl = $this->safeSignedPreviewUrl('berita', (string) $berita->id);
        $msg = "*BERITA MENUNGGU PERSETUJUAN — #BRT-{$berita->id}*\n".
            "──────────────────\n".
            "• Judul: *{$berita->judul}*\n".
            '• Kategori: '.($berita->kategori ?: 'Umum')."\n".
            '• Status: '.($berita->status ?: 'draft')."\n".
            "──────────────────\n".
            "Pratinjau: {$previewUrl}\n\n".
            "*Reply pesan ini dengan:*\n".
            "• *1* atau *TERBITKAN* — tayangkan sekarang\n".
            "• *2 <catatan>* atau *REVISI <catatan>* — minta perbaikan\n".
            "• *3* atau *ARSIPKAN* — simpan sebagai draf\n".
            '• *COBA LAGI* — ulangi kanal distribusi gagal';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            AiTrustedNumber::SCOPE_HUMAS_BERITA,
            'berita',
            (int) $berita->id,
            "berita:{$berita->id}:review"
        );
    }

    /**
     * Dispatch village incident card to `trantibum`; emergencies bypass quiet hours and CC `camat`.
     */
    public function dispatchTrantibumKejadianCard(TrantibumKejadian $kejadian): int
    {
        $kejadian->loadMissing('desa');
        $isEmergency = TrantibumDecisionExecutor::isEmergency($kejadian);
        $desaName = $kejadian->desa?->nama_desa ?? 'Umum';
        $title = ($isEmergency ? '[DARURAT] ' : '')."Kejadian #KJD-{$kejadian->id}: {$kejadian->jenis_kejadian}";
        $summary = "Desa {$desaName} — ".Str::limit((string) $kejadian->kronologi, 120);

        if (! $isEmergency && $this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_TRANTIBUM, 'trantibum_kejadian', (int) $kejadian->id, $title, $summary);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_TRANTIBUM);
        if ($isEmergency) {
            $recipients = $recipients
                ->merge($this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_CAMAT, true))
                ->unique('id')
                ->values();
        }
        if ($recipients->isEmpty()) {
            return 0;
        }

        $previewUrl = $this->safeSignedPreviewUrl('trantibum', (string) $kejadian->id);
        $header = $isEmergency ? "*LAPORAN KEJADIAN DARURAT — #KJD-{$kejadian->id}*" : "*LAPORAN KEJADIAN DESA — #KJD-{$kejadian->id}*";
        $msg = "{$header}\n".
            "──────────────────\n".
            "• Jenis: *{$kejadian->jenis_kejadian}*\n".
            "• Desa: {$desaName}\n".
            '• Kronologi: '.Str::limit((string) $kejadian->kronologi, 220)."\n".
            "──────────────────\n".
            "Pratinjau: {$previewUrl}\n\n".
            "*Reply pesan ini dengan:*\n".
            "• *1* atau *VERIFIKASI* — tandai ditindaklanjuti\n".
            "• *2 <catatan>* atau *UPDATE <catatan>* — perbarui kondisi\n".
            '• *3* atau *SELESAI* — tutup laporan';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            AiTrustedNumber::SCOPE_TRANTIBUM,
            'trantibum_kejadian',
            (int) $kejadian->id,
            "trantibum:{$kejadian->id}:verify"
        );
    }

    /**
     * Dispatch verification card for new village volunteer (TrantibumRelawan).
     */
    public function dispatchTrantibumRelawanCard(TrantibumRelawan $relawan): int
    {
        $relawan->loadMissing('desa');
        $desaName = $relawan->desa?->nama_desa ?? 'Umum';
        $title = "Relawan Baru: {$relawan->nama}";
        $summary = "{$relawan->jabatan} — Desa {$desaName}";

        if ($this->hoursGuard->isQuietHours()) {
            $this->hoursGuard->queueSilentItem(AiTrustedNumber::SCOPE_TRANTIBUM, 'trantibum_relawan', (int) $relawan->id, $title, $summary);

            return 0;
        }

        $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_TRANTIBUM);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $msg = "*KARTU VERIFIKASI RELAWAN TRANTIBUM*\n".
            "──────────────────\n".
            "• Nama: *{$relawan->nama}*\n".
            "• Jabatan: {$relawan->jabatan}\n".
            "• Desa: {$desaName}\n".
            "──────────────────\n".
            "*Reply pesan ini dengan:*\n".
            "• *1* — Aktifkan relawan\n".
            '• *3 <alasan>* — Nonaktifkan';

        return $this->sendAndLinkCard(
            $recipients,
            $msg,
            AiTrustedNumber::SCOPE_TRANTIBUM,
            'trantibum_relawan',
            (int) $relawan->id,
            "relawan:{$relawan->id}:verify"
        );
    }

    /**
     * Alert `umkm_ekonomi` & `sistem_keamanan` when Meta/TikTok OAuth tokens expire within 7 days.
     */
    public function dispatchSocialTokenExpiryAlerts(): int
    {
        try {
            if (! Schema::hasTable('social_media_accounts')) {
                return 0;
            }

            $expiring = SocialMediaAccount::where('is_active', true)
                ->whereNotNull('token_expires_at')
                ->where('token_expires_at', '<=', now()->addDays(7))
                ->get();

            if ($expiring->isEmpty()) {
                return 0;
            }

            $recipients = $this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI)
                ->merge($this->resolveRecipientsForScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN))
                ->unique('id')
                ->values();

            if ($recipients->isEmpty()) {
                return 0;
            }

            $lines = ['*PERINGATAN TOKEN MEDSOS AKAN KEDALUWARSA*'];
            foreach ($expiring as $acc) {
                $exp = $acc->token_expires_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB';
                $lines[] = '• '.strtoupper((string) $acc->platform)." ({$acc->account_name}) — habis {$exp}";
            }
            $lines[] = '';
            $lines[] = 'Segera perbarui token OAuth melalui Studio UMKM Web.';
            $msg = implode("\n", $lines);

            $sent = 0;
            $driver = WhatsAppManager::driver();
            foreach ($recipients as $r) {
                try {
                    $res = $driver->sendMessage($r->phone_number, $msg);
                    if ($res['success'] ?? false) {
                        $sent++;
                    }
                } catch (\Throwable) {
                }
            }

            return $sent;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @param  Collection<int, AiTrustedNumber>  $recipients
     */
    protected function sendAndLinkCard(
        Collection $recipients,
        string $message,
        string $scope,
        string $subjectType,
        int $subjectId,
        string $groupKey,
        ?string $subjectUuid = null
    ): int {
        $sent = 0;
        $driver = WhatsAppManager::driver();
        $canLink = Schema::hasTable('wa_decision_message_links');
        $hasUuidCol = $canLink && Schema::hasColumn('wa_decision_message_links', 'subject_uuid');

        foreach ($recipients as $recipient) {
            try {
                $res = $driver->sendMessage($recipient->phone_number, $message);
                $waMsgId = data_get($res, 'data.results.message_id')
                    ?? data_get($res, 'data.message_id')
                    ?? data_get($res, 'message_id');

                if ($canLink && ($res['success'] ?? false)) {
                    $linkId = (is_string($waMsgId) && trim($waMsgId) !== '')
                        ? trim($waMsgId)
                        : 'local_'.Str::random(24);

                    $attrs = [
                        'wa_message_id' => $linkId,
                        'phone' => AiTrustedNumber::normalizePhone($recipient->phone_number),
                        'scope' => $scope,
                        'subject_type' => $subjectType,
                        'subject_id' => $subjectId,
                        'decision_group_key' => $groupKey,
                        'expires_at' => now()->addDays(7),
                    ];
                    if ($hasUuidCol && $subjectUuid !== null) {
                        $attrs['subject_uuid'] = $subjectUuid;
                    }

                    WaDecisionMessageLink::create($attrs);
                }

                if ($res['success'] ?? false) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                Log::warning('[AiManagerDispatcher] Gagal kirim kartu WA: '.$e->getMessage());
            }
        }

        return $sent;
    }

    protected function safeSignedPreviewUrl(string $type, string|int $id): string
    {
        try {
            return URL::temporarySignedRoute(
                'signed.preview',
                now()->addDays(3),
                ['type' => $type, 'id' => $id]
            );
        } catch (\Throwable) {
            $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');

            return "{$baseUrl}/kecamatan/pelayanan/{$id}";
        }
    }
}
