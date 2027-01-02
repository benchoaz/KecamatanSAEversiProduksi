<?php

namespace App\Services\Pelayanan;

use App\Models\AiTrustedNumber;
use App\Models\Desa;
use App\Models\MasterLayanan;
use App\Models\PengunjungKecamatan;
use App\Models\PublicService;
use App\Models\PublicServiceHistory;
use App\Models\User;
use App\Services\ApplicationProfileService;
use App\Services\WhatsApp\AiManagerDispatcher;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Fast-track service for walk-in (tatap muka) submissions verified directly at Kecamatan desks.
 * Automatically bypasses OLD Desa confirmation since the citizen already brought physical papers.
 */
class WalkInLoketService
{
    public function __construct(
        protected AiManagerDispatcher $dispatcher
    ) {}

    /**
     * Parse WhatsApp shortcut: `#loket <layanan> | <nama> | <desa> | [wa] | [selesai]`
     *
     * @return array<string, mixed>
     */
    public function parseWhatsappCommand(string $rawArgs): array
    {
        $parts = array_values(array_map('trim', explode('|', trim($rawArgs))));
        if (count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
            return ['valid' => false];
        }

        $serviceQuery = $parts[0];
        $nama = $parts[1];
        $desaQuery = $parts[2] ?? '';
        $wa = '';
        $explicitMode = null;

        for ($i = 3; $i < count($parts); $i++) {
            $token = trim($parts[$i]);
            $lower = strtolower($token);
            if ($token === '') {
                continue;
            }
            if (in_array($lower, ['selesai', 'done', 'ttd', 'fisik'], true)) {
                $explicitMode = 'selesai';
            } elseif (in_array($lower, ['acc', 'camat', 'acc_camat'], true)) {
                $explicitMode = 'acc_camat';
            } elseif ($wa === '' && preg_match('/^[0-9+\-\s]{9,20}$/', $token)) {
                $wa = $token;
            }
        }

        return [
            'valid' => true,
            'layanan_query' => $serviceQuery,
            'nama_pemohon' => $nama,
            'desa_query' => $desaQuery,
            'whatsapp' => $wa,
            'mode' => $explicitMode,
        ];
    }

    /**
     * Create a walk-in service record atomically with optional Camat WA card dispatch or instant completion.
     *
     * @param  array<string, mixed>  $data
     * @return array{success: bool, service: PublicService, mode: string, camat_cards_sent: int, message: string}
     */
    public function createWalkIn(array $data, ?User $actor = null, ?AiTrustedNumber $trustedActor = null): array
    {
        $master = $this->resolveMasterLayanan($data['master_layanan_id'] ?? null, (string) ($data['layanan_query'] ?? ''));
        $jenisLayanan = $master?->nama_layanan ?? trim((string) ($data['layanan_query'] ?? 'Layanan Tatap Muka'));

        $desa = $this->resolveDesa($data['desa_id'] ?? null, (string) ($data['desa_query'] ?? ''));
        $desaManual = (! $desa && ! empty($data['desa_query'])) ? trim((string) $data['desa_query']) : null;

        $normalizedWa = '';
        if (! empty($data['whatsapp'])) {
            $normalizedWa = PhoneNormalizer::toIndonesian((string) $data['whatsapp'], true);
        }

        $requiresCamatSign = $master ? (bool) $master->requires_camat_sign : Str::contains(strtolower($jenisLayanan), ['nikah', 'rekomendasi camat', 'dispensasi']);
        $mode = $data['mode'] ?? null;
        if (! in_array($mode, ['selesai', 'acc_camat', 'proses'], true)) {
            $mode = $requiresCamatSign ? 'acc_camat' : 'proses';
        }

        $actorId = $actor?->id ?? $trustedActor?->user_id;
        $actorLabel = $actor?->nama_lengkap ?: ($actor?->username ?: ($trustedActor?->name ?: 'Petugas Loket'));
        $note = trim((string) ($data['catatan'] ?? ''));
        $uraian = $note !== ''
            ? "Verifikasi tatap muka di loket oleh {$actorLabel}. {$note}"
            : "Verifikasi berkas fisik tatap muka di loket Kecamatan oleh {$actorLabel}.";

        $now = now();
        $service = DB::transaction(function () use ($jenisLayanan, $data, $normalizedWa, $desa, $desaManual, $uraian, $mode, $actorId, $actorLabel, $now) {
            $status = $mode === 'selesai' ? PublicService::STATUS_SELESAI : PublicService::STATUS_DIPROSES;

            $attrs = [
                'uuid' => (string) Str::uuid(),
                'category' => PublicService::CATEGORY_PELAYANAN,
                'jenis_layanan' => $jenisLayanan,
                'nama_pemohon' => trim((string) $data['nama_pemohon']),
                'nik' => ! empty($data['nik']) ? trim((string) $data['nik']) : null,
                'whatsapp' => $normalizedWa !== '' ? $normalizedWa : null,
                'desa_id' => $desa?->id,
                'nama_desa_manual' => $desaManual,
                'uraian' => $uraian,
                'status' => $status,
                'source' => 'loket_kecamatan',
                'desa_confirmation_status' => PublicService::DESA_CONFIRM_TIDAK_PERLU,
                'is_agreed' => true,
                'handled_by' => $actorId,
                'handled_at' => $now,
                'first_responded_at' => $now,
            ];

            if ($mode === 'selesai') {
                $attrs['completion_type'] = 'physical';
                $attrs['responded_at'] = $now;
                $attrs['ready_at'] = $now;
                $attrs['public_response'] = 'Berkas telah diverifikasi dan selesai ditandatangani langsung di loket Kecamatan.';
            }

            $created = PublicService::create($attrs);

            PublicServiceHistory::create([
                'public_service_id' => $created->id,
                'user_id' => $actorId,
                'status_from' => PublicService::STATUS_MENUNGGU,
                'status_to' => $status,
                'comment' => $mode === 'selesai'
                    ? "Input loket tatap muka oleh {$actorLabel} — langsung selesai di tempat (TTD fisik)."
                    : ($mode === 'acc_camat'
                        ? "Input loket tatap muka oleh {$actorLabel} — diajukan ACC/TTD Camat via WhatsApp."
                        : "Input loket tatap muka oleh {$actorLabel} — sedang diproses."),
                'action_type' => 'walkin_loket',
                'metadata' => ['mode' => $mode, 'via' => $trustedActorLabel = $actorLabel],
            ]);

            // Sync Buku Tamu automatically so Kasi does zero double entry
            try {
                PengunjungKecamatan::create([
                    'nama' => $created->nama_pemohon,
                    'nik' => $created->nik,
                    'desa_asal_id' => $created->desa_id,
                    'alamat_luar' => $desaManual,
                    'no_hp' => $created->whatsapp,
                    'tujuan_bidang' => 'Pelayanan Umum',
                    'keperluan' => "[LOKET: {$jenisLayanan}] {$created->tracking_code}",
                    'jam_datang' => $now,
                    'status' => $mode === 'selesai' ? 'selesai' : 'diproses',
                ]);
            } catch (\Throwable $e) {
                Log::info('[WalkInLoketService] Buku tamu dilewati: '.$e->getMessage());
            }

            return $created;
        });

        $service->loadMissing('desa');
        $camatCardsSent = 0;

        if ($mode === 'acc_camat') {
            $camatCardsSent = $this->dispatcher->dispatchCamatSignStage2(
                $service,
                $actorLabel,
                $note !== '' ? $note : 'Berkas fisik sudah dicek lengkap di meja loket.'
            );
        }

        // Notify citizen if WhatsApp number provided (zero backticks)
        if ($normalizedWa !== '') {
            $this->sendCitizenReceipt($service, $normalizedWa, $mode);
        }

        $desaLabel = $desa?->nama_desa ?? ($desaManual ?: 'Umum');
        $modeLabel = match ($mode) {
            'selesai' => 'Tercatat Selesai (TTD fisik di tempat)',
            'acc_camat' => $camatCardsSent > 0
                ? "Kartu ACC terkirim ke WA Camat ({$camatCardsSent} nomor)"
                : 'Tercatat menunggu ACC Camat (tidak ada nomor Camat aktif / jam tenang)',
            default => 'Tercatat dalam proses',
        };

        return [
            'success' => true,
            'service' => $service,
            'mode' => $mode,
            'camat_cards_sent' => $camatCardsSent,
            'message' => "*LOKET TATAP MUKA TERCATAT*\n".
                "Kode: *{$service->tracking_code}*\n".
                "• Layanan: {$jenisLayanan}\n".
                "• Pemohon: {$service->nama_pemohon} ({$desaLabel})\n".
                "• Jalur Desa: Dilewati (berkas fisik diverifikasi langsung)\n".
                "• Status: {$modeLabel}",
        ];
    }

    protected function sendCitizenReceipt(PublicService $service, string $phone, string $mode): void
    {
        try {
            $regionName = appProfile()->full_region_name ?: 'Kecamatan';
            $baseUrl = rtrim((string) app(ApplicationProfileService::class)->getPublicUrl(), '/');
            $trackUrl = "{$baseUrl}/layanan?q={$service->tracking_code}";

            if ($mode === 'selesai') {
                $msg = "Terima kasih telah berkunjung ke Kantor *{$regionName}*.\n\n".
                    "Permohonan tatap muka *{$service->jenis_layanan}* Anda telah *SELESAI* diproses.\n".
                    "• Kode arsip: *{$service->tracking_code}*\n\n".
                    "Bantu kami menjadi lebih baik dengan mengisi penilaian singkat layanan:\n{$trackUrl}";
            } elseif ($mode === 'acc_camat') {
                $msg = "Berkas tatap muka *{$service->jenis_layanan}* Anda di *{$regionName}* telah *diverifikasi petugas* dan sedang menunggu *ACC / tanda tangan Camat*.\n\n".
                    "• Kode tracking: *{$service->tracking_code}*\n".
                    "• Pantau status: {$trackUrl}\n\n".
                    'Kami akan mengabari otomatis lewat WhatsApp begitu surat selesai.';
            } else {
                $msg = "Berkas tatap muka *{$service->jenis_layanan}* Anda di *{$regionName}* telah tercatat dan sedang diproses.\n\n".
                    "• Kode tracking: *{$service->tracking_code}*\n".
                    "• Pantau status: {$trackUrl}";
            }

            WhatsAppManager::driver()->sendMessage($phone, $msg);
        } catch (\Throwable $e) {
            Log::warning('[WalkInLoketService] Gagal kirim resi WA warga: '.$e->getMessage());
        }
    }

    protected function resolveMasterLayanan(mixed $id, string $query): ?MasterLayanan
    {
        if (! empty($id) && is_numeric($id)) {
            return MasterLayanan::find((int) $id);
        }

        $q = strtolower(trim($query));
        if ($q === '') {
            return null;
        }

        $exact = MasterLayanan::whereRaw('LOWER(nama_layanan) = ?', [$q])->first();
        if ($exact) {
            return $exact;
        }

        return MasterLayanan::whereRaw('LOWER(nama_layanan) LIKE ?', ['%'.$q.'%'])
            ->orderBy('urutan')
            ->first();
    }

    protected function resolveDesa(mixed $id, string $query): ?Desa
    {
        if (! empty($id) && is_numeric($id)) {
            return Desa::find((int) $id);
        }

        $q = strtolower(trim(preg_replace('/^desa\s+/i', '', $query) ?? ''));
        if ($q === '') {
            return null;
        }

        $exact = Desa::whereRaw('LOWER(nama_desa) = ?', [$q])->first();
        if ($exact) {
            return $exact;
        }

        return Desa::whereRaw('LOWER(nama_desa) LIKE ?', ['%'.$q.'%'])->first();
    }
}
