<?php

namespace App\Services\WhatsApp;

use App\Models\Desa;
use App\Models\PublicService;
use App\Models\PublicServiceAttachment;
use App\Models\WhatsappSession;
use App\Traits\HasWhatsAppNotifications;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ComplaintHandler
{
    use HasWhatsAppNotifications;

    public const STATE_NAME = 'WAITING_COMPLAINT_NAME';

    public const STATE_DESA = 'WAITING_COMPLAINT_DESA';

    public const STATE_CONTENT = 'WAITING_COMPLAINT_CONTENT';

    public static function isComplaintState(?string $state): bool
    {
        return in_array($state, [
            self::STATE_NAME,
            self::STATE_DESA,
            self::STATE_CONTENT,
            'WAITING_COMPLAINT_WA',
            'WAITING_COMPLAINT_CATEGORY',
        ], true);
    }

    /**
     * Initiate direct WhatsApp complaint flow (saves directly to DB without forcing web form).
     */
    public function initiate(string $phone, string $category = 'pengaduan'): array
    {
        $session = WhatsappSession::getOrCreate($phone);
        $session->setTempValue('submission_category', $category);

        return [
            'success' => true,
            'intent' => 'complaint_initiate',
            'reply' => "*LAYANAN PENGADUAN MASYARAKAT*\n\n".
                "Silakan pilih saluran pengaduan Anda:\n\n".
                "1. *Aduan Resmi Kecamatan* (langsung dicatat di chat WA ini)\n".
                "Untuk memulai, silakan *ketik Nama Lengkap Anda* atau ketik *ANONIM* jika ingin identitas dirahasiakan.\n\n".
                "2. *Aduan Tingkat Kabupaten (HALO SAE)*\n".
                "Ketik *2* untuk info WhatsApp Bot Kabupaten Probolinggo.\n\n".
                '_(Ketik BATAL untuk membatalkan)_',
            'state_update' => self::STATE_NAME,
        ];
    }

    /**
     * Step 1: Receive reporter name (or ANONIM) -> ask for Desa.
     */
    public function handleName(WhatsappSession $session, string $message): array
    {
        $messageTrim = trim($message);
        $messageLower = strtolower($messageTrim);

        if (in_array($messageLower, ['tidak', 'batal', 'cancel', 'no', '0', 'menu', 'kembali'], true)) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'complaint_cancelled',
                'reply' => "Pengaduan dibatalkan.\nKetik *MENU* atau *0* untuk kembali ke Menu Utama.",
                'state_update' => null,
            ];
        }

        if ($messageTrim === '1') {
            return [
                'success' => true,
                'intent' => 'complaint_ask_name',
                'reply' => "Baik, silakan ketik *Nama Lengkap* Anda (atau ketik *ANONIM* jika ingin dirahasiakan).\n\n_(Ketik BATAL untuk membatalkan)_",
                'state_update' => self::STATE_NAME,
            ];
        }

        if ($messageTrim === '2') {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'complaint_halo_sae',
                'reply' => "*Aduan Resmi Tingkat Kabupaten (HALO SAE)*\n\n".
                    "Silakan hubungi WhatsApp Bot resmi Kabupaten Probolinggo:\n".
                    "https://wa.me/6282131001001 (0821-3100-1001)\n\n".
                    'Ketik *MENU* atau *0* untuk kembali ke layanan Kecamatan.',
                'state_update' => null,
            ];
        }

        $isAnon = in_array($messageLower, ['anonim', 'anonymous', 'rahasia'], true);
        $session->setTempValue('complaint_name', $isAnon ? 'ANONIM' : $messageTrim);
        $session->setTempValue('complaint_privacy', $isAnon ? PublicService::PRIVACY_ANONIM : PublicService::PRIVACY_NORMAL);

        return [
            'success' => true,
            'intent' => 'complaint_name_received',
            'reply' => ($isAnon ? "Baik, identitas Anda akan kami *rahasiakan (ANONIM)*.\n\n" : "Terima kasih Bapak/Ibu *{$messageTrim}*.\n\n").
                "Langkah 2/3: Kejadian/aduan ini berada di *Desa mana*?\n".
                "Ketik nama desanya (contoh: *Bago*, *Besuk Agung*, *Sindetlami*), atau ketik *LEWATI* jika umum/luar desa.\n\n".
                '_(Ketik BATAL untuk membatalkan)_',
            'state_update' => self::STATE_DESA,
        ];
    }

    /**
     * Step 2: Receive Desa name -> ask for complaint details (+ optional photo).
     */
    public function handleDesa(WhatsappSession $session, string $message): array
    {
        $messageTrim = trim($message);
        $messageLower = strtolower($messageTrim);

        if (in_array($messageLower, ['batal', 'cancel', '0', 'menu'], true)) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'complaint_cancelled',
                'reply' => "Pengaduan dibatalkan.\nKetik *MENU* untuk kembali ke Menu Utama.",
                'state_update' => null,
            ];
        }

        $desaId = null;
        $desaName = 'Umum / Kecamatan';

        if (! in_array($messageLower, ['lewati', 'skip', '-', 'umum', 'tidak tahu'], true)) {
            $cleanQuery = trim((string) preg_replace('/^desa\s+/iu', '', $messageTrim));
            $desa = Desa::whereRaw('LOWER(nama_desa) LIKE ?', ['%'.strtolower($cleanQuery).'%'])->first();
            if ($desa) {
                $desaId = $desa->id;
                $desaName = 'Desa '.$desa->nama_desa;
            } else {
                $desaName = $messageTrim;
            }
        }

        $session->setTempValue('complaint_desa_id', $desaId);
        $session->setTempValue('complaint_desa_label', $desaName);

        return [
            'success' => true,
            'intent' => 'complaint_desa_received',
            'reply' => "Lokasi dicatat: *{$desaName}*.\n\n".
                "Langkah 3/3: Silakan tuliskan *isi pengaduan/laporan Anda* secara jelas (boleh disertai *1 foto bukti* dengan keterangan/caption).\n\n".
                '_(Ketik BATAL untuk membatalkan)_',
            'state_update' => self::STATE_CONTENT,
        ];
    }

    /**
     * Step 3: Save complaint directly to public_services, compute SHA-256 hash, notify operator/pimpinan.
     */
    public function handleContent(WhatsappSession $session, string $message, ?string $mediaPath = null, bool $hasMedia = false): array
    {
        $uraian = trim($message);
        $messageLower = strtolower($uraian);

        if (in_array($messageLower, ['batal', 'cancel', '0', 'menu'], true)) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'complaint_cancelled',
                'reply' => "Pengaduan dibatalkan.\nKetik *MENU* untuk kembali ke Menu Utama.",
                'state_update' => null,
            ];
        }

        if (mb_strlen($uraian) < 8 && ! $hasMedia) {
            return [
                'success' => true,
                'intent' => 'complaint_content_too_short',
                'reply' => "Mohon tuliskan isi pengaduan lebih jelas (minimal beberapa kata) agar petugas dapat menindaklanjuti dengan tepat.\n\n_(Ketik BATAL untuk membatalkan)_",
                'state_update' => self::STATE_CONTENT,
            ];
        }

        if ($uraian === '' && $hasMedia) {
            $uraian = '[Laporan disertai foto bukti melalui WhatsApp]';
        }

        $name = (string) ($session->getTempValue('complaint_name') ?: 'Warga (WhatsApp)');
        $privacy = (string) ($session->getTempValue('complaint_privacy') ?: PublicService::PRIVACY_NORMAL);
        $desaId = $session->getTempValue('complaint_desa_id');
        $desaLabel = (string) ($session->getTempValue('complaint_desa_label') ?: 'Umum');
        $phone = $session->phone;

        $classification = PublicService::classifyComplaintText($uraian);
        if ($classification['is_sensitive'] && $privacy === PublicService::PRIVACY_NORMAL) {
            $privacy = PublicService::PRIVACY_RAHASIA;
        }

        $fullUraian = ($desaId === null && $desaLabel !== 'Umum' && $desaLabel !== 'Umum / Kecamatan')
            ? "[Lokasi: {$desaLabel}] {$uraian}"
            : $uraian;

        $service = PublicService::create([
            'uuid' => (string) Str::uuid(),
            'nama_pemohon' => $privacy === PublicService::PRIVACY_ANONIM ? 'ANONIM' : $name,
            'desa_id' => $desaId,
            'jenis_layanan' => 'Pengaduan Masyarakat (WhatsApp)',
            'uraian' => $fullUraian,
            'whatsapp' => $phone,
            'is_agreed' => true,
            'status' => PublicService::STATUS_MENUNGGU,
            'category' => PublicService::CATEGORY_PENGADUAN,
            'source' => 'whatsapp',
            'privacy_type' => $privacy,
            'urgency' => $classification['urgency'],
            'is_sensitive' => $classification['is_sensitive'],
        ]);

        // Save optional photo attachment in private/pengaduan/{YYYY}/{MM}/{id}/ with SHA-256 hash
        if ($hasMedia && $mediaPath) {
            $this->attachWhatsAppMedia($service, $mediaPath);
        }

        $session->clear();

        // Notify Operator(s) or Pimpinan (if sensitive)
        try {
            $this->sendToOperator($service);
        } catch (\Throwable $e) {
            Log::warning('[ComplaintHandler] Gagal kirim notifikasi operator: '.$e->getMessage());
        }

        $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');
        $trackUrl = $baseUrl.'/layanan?q='.$service->tracking_code;

        if ($service->is_sensitive) {
            $reply = "*LAPORAN TERCATAT — JALUR RAHASIA PIMPINAN*\n\n".
                "Terima kasih Bapak/Ibu. Laporan Anda sudah kami catat secara *RAHASIA* (identitas Anda dilindungi) dan langsung diteruskan ke *Pimpinan Kecamatan* untuk ditelaah.\n\n".
                "• PIN Lacak: *{$service->tracking_code}*\n".
                "• Lokasi: {$desaLabel}\n\n".
                "Karena dugaan ini menyangkut kewenangan pengawasan/hukum, Kecamatan siap memfasilitasi penerusannya ke Inspektorat Kabupaten / APH agar ditangani secara independen dan aman.\n\n".
                "Jika Bapak/Ibu juga ingin memantau di tingkat nasional, laporan serupa dapat didaftarkan di SP4N-LAPOR!:\n".
                "https://www.lapor.go.id\n\n".
                "Cek progres: {$trackUrl}";
        } else {
            $urgencyNote = $service->urgency === PublicService::URGENCY_DARURAT
                ? 'Prioritas: *DARURAT* (segera diteruskan ke petugas)'
                : 'Estimasi tindak lanjut awal: maksimal *2x24 jam*';

            $reply = "*PENGADUAN BERHASIL DICATAT*\n\n".
                "Terima kasih, laporan Anda telah resmi masuk ke sistem kami.\n\n".
                "• PIN Lacak: *{$service->tracking_code}*\n".
                "• Lokasi: {$desaLabel}\n".
                "• {$urgencyNote}\n\n".
                "Simpan PIN di atas untuk memantau perkembangan dengan mengetik *STATUS* di chat ini atau melalui:\n".
                "{$trackUrl}\n\n".
                'Petugas kami akan segera menanggapi dan menghubungi Anda melalui WhatsApp ini.';
        }

        return [
            'success' => true,
            'intent' => 'complaint_recorded',
            'reply' => $reply,
            'state_update' => null,
        ];
    }

    /**
     * Backward compatibility for legacy sessions stuck in WA/CATEGORY states.
     */
    public function handleWhatsApp(WhatsappSession $session, string $message): array
    {
        return $this->handleDesa($session, $message);
    }

    public function handleCategory(WhatsappSession $session, string $message): array
    {
        return $this->handleContent($session, $message);
    }

    protected function attachWhatsAppMedia(PublicService $service, string $mediaPath): void
    {
        try {
            $bytes = app(WaMediaDownloader::class)->fetchBytes($mediaPath);
            if (! $bytes || strlen($bytes) > 5 * 1024 * 1024) {
                return;
            }

            $mime = 'application/octet-stream';
            $ext = 'jpg';
            $imgInfo = @getimagesizefromstring($bytes);
            if ($imgInfo !== false && ! empty($imgInfo['mime'])) {
                $mime = strtolower((string) $imgInfo['mime']);
                $ext = match ($mime) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
            } elseif (str_starts_with($bytes, '%PDF-')) {
                $mime = 'application/pdf';
                $ext = 'pdf';
            } else {
                return;
            }

            $destDir = 'private/pengaduan/'.now('Asia/Jakarta')->format('Y/m').'/'.$service->id;
            $destRel = $destDir.'/pelapor_'.Str::uuid()->toString().'.'.$ext;

            Storage::disk('local')->put($destRel, $bytes);
            $sha256 = hash('sha256', $bytes);

            PublicServiceAttachment::create([
                'public_service_id' => $service->id,
                'label' => 'Foto Bukti WhatsApp',
                'file_path' => $destRel,
                'original_name' => 'wa_bukti.'.$ext,
                'file_type' => $mime,
                'file_sha256' => $sha256,
                'uploaded_by_role' => 'pelapor',
            ]);

            $service->update(['file_path_1' => $destRel]);
        } catch (\Throwable $e) {
            Log::warning('[ComplaintHandler] Gagal simpan media WA: '.$e->getMessage());
        }
    }
}
