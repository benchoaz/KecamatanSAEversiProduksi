<?php

namespace App\Services\WhatsApp;

use App\Models\Desa;
use App\Models\DesaServiceOperator;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Models\UmkmAdminLog;
use App\Models\UmkmBlastCampaign;
use App\Models\WahaN8nSetting;
use App\Models\WhatsappSession;
use App\Models\WorkDirectory;
use App\Services\UmkmBlastingService;
use App\Services\UmkmPhotoStudioService;
use App\Services\Wilayah\DesaMatcherService;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class JasaRegistrationBotHandler
{
    public const STATE_NAMA_DESA = 'JASA_REG_NAMA_DESA';

    public const STATE_JENIS_TARIF = 'JASA_REG_JENIS_TARIF';

    public const STATE_FOTO = 'JASA_REG_FOTO';

    public const STATE_CONFIRM = 'JASA_REG_CONFIRM';

    public const STATE_EXISTING = 'JASA_REG_EXISTING';

    public const STATE_DELETE_CONFIRM = 'JASA_REG_DELETE_CONFIRM';

    private const MAX_IMAGE_BYTES = 5242880; // 5 MB

    private const BLOCKED_KEYWORDS = [
        'judi', 'slot', 'togel', 'pinjol', 'pijat plus', 'plus-plus', 'plus plus',
        'prostitusi', 'bo ', 'open bo', 'escort', 'narkoba', 'sabu', 'ganja',
        'asusila', 'mesum', 'bugil', 'vcs', 'sex',
    ];

    public static function isJasaState(?string $state): bool
    {
        return is_string($state) && str_starts_with($state, 'JASA_REG_');
    }

    /**
     * Initiate the guided WhatsApp service-provider registration flow.
     */
    public function initiate(string $phone, WhatsappSession $session): array
    {
        $existing = $this->findWorkByPhone($phone, ['active', 'pending']);

        if ($existing) {
            if ($existing->status === 'pending') {
                $session->clear();

                return [
                    'success' => true,
                    'intent' => 'jasa_reg_pending_exists',
                    'reply' => "⏳ *PENDAFTARAN MASIH DIVERIFIKASI*\n\n".
                        "Pendaftaran jasa Anda (*{$existing->display_name} — {$existing->job_title}*, Desa ".$this->cleanDesaLabel($existing->service_area).") sedang menunggu verifikasi Operator Layanan Desa / Admin Kecamatan.\n\n".
                        'Anda akan menerima notifikasi WhatsApp setelah ditinjau. Ketik *HAPUS JASA* jika ingin membatalkan.',
                    'state_update' => null,
                ];
            }

            $session->updateState(self::STATE_EXISTING, [
                'work_id' => $existing->id,
                'display_name' => $existing->display_name,
                'job_title' => $existing->job_title,
            ]);

            $statusLabel = $existing->is_on_holiday ? '🔴 Libur' : '🟢 Buka';

            return [
                'success' => true,
                'intent' => 'jasa_reg_existing',
                'reply' => "🔧 *JASA ANDA SUDAH TERDAFTAR*\n\n".
                    "• Nama: *{$existing->display_name}*\n".
                    "• Keahlian: *{$existing->job_title}*\n".
                    '• Area: Desa '.$this->cleanDesaLabel($existing->service_area)."\n".
                    "• Status: *{$statusLabel}*\n\n".
                    "Pilih tindakan:\n".
                    "1️⃣ Ketik *1* atau *BUKA* / *LIBUR* untuk ubah status siap terima kerja\n".
                    "2️⃣ Ketik *2* atau *HAPUS JASA* untuk menonaktifkan dari direktori publik (UU PDP)\n\n".
                    '_Ketik MENU untuk kembali._',
                'state_update' => self::STATE_EXISTING,
            ];
        }

        $session->updateState(self::STATE_NAMA_DESA, []);

        return [
            'success' => true,
            'intent' => 'jasa_reg_start',
            'reply' => "🔧 *DAFTAR JASA & TENAGA AHLI VIA WHATSAPP*\n".
                "Tidak perlu buka website — cukup ikuti 4 langkah singkat.\n\n".
                "*Langkah 1/4 — Nama & Desa/Area Layanan*\n".
                "Kirim dengan format:\n".
                "`Nama Anda - Nama Desa`\n\n".
                "Contoh:\n".
                "_Pak Slamet - Desa Bago_\n\n".
                "🔒 _Demi keamanan, nomor kontak yang ditampilkan otomatis menggunakan nomor WhatsApp Anda ini._\n".
                '_Ketik BATAL kapan saja untuk membatalkan._',
            'state_update' => self::STATE_NAMA_DESA,
        ];
    }

    /**
     * Initiate deletion / withdrawal of public consent (UU PDP).
     */
    public function initiateDelete(string $phone, WhatsappSession $session): array
    {
        $existing = $this->findWorkByPhone($phone, ['active', 'pending']);
        if (! $existing) {
            return [
                'success' => true,
                'intent' => 'jasa_reg_delete_not_found',
                'reply' => "Nomor WhatsApp Anda belum memiliki data jasa aktif atau menunggu verifikasi.\n\nKetik *MENU* untuk kembali.",
                'state_update' => null,
            ];
        }

        $session->updateState(self::STATE_DELETE_CONFIRM, [
            'work_id' => $existing->id,
            'display_name' => $existing->display_name,
            'job_title' => $existing->job_title,
        ]);

        return [
            'success' => true,
            'intent' => 'jasa_reg_delete_confirm',
            'reply' => "⚠️ *KONFIRMASI PENARIKAN DATA JASA*\n\n".
                "Anda akan menonaktifkan dan menghapus persetujuan tampil publik untuk:\n".
                "• *{$existing->display_name}* — {$existing->job_title}\n\n".
                "Setelah dikonfirmasi, nomor Anda akan segera *dihapus dari pencarian WhatsApp & Website*.\n\n".
                'Balas *YA* untuk menonaktifkan, atau *BATAL* untuk membatalkan.',
            'state_update' => self::STATE_DELETE_CONFIRM,
        ];
    }

    /**
     * Route active JASA_REG_* states.
     */
    public function handleState(
        WhatsappSession $session,
        string $message,
        ?string $mediaPath = null,
        bool $hasMedia = false
    ): array {
        $trimmed = trim($message);
        $lower = strtolower($trimmed);

        $isFotoStep = $session->state === self::STATE_FOTO;
        $isConfirmStep = in_array($session->state, [self::STATE_CONFIRM, self::STATE_DELETE_CONFIRM], true);
        if (app(CancelIntentDetector::class)->isCancel($trimmed, "Pendaftaran/Pengelolaan Jasa ({$session->state})", [
            'has_media' => $hasMedia || ($mediaPath !== null && trim($mediaPath) !== ''),
            'allow_simple_no' => $isConfirmStep,
            'skip_words' => $isFotoStep ? ['lewati', 'skip', 'tidak', 'belum', 'nanti', 'tanpa foto', 'ga ada', 'gak ada'] : [],
        ])) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'jasa_reg_cancel',
                'reply' => "Proses pendaftaran/pengelolaan jasa dibatalkan.\n\nKetik *MENU* untuk layanan lainnya.",
                'state_update' => null,
            ];
        }

        if (in_array($lower, ['menu', '0'], true)) {
            $session->clear();

            return app(IntentHandler::class)->handle($session->phone, 'menu');
        }

        return match ($session->state) {
            self::STATE_EXISTING => $this->handleExistingChoice($session, $lower),
            self::STATE_DELETE_CONFIRM => $this->handleDeleteConfirm($session, $lower),
            self::STATE_NAMA_DESA => $this->handleNamaDesa($session, $trimmed),
            self::STATE_JENIS_TARIF => $this->handleJenisTarif($session, $trimmed),
            self::STATE_FOTO => $this->handleFoto($session, $lower, $mediaPath, $hasMedia),
            self::STATE_CONFIRM => $this->handleConfirm($session, $trimmed, $lower),
            default => $this->initiate($session->phone, $session),
        };
    }

    protected function handleExistingChoice(WhatsappSession $session, string $lower): array
    {
        if (in_array($lower, ['buka', 'libur'], true)) {
            $session->clear();

            return app(OwnerHandler::class)->toggleHolidayStatus($session->phone, $lower);
        }

        if ($lower === '1') {
            $temp = $session->temp_data ?? [];
            $work = ! empty($temp['work_id']) ? WorkDirectory::find($temp['work_id']) : null;
            $next = ($work && $work->is_on_holiday) ? 'buka' : 'libur';
            $session->clear();

            return app(OwnerHandler::class)->toggleHolidayStatus($session->phone, $next);
        }

        if ($lower === '2' || str_contains($lower, 'hapus') || str_contains($lower, 'nonaktif')) {
            return $this->initiateDelete($session->phone, $session);
        }

        return [
            'success' => true,
            'intent' => 'jasa_reg_existing_retry',
            'reply' => 'Balas *1* (Ubah Buka/Libur), *2* (Hapus/Nonaktifkan Jasa), atau *MENU* untuk kembali.',
            'state_update' => self::STATE_EXISTING,
        ];
    }

    protected function handleDeleteConfirm(WhatsappSession $session, string $lower): array
    {
        if (! in_array($lower, ['hapus'], true) && ! app(CancelIntentDetector::class)->isConfirm($lower, 'Konfirmasi nonaktifkan/hapus data jasa')) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'jasa_reg_delete_cancelled',
                'reply' => "Penonaktifan jasa dibatalkan. Data Anda tetap aman.\n\nKetik *MENU* untuk kembali.",
                'state_update' => null,
            ];
        }

        $temp = $session->temp_data ?? [];
        $work = ! empty($temp['work_id']) ? WorkDirectory::find($temp['work_id']) : null;

        if ($work) {
            $work->update([
                'status' => 'inactive',
                'consent_public' => false,
            ]);
            $this->withdrawLinkedJasaPromotions($session->phone);
        }

        $regionLabel = appProfile()?->full_region_name ?: 'Kecamatan';
        $session->clear();

        return [
            'success' => true,
            'intent' => 'jasa_reg_deleted',
            'reply' => "✅ *DATA JASA DINONAKTIFKAN*\n\n".
                "Persetujuan tampil publik Anda telah dicabut dan jasa Anda (beserta draf/jadwal promosi medsos terkait) sudah dinonaktifkan dari pencarian WhatsApp maupun Website {$regionLabel}.\n\n".
                'Ketik *DAFTAR JASA* kapan saja bila ingin mendaftar ulang, atau *MENU* untuk layanan lain.',
            'state_update' => null,
        ];
    }

    protected function handleNamaDesa(WhatsappSession $session, string $message): array
    {
        if ($message === '' || $message === '[PHOTO_UPLOAD]') {
            return [
                'success' => true,
                'intent' => 'jasa_reg_nama_retry',
                'reply' => "Mohon ketik *Nama Anda* dan *Nama Desa*.\n\nContoh:\n_Pak Slamet - Desa Bago_",
                'state_update' => self::STATE_NAMA_DESA,
            ];
        }

        if ($this->containsBlockedKeyword($message)) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'jasa_reg_blocked',
                'reply' => 'Maaf, teks yang dikirim mengandung kata yang tidak diizinkan dalam direktori layanan resmi '.(appProfile()->full_region_name ?: 'Kecamatan').'. Pendaftaran dibatalkan.',
                'state_update' => null,
            ];
        }

        $existingTemp = $session->temp_data ?? [];
        [$displayName, $desa] = $this->parseNamaAndDesa($message);

        // Fast-path: user previously gave their name without desa and now replies with a short desa name
        $pendingName = trim((string) ($existingTemp['pending_display_name'] ?? ''));
        $isShortNonQuestion = ! str_contains($message, '?') && count(preg_split('/\s+/u', trim($message)) ?: []) <= 3;
        if ($desa === '' && $pendingName !== '' && $isShortNonQuestion) {
            $desaCandidate = trim((string) preg_replace('/^desa\s+/iu', '', $message));
            if ($desaCandidate !== '' && mb_strlen($desaCandidate) >= 2 && mb_strlen($desaCandidate) <= 60) {
                $displayName = $pendingName;
                $desa = $desaCandidate;
            }
        }

        // Conversational AI layer for natural phrasing, questions, or multi-slot inputs
        $hasStructuredDash = (bool) preg_match('/\S\s*-\s*\S/u', $message);
        if ((! $hasStructuredDash || str_contains($message, '?')) && ($desa === '' || str_contains($message, '?'))) {
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_JASA,
                'Langkah 1/4 — Nama & Desa',
                $message,
                $existingTemp
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    $session->clear();

                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_cancel',
                        'reply' => "Proses pendaftaran/pengelolaan jasa dibatalkan.\n\nKetik *MENU* untuk layanan lainnya.",
                        'state_update' => null,
                    ];
                }

                if ($ai['intent'] === 'ABUSIVE') {
                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_moderated',
                        'reply' => app(ContentModerationGuard::class)->politeWarning(),
                        'state_update' => self::STATE_NAMA_DESA,
                    ];
                }

                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    $hint = $pendingName !== ''
                        ? "Untuk melanjutkan, cukup balas *nama desanya saja* untuk *{$pendingName}*."
                        : 'Untuk melanjutkan *Langkah 1/4*, silakan sebutkan *Nama Anda* dan *Nama Desa* (boleh langsung cerita santai).';

                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_qa_step1',
                        'reply' => $ai['reply_to_question']."\n\n{$hint}",
                        'state_update' => self::STATE_NAMA_DESA,
                    ];
                }

                if (in_array($ai['intent'], ['PROVIDE_DATA', 'REVISE'], true) && ! empty($ai['extracted'])) {
                    $ex = $ai['extracted'];
                    if (! empty($ex['display_name'])) {
                        $displayName = (string) $ex['display_name'];
                    } elseif ($pendingName !== '') {
                        $displayName = $pendingName;
                    }
                    if (! empty($ex['service_area'])) {
                        $desa = (string) $ex['service_area'];
                    }

                    // Multi-slot jump: citizen gave Name + Desa + Job Title all in 1 natural message!
                    if ($displayName !== '' && $desa !== '' && ! empty($ex['job_title'])) {
                        $jobTitle = Str::limit((string) $ex['job_title'], 100, '');
                        $description = Str::limit((string) ($ex['short_description'] ?? ''), 400, '');
                        if ($this->containsBlockedKeyword($jobTitle.' '.$description)) {
                            $session->clear();

                            return [
                                'success' => true,
                                'intent' => 'jasa_reg_blocked',
                                'reply' => 'Maaf, jenis jasa tersebut melanggar ketentuan direktori layanan resmi Pemerintah '.(appProfile()->full_region_name ?: 'Kecamatan').'. Pendaftaran dibatalkan.',
                                'state_update' => null,
                            ];
                        }

                        $matcher = app(DesaMatcherService::class);
                        $match = $matcher->match($desa);
                        if ($match['matched'] && $match['desa'] !== null) {
                            $desa = $match['desa']->nama_desa;
                        } elseif ($matcher->hasKnownDesas()) {
                            $existingTemp['pending_display_name'] = Str::limit($displayName, 100, '');
                            $existingTemp['pending_draft_job_title'] = $jobTitle;
                            $existingTemp['pending_draft_description'] = $description;
                            $existingTemp['pending_draft_price'] = isset($ex['price']) && (float) $ex['price'] > 0 ? (float) $ex['price'] : null;
                            $session->updateState(self::STATE_NAMA_DESA, $existingTemp);

                            return [
                                'success' => true,
                                'intent' => 'jasa_reg_desa_outside',
                                'reply' => $matcher->buildOutsideVillageRegistrationReply(
                                    $match['cleaned_input'] ?: $desa,
                                    'Direktori Jasa & Tenaga Ahli',
                                    'Nama Anda - Nama Desa',
                                    $match['suggested_names']
                                ),
                                'state_update' => self::STATE_NAMA_DESA,
                            ];
                        }

                        $price = isset($ex['price']) && (float) $ex['price'] > 0 ? (float) $ex['price'] : null;
                        [$category, $jobType] = $this->mapCategoryAndType($jobTitle.' '.$description);

                        $temp = [
                            'display_name' => Str::limit($displayName, 100, ''),
                            'service_area' => Str::limit($desa, 80, ''),
                            'job_title' => $jobTitle,
                            'job_category' => $category,
                            'job_type' => $jobType,
                            'price' => $price,
                            'short_description' => $description,
                        ];
                        $session->updateState(self::STATE_FOTO, $temp);

                        $priceLabel = $price !== null && $price > 0
                            ? 'Mulai Rp '.number_format($price, 0, ',', '.')
                            : 'Nego / Kesepakatan';

                        return [
                            'success' => true,
                            'intent' => 'jasa_reg_multislot_step3',
                            'reply' => "Tercatat lengkap Bapak/Ibu:\n".
                                "• Nama: *{$temp['display_name']}* (Desa ".$this->cleanDesaLabel($temp['service_area']).")\n".
                                "• Jasa: *{$temp['job_title']}* — *{$priceLabel}*\n".
                                ($description !== '' ? "• Keterangan: {$description}\n" : '').
                                "\n*Langkah 3/4 — Foto Kerja / Alat (Opsional)*\n".
                                'Silakan kirim *1 foto kerja/alat* di chat ini, atau ketik *LEWATI* jika belum ada foto.',
                            'state_update' => self::STATE_FOTO,
                        ];
                    }
                }
            }
        }

        if ($displayName === '' || mb_strlen($displayName) < 2) {
            return [
                'success' => true,
                'intent' => 'jasa_reg_nama_retry',
                'reply' => "Nama terlalu pendek. Mohon kirim dengan format:\n`Nama Anda - Nama Desa`\n\nContoh:\n_Pak Slamet - Desa Bago_",
                'state_update' => self::STATE_NAMA_DESA,
            ];
        }

        if ($desa === '') {
            $existingTemp['pending_display_name'] = Str::limit($displayName, 100, '');
            $session->updateState(self::STATE_NAMA_DESA, $existingTemp);

            $samples = appProfile()->sampleDesaNames(2);
            $sampleA = $samples[0] ?? 'Sukamaju';
            $sampleB = $samples[1] ?? 'Mekarjaya';

            return [
                'success' => true,
                'intent' => 'jasa_reg_desa_retry',
                'reply' => "Nama *{$displayName}* sudah kami simpan. Sekarang cukup balas *nama desanya saja* (contoh: _{$sampleA}_ atau _Desa {$sampleB}_).\n\n".
                    '_Atau kirim ulang keduanya dengan format: '.$displayName.' - Nama Desa._',
                'state_update' => self::STATE_NAMA_DESA,
            ];
        }

        $matcher = app(DesaMatcherService::class);
        $desaMatch = $matcher->match($desa);
        if ($desaMatch['matched'] && $desaMatch['desa'] !== null) {
            $desa = $desaMatch['desa']->nama_desa;
        } elseif ($matcher->hasKnownDesas()) {
            $existingTemp['pending_display_name'] = Str::limit($displayName, 100, '');
            $session->updateState(self::STATE_NAMA_DESA, $existingTemp);

            return [
                'success' => true,
                'intent' => 'jasa_reg_desa_outside',
                'reply' => $matcher->buildOutsideVillageRegistrationReply(
                    $desaMatch['cleaned_input'] ?: $desa,
                    'Direktori Jasa & Tenaga Ahli',
                    'Nama Anda - Nama Desa',
                    $desaMatch['suggested_names']
                ),
                'state_update' => self::STATE_NAMA_DESA,
            ];
        }

        $draftJobTitle = trim((string) ($existingTemp['pending_draft_job_title'] ?? ''));
        if ($draftJobTitle !== '') {
            $description = Str::limit((string) ($existingTemp['pending_draft_description'] ?? ''), 400, '');
            $price = isset($existingTemp['pending_draft_price']) && (float) $existingTemp['pending_draft_price'] > 0
                ? (float) $existingTemp['pending_draft_price']
                : null;
            [$category, $jobType] = $this->mapCategoryAndType($draftJobTitle.' '.$description);

            $temp = [
                'display_name' => Str::limit($displayName, 100, ''),
                'service_area' => Str::limit($desa, 80, ''),
                'job_title' => $draftJobTitle,
                'job_category' => $category,
                'job_type' => $jobType,
                'price' => $price,
                'short_description' => $description,
            ];
            $session->updateState(self::STATE_FOTO, $temp);
            $priceLabel = $price !== null && $price > 0
                ? 'Mulai Rp '.number_format($price, 0, ',', '.')
                : 'Nego / Kesepakatan';

            return [
                'success' => true,
                'intent' => 'jasa_reg_multislot_step3',
                'reply' => "Tercatat lengkap Bapak/Ibu:\n".
                    "• Nama: *{$temp['display_name']}* (Desa ".$this->cleanDesaLabel($temp['service_area']).")\n".
                    "• Jasa: *{$temp['job_title']}* — *{$priceLabel}*\n".
                    ($description !== '' ? "• Keterangan: {$description}\n" : '').
                    "\n*Langkah 3/4 — Foto Kerja / Alat (Opsional)*\n".
                    'Silakan kirim *1 foto kerja/alat* di chat ini, atau ketik *LEWATI* jika belum ada foto.',
                'state_update' => self::STATE_FOTO,
            ];
        }

        $temp = [
            'display_name' => Str::limit($displayName, 100, ''),
            'service_area' => Str::limit($desa, 80, ''),
        ];
        $session->updateState(self::STATE_JENIS_TARIF, $temp);

        return [
            'success' => true,
            'intent' => 'jasa_reg_step2',
            'reply' => "Tercatat: *{$temp['display_name']}* (Desa ".$this->cleanDesaLabel($temp['service_area']).").\n\n".
                "*Langkah 2/4 — Jenis Jasa, Tarif & Keahlian*\n".
                "Kirim dengan format:\n".
                "`Jenis Jasa - Tarif Estimasi - Keterangan singkat`\n\n".
                "Contoh:\n".
                "_Tukang Bangunan - 120rb/hari - Renovasi rumah & pasang keramik_\n".
                '_(Tarif boleh dikosongkan / tulis nego)_',
            'state_update' => self::STATE_JENIS_TARIF,
        ];
    }

    protected function handleJenisTarif(WhatsappSession $session, string $message): array
    {
        if ($message === '' || $message === '[PHOTO_UPLOAD]') {
            return [
                'success' => true,
                'intent' => 'jasa_reg_jenis_retry',
                'reply' => "Mohon ketik jenis jasa dan keahlian Anda.\n\nContoh:\n_Tukang Bangunan - 120rb/hari - Renovasi & keramik_",
                'state_update' => self::STATE_JENIS_TARIF,
            ];
        }

        if ($this->containsBlockedKeyword($message)) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'jasa_reg_blocked',
                'reply' => 'Maaf, jenis jasa tersebut melanggar ketentuan direktori layanan resmi Pemerintah '.(appProfile()->full_region_name ?: 'Kecamatan').'. Pendaftaran dibatalkan.',
                'state_update' => null,
            ];
        }

        $temp = $session->temp_data ?? [];
        [$jobTitle, $price, $description] = $this->parseJenisTarifDeskripsi($message);

        // Use Conversational AI for natural sentences without "-" or questions
        $hasStructuredDash = (bool) preg_match('/\S\s*-\s*\S/u', $message);
        if (! $hasStructuredDash || str_contains($message, '?')) {
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_JASA,
                'Langkah 2/4 — Jenis Jasa, Tarif & Keahlian',
                $message,
                $temp
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    $session->clear();

                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_cancel',
                        'reply' => "Proses pendaftaran/pengelolaan jasa dibatalkan.\n\nKetik *MENU* untuk layanan lainnya.",
                        'state_update' => null,
                    ];
                }

                if ($ai['intent'] === 'ABUSIVE') {
                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_moderated',
                        'reply' => app(ContentModerationGuard::class)->politeWarning(),
                        'state_update' => self::STATE_JENIS_TARIF,
                    ];
                }

                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_qa_step2',
                        'reply' => $ai['reply_to_question']."\n\nUntuk melanjutkan *Langkah 2/4*, silakan sebutkan *jenis jasa, perkiraan tarif, dan keahlian singkat Anda*.",
                        'state_update' => self::STATE_JENIS_TARIF,
                    ];
                }

                if (in_array($ai['intent'], ['PROVIDE_DATA', 'REVISE'], true) && ! empty($ai['extracted'])) {
                    $ex = $ai['extracted'];
                    if (! empty($ex['display_name'])) {
                        $temp['display_name'] = Str::limit((string) $ex['display_name'], 100, '');
                    }
                    if (! empty($ex['service_area'])) {
                        $temp['service_area'] = Str::limit((string) $ex['service_area'], 80, '');
                    }
                    if (! empty($ex['job_title'])) {
                        $jobTitle = (string) $ex['job_title'];
                    }
                    if (isset($ex['price'])) {
                        $price = (float) $ex['price'] > 0 ? (float) $ex['price'] : null;
                    }
                    if (! empty($ex['short_description'])) {
                        $description = (string) $ex['short_description'];
                    }
                }
            }
        }

        if ($jobTitle === '' || mb_strlen($jobTitle) < 2) {
            return [
                'success' => true,
                'intent' => 'jasa_reg_jenis_retry',
                'reply' => "Jenis jasa belum jelas. Contoh:\n_Ojek Motor - 10rb - Antar jemput sekitar Besuk_",
                'state_update' => self::STATE_JENIS_TARIF,
            ];
        }

        if ($this->containsBlockedKeyword($jobTitle.' '.$description)) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'jasa_reg_blocked',
                'reply' => 'Maaf, jenis jasa tersebut melanggar ketentuan direktori layanan resmi Pemerintah '.(appProfile()->full_region_name ?: 'Kecamatan').'. Pendaftaran dibatalkan.',
                'state_update' => null,
            ];
        }

        [$category, $jobType] = $this->mapCategoryAndType($jobTitle.' '.$description);

        $temp['job_title'] = Str::limit($jobTitle, 100, '');
        $temp['job_category'] = $category;
        $temp['job_type'] = $jobType;
        $temp['price'] = $price;
        $temp['short_description'] = Str::limit($description, 400, '');

        $session->updateState(self::STATE_FOTO, $temp);

        $priceLabel = $price !== null && $price > 0
            ? 'Mulai Rp '.number_format($price, 0, ',', '.')
            : 'Nego / Kesepakatan';

        return [
            'success' => true,
            'intent' => 'jasa_reg_step3',
            'reply' => "Tercatat:\n".
                "• Jasa: *{$temp['job_title']}* ({$category})\n".
                "• Tarif: *{$priceLabel}*\n\n".
                "*Langkah 3/4 — Foto Kerja / Alat (Opsional)*\n".
                "Kirim *1 foto* contoh hasil kerja atau alat kerja Anda di chat ini.\n\n".
                'Atau ketik *LEWATI* jika belum ada foto.',
            'state_update' => self::STATE_FOTO,
        ];
    }

    protected function handleFoto(
        WhatsappSession $session,
        string $lower,
        ?string $mediaPath,
        bool $hasMedia
    ): array {
        $temp = $session->temp_data ?? [];

        if (in_array($lower, ['lewati', 'skip', 'tidak', 'belum', 'nanti'], true)) {
            $temp['image_path'] = null;
            $session->updateState(self::STATE_CONFIRM, $temp);

            return $this->buildConfirmPrompt($session, $temp);
        }

        if ($mediaPath !== null && trim($mediaPath) !== '') {
            $savedPath = $this->downloadAndStoreGowaImage($mediaPath);
            if ($savedPath !== null) {
                $temp['image_path'] = $savedPath;
                $session->updateState(self::STATE_CONFIRM, $temp);

                return $this->buildConfirmPrompt($session, $temp);
            }

            return [
                'success' => true,
                'intent' => 'jasa_reg_photo_failed',
                'reply' => "Foto belum dapat disimpan (wajib JPG/PNG/WEBP, maks. 5 MB).\n\nSilakan kirim ulang foto, atau ketik *LEWATI* untuk melanjutkan.",
                'state_update' => self::STATE_FOTO,
            ];
        }

        if ($hasMedia) {
            return [
                'success' => true,
                'intent' => 'jasa_reg_photo_unreadable',
                'reply' => "Foto belum terbaca otomatis oleh sistem gateway.\n\nSilakan ketik *LEWATI* untuk melanjutkan pendaftaran.",
                'state_update' => self::STATE_FOTO,
            ];
        }

        return [
            'success' => true,
            'intent' => 'jasa_reg_photo_reminder',
            'reply' => 'Silakan kirim *1 foto kerja/alat* di chat ini, atau ketik *LEWATI* jika belum ada foto.',
            'state_update' => self::STATE_FOTO,
        ];
    }

    protected function buildConfirmPrompt(WhatsappSession $session, array $temp): array
    {
        $priceLabel = ! empty($temp['price']) && (float) $temp['price'] > 0
            ? 'Mulai Rp '.number_format((float) $temp['price'], 0, ',', '.')
            : 'Nego / Kesepakatan';
        $fotoLabel = ! empty($temp['image_path']) ? 'Tersimpan' : 'Belum ada (Kartu Info Jasa dibuat otomatis bila ajukan promo)';
        $desk = ! empty($temp['short_description']) ? $temp['short_description'] : '-';
        $regionLabel = appProfile()?->full_region_name ?: 'Kecamatan';

        return [
            'success' => true,
            'intent' => 'jasa_reg_confirm_prompt',
            'reply' => "*Langkah 4/4 — Persetujuan Publik (UU PDP)*\n\n".
                "• Nama: *{$temp['display_name']}*\n".
                '• Area/Desa: *Desa '.$this->cleanDesaLabel($temp['service_area'])."*\n".
                "• Jasa: *{$temp['job_title']}* ({$temp['job_category']})\n".
                "• Tarif: *{$priceLabel}*\n".
                "• Keterangan: {$desk}\n".
                "• Foto: *{$fotoLabel}*\n".
                "• Kontak WA: *{$session->phone}*\n\n".
                "Apakah Anda *setuju* data dan nomor WhatsApp di atas ditampilkan untuk umum (setelah diverifikasi Admin/Operator {$regionLabel})?\n\n".
                "• Balas *YA* — tampil di Bot WhatsApp & Website Resmi saja\n".
                "• Balas *YA PROMO* — tampil di Bot WA, Website, sekaligus ajukan draf promosi FB, IG & TikTok resmi _(tetap wajib verifikasi Admin/Operator)_\n".
                "• Balas *BATAL* — untuk membatalkan\n\n".
                '_Anda dapat mencabut izin kapan saja dengan mengetik HAPUS JASA._',
            'state_update' => self::STATE_CONFIRM,
        ];
    }

    protected function handleConfirm(WhatsappSession $session, string $trimmed, string $lower): array
    {
        $wantsSocialPromo = (bool) preg_match('/^(?:ya|iya|setuju|ok|oke)\s+(?:promo|promosi|medsos|blast)\b/iu', $trimmed);

        if (! $wantsSocialPromo && ! app(CancelIntentDetector::class)->isConfirm($trimmed, 'Pendaftaran Jasa - konfirmasi persetujuan tampil publik (UU PDP)')) {
            $temp = $session->temp_data ?? [];
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_JASA,
                'Langkah 4/4 — Persetujuan Publik (UU PDP)',
                $trimmed,
                $temp
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    $session->clear();

                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_cancel',
                        'reply' => "Proses pendaftaran/pengelolaan jasa dibatalkan.\n\nKetik *MENU* untuk layanan lainnya.",
                        'state_update' => null,
                    ];
                }

                if ($ai['intent'] === 'ABUSIVE') {
                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_moderated',
                        'reply' => app(ContentModerationGuard::class)->politeWarning(),
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }

                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_qa_confirm',
                        'reply' => $ai['reply_to_question']."\n\nBalas *YA* (WA & Web saja), *YA PROMO* (termasuk ajukan draf medsos), atau *BATAL* untuk membatalkan.",
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }

                if (in_array($ai['intent'], ['REVISE', 'PROVIDE_DATA'], true) && ! empty($ai['extracted'])) {
                    $ex = $ai['extracted'];
                    $updated = false;
                    foreach (['display_name' => 100, 'service_area' => 80, 'job_title' => 100, 'short_description' => 400] as $f => $lim) {
                        if (! empty($ex[$f])) {
                            $val = Str::limit((string) $ex[$f], $lim, '');
                            if (! $this->containsBlockedKeyword($val)) {
                                $temp[$f] = $val;
                                $updated = true;
                            }
                        }
                    }
                    if (isset($ex['price'])) {
                        $temp['price'] = (float) $ex['price'] > 0 ? (float) $ex['price'] : null;
                        $updated = true;
                    }
                    if ($updated) {
                        [$cat, $jType] = $this->mapCategoryAndType(($temp['job_title'] ?? '').' '.($temp['short_description'] ?? ''));
                        $temp['job_category'] = $cat;
                        $temp['job_type'] = $jType;
                        $session->updateState(self::STATE_CONFIRM, $temp);
                        $prompt = $this->buildConfirmPrompt($session, $temp);
                        $prompt['reply'] = "Data sudah diperbarui.\n\n".$prompt['reply'];
                        $prompt['intent'] = 'jasa_reg_confirm_revised';

                        return $prompt;
                    }
                }

                if ($ai['intent'] !== 'CONFIRM' || $ai['confidence'] < 0.75) {
                    return [
                        'success' => true,
                        'intent' => 'jasa_reg_confirm_retry',
                        'reply' => 'Balas *YA* (WA & Web saja), *YA PROMO* (ajukan juga draf medsos), ketik bagian yang ingin diubah jika ada koreksi, atau *BATAL* untuk membatalkan.',
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }
            } else {
                return [
                    'success' => true,
                    'intent' => 'jasa_reg_confirm_retry',
                    'reply' => 'Balas *YA* (WA & Web saja), *YA PROMO* (ajukan juga draf medsos), atau *BATAL* untuk membatalkan.',
                    'state_update' => self::STATE_CONFIRM,
                ];
            }
        }

        $temp = $session->temp_data ?? [];
        $serviceArea = (string) ($temp['service_area'] ?? appProfile()->short_region_name);
        $displayName = (string) ($temp['display_name'] ?? 'Penyedia Jasa');
        $jobTitle = (string) ($temp['job_title'] ?? 'Jasa Umum');
        $jobCategory = (string) ($temp['job_category'] ?? 'Lainnya');
        $jobType = (string) ($temp['job_type'] ?? 'jasa');
        $price = isset($temp['price']) && (float) $temp['price'] > 0 ? (float) $temp['price'] : null;
        $description = ! empty($temp['short_description']) ? (string) $temp['short_description'] : null;
        $imagePath = $temp['image_path'] ?? null;

        // data_source MUST match ENUM('kecamatan','desa','warga','web_form')
        $work = WorkDirectory::create([
            'display_name' => $displayName,
            'job_category' => $jobCategory,
            'job_type' => $jobType,
            'job_title' => $jobTitle,
            'price' => $price,
            'service_area' => $serviceArea,
            'contact_phone' => $session->phone,
            'short_description' => $description,
            'data_source' => 'warga',
            'consent_public' => true,
            'status' => 'pending',
            'is_verified' => false,
            'is_on_holiday' => false,
            'image_path' => $imagePath,
        ]);

        $desaMatch = app(DesaMatcherService::class)->match($serviceArea);
        $desaRecord = $desaMatch['matched'] ? $desaMatch['desa'] : null;
        $cleanDesa = $desaRecord ? (string) $desaRecord->nama_desa : ($this->cleanDesaLabel($serviceArea) ?: 'Lokal');
        $regionLabel = appProfile()?->full_region_name ?: 'Kecamatan';
        $campaignId = null;

        if ($wantsSocialPromo) {
            $campaignId = $this->createPendingSocialPromoDraft(
                $session->phone,
                $displayName,
                $jobTitle,
                $jobCategory,
                $cleanDesa,
                $price,
                $description,
                $imagePath
            );
        }

        $promoNote = $wantsSocialPromo
            ? ($campaignId ? " Mengajukan promosi medsos (draf #{$campaignId}, wajib verifikasi Admin/Operator)." : ' Mengajukan promosi medsos (wajib verifikasi Admin/Operator).')
            : '';

        PublicService::create([
            'uuid' => (string) Str::uuid(),
            'desa_id' => $desaRecord?->id,
            'nama_desa_manual' => $desaRecord ? null : $serviceArea,
            'nama_pemohon' => $displayName,
            'jenis_layanan' => 'Pendaftaran Jasa Warga',
            'uraian' => "Pendaftaran jasa via WhatsApp: {$displayName} — {$jobTitle} ({$jobCategory}) di Desa ".$this->cleanDesaLabel($serviceArea).'. Menunggu verifikasi OLD/Admin.'.$promoNote,
            'whatsapp' => $session->phone,
            'status' => PublicService::STATUS_MENUNGGU,
            'category' => PublicService::CATEGORY_UMKM,
            'source' => 'whatsapp_bot',
        ]);

        // Notify active Operator Layanan Desa (OLD) for this village (best-effort)
        $this->notifyVillageOperators($desaRecord, $work);

        $session->clear();

        $promoReply = $wantsSocialPromo
            ? "\n\n📣 *Usulan Promosi Medsos:* Draf promosi FB, IG & TikTok sudah disiapkan".($campaignId ? " (#{$campaignId})" : '').' dengan status *MENUNGGU VERIFIKASI*. Promosi baru akan tayang setelah diverifikasi dan disetujui Admin/Operator.'
            : '';

        return [
            'success' => true,
            'intent' => 'jasa_reg_submitted',
            'reply' => "✅ *PENDAFTARAN JASA DITERIMA*\n\n".
                "Terima kasih! Data jasa *{$work->display_name}* ({$work->job_title} — Desa ".$this->cleanDesaLabel($work->service_area).") sudah dikirim ke *Operator Layanan Desa (OLD)* & *Admin {$regionLabel}* untuk verifikasi.\n\n".
                "Setelah disetujui, jasa Anda akan tampil di pencarian WhatsApp & Website resmi {$regionLabel} dengan tanda ✅ Terverifikasi.{$promoReply}\n\n".
                "💡 _Pintasan pemilik: ketik *LIBUR* / *BUKA* untuk ubah kesiapan kerja, atau *HAPUS JASA* untuk menarik data Anda._\n\n".
                'Ketik *MENU* untuk layanan lainnya.',
            'state_update' => null,
        ];
    }

    protected function createPendingSocialPromoDraft(
        string $phone,
        string $displayName,
        string $jobTitle,
        string $jobCategory,
        string $cleanDesa,
        ?float $price,
        ?string $description,
        ?string $imagePath
    ): ?int {
        $normPhone = PhoneNormalizer::toIndonesian($phone) ?: $phone;
        $namaUsaha = "{$jobTitle} — {$displayName}";
        $desc = $description ?: "{$jobTitle} ({$jobCategory}) area Desa {$cleanDesa}.";

        $umkm = Umkm::where('jenis_usaha', Umkm::JENIS_JASA)
            ->where('no_wa', $normPhone)
            ->first();

        if (! $umkm) {
            $umkm = Umkm::create([
                'nama_usaha' => $namaUsaha,
                'nama_pemilik' => $displayName,
                'no_wa' => $normPhone,
                'desa' => $cleanDesa,
                'jenis_usaha' => Umkm::JENIS_JASA,
                'deskripsi' => $desc,
                'foto_usaha' => $imagePath,
                'status' => Umkm::STATUS_PENDING,
                'source' => Umkm::SOURCE_SELF,
                'is_verified' => false,
                'allow_social_promo' => true,
            ]);
        } else {
            $update = [
                'nama_usaha' => $namaUsaha,
                'nama_pemilik' => $displayName,
                'desa' => $cleanDesa,
                'deskripsi' => $desc,
                'status' => Umkm::STATUS_PENDING,
                'is_verified' => false,
                'allow_social_promo' => true,
            ];
            if ($imagePath !== null) {
                $update['foto_usaha'] = $imagePath;
            }
            $umkm->update($update);
        }

        $product = $umkm->products()->create([
            'nama_produk' => $jobTitle,
            'harga' => $price !== null && $price > 0 ? $price : 0,
            'deskripsi' => $desc,
            'foto_produk' => $imagePath,
            'is_available' => true,
        ]);

        $campaignId = null;
        try {
            $photoAbs = $imagePath ? Storage::disk('public')->path($imagePath) : null;
            $campaign = app(UmkmBlastingService::class)->createDraftCampaign(
                $umkm,
                $product,
                ['facebook', 'instagram', 'tiktok'],
                UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
                $photoAbs
            );
            $campaignId = (int) $campaign->id;
        } catch (\Throwable $e) {
            Log::warning('[JasaRegWA] Auto draft campaign failed', ['error' => $e->getMessage()]);
        }

        try {
            UmkmAdminLog::create([
                'umkm_id' => $umkm->id,
                'action' => 'create',
                'actor' => 'system',
                'notes' => 'Usulan promosi jasa via WA (YA PROMO)'.($campaignId ? ", Campaign #{$campaignId}" : '').'. Menunggu verifikasi Admin/Operator.',
            ]);
        } catch (\Throwable $e) {
            Log::warning('[JasaRegWA] Failed writing UmkmAdminLog', ['error' => $e->getMessage()]);
        }

        return $campaignId;
    }

    protected function withdrawLinkedJasaPromotions(string $phone): void
    {
        $clean = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if (strlen($clean) < 9) {
            return;
        }
        $suffix = substr($clean, -10);

        $umkms = Umkm::where('jenis_usaha', Umkm::JENIS_JASA)
            ->get()
            ->filter(function (Umkm $row) use ($suffix) {
                $digits = preg_replace('/[^0-9]/', '', (string) $row->no_wa) ?? '';

                return strlen($digits) >= 9 && substr($digits, -10) === $suffix;
            });

        foreach ($umkms as $umkm) {
            $umkm->update([
                'status' => Umkm::STATUS_NONAKTIF,
                'allow_social_promo' => false,
            ]);

            UmkmBlastCampaign::where('umkm_id', $umkm->id)
                ->whereIn('status', ['draft', 'scheduled'])
                ->update([
                    'status' => 'withdrawn',
                    'withdrawn_at' => now(),
                    'withdrawn_by' => 'warga_wa',
                    'withdrawn_reason' => 'Pencabutan izin publik (UU PDP) via HAPUS JASA',
                ]);
        }
    }

    protected function notifyVillageOperators(?Desa $desa, WorkDirectory $work): void
    {
        if (! $desa) {
            return;
        }

        try {
            $operators = DesaServiceOperator::active()->where('desa_id', $desa->id)->get();
            if ($operators->isEmpty()) {
                return;
            }

            $baseUrl = rtrim((string) (appProfile()?->public_url ?: config('app.url')), '/');
            $msg = "🔔 *VERIFIKASI JASA WARGA BARU*\n".
                "Desa: *{$desa->nama_desa}*\n".
                "Nama: *{$work->display_name}*\n".
                "Jasa: *{$work->job_title}* ({$work->job_category})\n".
                "WA: {$work->contact_phone}\n\n".
                "Mohon verifikasi apakah warga tersebut dikenal & layak tampil di direktori resmi:\n".
                "{$baseUrl}/desa/layanan";

            foreach ($operators as $op) {
                $targetPhone = $op->whatsapp ?? $op->no_wa ?? $op->phone ?? null;
                if (! empty($targetPhone)) {
                    WhatsAppManager::send((string) $targetPhone, $msg);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[JasaRegWA] Failed notifying OLD', ['error' => $e->getMessage()]);
        }
    }

    protected function downloadAndStoreGowaImage(string $mediaPath): ?string
    {
        try {
            $settings = WahaN8nSetting::getSettings();
            $gowaBase = rtrim((string) ($settings?->waha_api_url ?: config('services.gowa.url', 'http://127.0.0.1:3099')), '/');
            $basicAuth = (string) ($settings?->waha_api_key ?: config('services.gowa.basic_auth', ''));

            $trimmedPath = trim($mediaPath);
            if (preg_match('#^https?://#i', $trimmedPath)) {
                $targetHost = strtolower((string) parse_url($trimmedPath, PHP_URL_HOST));
                $allowedHost = strtolower((string) parse_url($gowaBase, PHP_URL_HOST));
                if ($targetHost === '' || ($allowedHost !== '' && $targetHost !== $allowedHost)) {
                    return null;
                }
                $url = $trimmedPath;
            } else {
                $cleanRel = ltrim(str_replace('..', '', $trimmedPath), '/');
                $url = "{$gowaBase}/{$cleanRel}";
            }

            $req = Http::timeout(15);
            if ($basicAuth !== '' && str_contains($basicAuth, ':')) {
                [$user, $pass] = explode(':', $basicAuth, 2);
                $req = $req->withBasicAuth($user, $pass);
            }

            $resp = $req->get($url);
            if (! $resp->successful()) {
                return null;
            }

            $bytes = $resp->body();
            if ($bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES) {
                return null;
            }

            $info = @getimagesizefromstring($bytes);
            if (! $info || ! isset($info[2])) {
                return null;
            }

            $ext = match ($info[2]) {
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_WEBP => 'webp',
                default => null,
            };

            if ($ext === null) {
                return null;
            }

            $filename = 'jasa/wa_'.Str::random(24).".{$ext}";
            Storage::disk('public')->put($filename, $bytes);

            return $filename;
        } catch (\Throwable $e) {
            Log::error('[JasaRegWA] downloadAndStoreGowaImage error', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function containsBlockedKeyword(string $text): bool
    {
        return app(ContentModerationGuard::class)->isBlockedPublicListing($text);
    }

    protected function parseNamaAndDesa(string $input): array
    {
        $clean = trim($input);
        $parts = preg_split('/\s*(?:[-–—,\n\/]+)\s*/u', $clean, 2);
        if (count($parts) === 2 && trim($parts[0]) !== '' && trim($parts[1]) !== '') {
            $name = trim($parts[0]);
            $desa = trim(preg_replace('/^desa\s+/iu', '', trim($parts[1])));

            return [$name, $desa];
        }

        $extracted = app(DesaMatcherService::class)->extractFromQuery($clean);
        if ($extracted['known_desa'] !== null && $extracted['keyword'] !== '') {
            return [$extracted['keyword'], $extracted['known_desa']->nama_desa];
        }
        if ($extracted['outside_desa'] !== null && $extracted['keyword'] !== '') {
            return [$extracted['keyword'], $extracted['outside_desa']];
        }

        return [$clean, ''];
    }

    protected function parseJenisTarifDeskripsi(string $input): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s*(?:[-–—\n|]+)\s*/u', trim($input)))));
        if (count($parts) >= 2) {
            $title = $parts[0];
            $price = null;
            $descParts = [];

            foreach (array_slice($parts, 1) as $part) {
                if ($price === null) {
                    $parsed = $this->extractPrice($part);
                    if ($parsed !== null) {
                        $price = $parsed;
                        $descParts[] = $part;

                        continue;
                    }
                }
                if (strtolower($part) !== 'nego') {
                    $descParts[] = $part;
                }
            }

            return [$title, $price, implode('. ', $descParts)];
        }

        $price = $this->extractPrice($input);

        return [trim($input), $price, ''];
    }

    protected function extractPrice(string $text): ?float
    {
        if (preg_match('/(?:rp\.?\s*)?(\d+(?:[.,]\d+)?)\s*(rb|ribu|k|jt|juta)\b/iu', $text, $m)) {
            $num = (float) str_replace(',', '.', str_replace('.', '', (string) $m[1]));
            if (preg_match('/^\d+[.,]\d{1,2}$/', $m[1])) {
                $num = (float) str_replace(',', '.', $m[1]);
            }
            $mult = in_array(strtolower($m[2]), ['jt', 'juta'], true) ? 1000000 : 1000;

            return $num * $mult;
        }

        if (preg_match('/(?:rp\.?\s*)?(\d{1,3}(?:[.,]\d{3})+|\d{4,})\b/iu', $text, $m)) {
            $digits = preg_replace('/[^0-9]/', '', $m[1]);

            return $digits !== '' ? (float) $digits : null;
        }

        return null;
    }

    protected function mapCategoryAndType(string $text): array
    {
        $lower = strtolower($text);

        if (preg_match('/ojek|becak|sopir|supir|driver|angkot|pickup|pick up|carter|travel|antar jemput/iu', $lower)) {
            return ['Transportasi', 'transportasi'];
        }
        if (preg_match('/sayur|ikan|tahu|tempe|gas|bubur|kue keliling|keliling/iu', $lower)) {
            return ['Keliling', 'keliling'];
        }
        if (preg_match('/buruh|tani|gali|rumput|art|asisten|cuci|bersih|harian|kuli/iu', $lower)) {
            return ['Jasa Harian', 'harian'];
        }

        return ['Jasa & Keahlian', 'jasa'];
    }

    protected function cleanDesaLabel(?string $area): string
    {
        return trim((string) preg_replace('/^desa\s+/iu', '', trim((string) $area)));
    }

    protected function findWorkByPhone(string $phone, array $statuses): ?WorkDirectory
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($clean) < 9) {
            return null;
        }
        $suffix = substr($clean, -10);

        return WorkDirectory::whereIn('status', $statuses)
            ->orderByDesc('created_at')
            ->get()
            ->first(function ($row) use ($suffix) {
                $digits = preg_replace('/[^0-9]/', '', (string) $row->contact_phone);

                return strlen($digits) >= 9 && substr($digits, -10) === $suffix;
            });
    }
}
