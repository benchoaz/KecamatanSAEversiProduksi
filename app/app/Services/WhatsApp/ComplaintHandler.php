<?php

namespace App\Services\WhatsApp;

use App\Models\PublicService;
use App\Models\PublicServiceAttachment;
use App\Models\WhatsappSession;
use App\Services\ApplicationProfileService;
use App\Services\Wilayah\DesaMatcherService;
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

    public const STATE_CONFIRM = 'WAITING_COMPLAINT_CONFIRM';

    public static function isComplaintState(?string $state): bool
    {
        return in_array($state, [
            self::STATE_NAME,
            self::STATE_DESA,
            self::STATE_CONTENT,
            self::STATE_CONFIRM,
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

        if (
            in_array($messageLower, ['0', 'menu', 'kembali'], true)
            || app(CancelIntentDetector::class)->isCancel($messageTrim, 'Pengaduan warga - langkah isi nama pelapor atau pilih jenis aduan', [
                'allow_simple_no' => true,
            ])
        ) {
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

        if ($messageTrim === '' || $messageTrim === '[PHOTO_UPLOAD]') {
            return [
                'success' => true,
                'intent' => 'complaint_ask_name_retry',
                'reply' => "Mohon ketik *Nama Lengkap* Anda terlebih dahulu (atau ketik *ANONIM* jika ingin identitas dirahasiakan). Foto bukti dapat dikirim di langkah terakhir.\n\n_(Ketik BATAL kapan saja untuk membatalkan)_",
                'state_update' => self::STATE_NAME,
            ];
        }

        if (app(ContentModerationGuard::class)->isBlockedPublicListing($messageTrim)) {
            return [
                'success' => true,
                'intent' => 'complaint_moderated',
                'reply' => app(ContentModerationGuard::class)->politeWarning(),
                'state_update' => self::STATE_NAME,
            ];
        }

        $isAnon = $this->isAnonymousIntent($messageLower);

        // Conversational AI: handle 1-shot complaints ("Sy Budi dr Bago, lampu jalan mati") or side questions ("ini rahasia kan?")
        // Note: ConversationalFormAssistant enforces Zero-AI Guard automatically for sensitive/whistleblower reports.
        if (! $isAnon && (str_contains($messageTrim, '?') || $this->looksLikeComplaintText($messageTrim))) {
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_COMPLAINT,
                'Langkah 1/3 — Nama Pelapor (atau ANONIM)',
                $messageTrim,
                $session->temp_data ?? []
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    $session->clear();

                    return [
                        'success' => true,
                        'intent' => 'complaint_cancelled',
                        'reply' => "Pengaduan dibatalkan.\nKetik *MENU* atau *0* untuk kembali ke Menu Utama.",
                        'state_update' => null,
                    ];
                }

                if ($ai['intent'] === 'ABUSIVE') {
                    return [
                        'success' => true,
                        'intent' => 'complaint_moderated',
                        'reply' => app(ContentModerationGuard::class)->politeWarning(),
                        'state_update' => self::STATE_NAME,
                    ];
                }

                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    return [
                        'success' => true,
                        'intent' => 'complaint_qa_step1',
                        'reply' => $ai['reply_to_question']."\n\nUntuk melanjutkan, silakan ketik *Nama Lengkap* Anda atau ketik *ANONIM* jika ingin identitas dirahasiakan.",
                        'state_update' => self::STATE_NAME,
                    ];
                }

                if (in_array($ai['intent'], ['PROVIDE_DATA', 'REVISE'], true) && ! empty($ai['extracted'])) {
                    $ex = $ai['extracted'];
                    $hasIdentity = false;

                    if (! empty($ex['is_anonim'])) {
                        $session->setTempValue('complaint_name', 'ANONIM');
                        $session->setTempValue('complaint_privacy', PublicService::PRIVACY_ANONIM);
                        $hasIdentity = true;
                    } elseif (! empty($ex['nama'])) {
                        $session->setTempValue('complaint_name', Str::limit((string) $ex['nama'], 100, ''));
                        $session->setTempValue('complaint_privacy', PublicService::PRIVACY_NORMAL);
                        $hasIdentity = true;
                    }

                    $hasDesa = false;
                    $outsideDesaMatch = null;
                    if (! empty($ex['desa'])) {
                        $desaResult = $this->storeResolvedDesa($session, (string) $ex['desa']);
                        if ($desaResult['resolved']) {
                            $hasDesa = true;
                        } else {
                            $outsideDesaMatch = $desaResult;
                        }
                    }

                    $hasUraian = false;
                    if (! empty($ex['uraian']) && mb_strlen((string) $ex['uraian']) >= 8) {
                        $session->setTempValue('complaint_draft_uraian', (string) $ex['uraian']);
                        $session->setTempValue('complaint_uraian', (string) $ex['uraian']);
                        $hasUraian = true;
                    }

                    // Jika AI mengekstrak nama desa di luar wilayah kecamatan, minta konfirmasi dulu
                    if ($outsideDesaMatch !== null && $hasIdentity) {
                        return [
                            'success' => true,
                            'intent' => 'complaint_desa_outside',
                            'reply' => app(DesaMatcherService::class)->buildOutsideVillageComplaintConfirmReply(
                                $outsideDesaMatch['cleaned_input'] ?: (string) $ex['desa'],
                                false,
                                $outsideDesaMatch['suggested_names']
                            ),
                            'state_update' => self::STATE_DESA,
                        ];
                    }

                    // 1-Shot Jump: Name/Anonim + Desa + Uraian all provided in a single natural message!
                    if ($hasIdentity && $hasDesa && $hasUraian) {
                        return $this->buildConfirmPrompt($session, 'Baik Bapak/Ibu, seluruh data pengaduan Anda sudah kami tangkap otomatis.');
                    }

                    if ($hasIdentity && $hasUraian && ! $hasDesa) {
                        $pelapor = (string) $session->getTempValue('complaint_name');

                        return [
                            'success' => true,
                            'intent' => 'complaint_multislot_ask_desa',
                            'reply' => "Baik, identitas (*{$pelapor}*) dan isi laporan Anda sudah kami catat.\n\n".
                                'Tinggal 1 info lagi: kejadian ini berada di *Desa mana*? (atau ketik *LEWATI* jika umum/luar desa).',
                            'state_update' => self::STATE_DESA,
                        ];
                    }

                    if ($hasIdentity && $hasDesa && ! $hasUraian) {
                        $desaLabel = (string) $session->getTempValue('complaint_desa_label');

                        return [
                            'success' => true,
                            'intent' => 'complaint_multislot_ask_content',
                            'reply' => "Identitas dan lokasi (*{$desaLabel}*) sudah tercatat.\n\n".
                                'Langkah 3/3: Silakan tuliskan *isi pengaduan/laporan Anda* secara jelas (boleh disertai 1 foto bukti).',
                            'state_update' => self::STATE_CONTENT,
                        ];
                    }
                }
            }
        }

        // Fallback if citizen jumped straight into describing their complaint at Step 1 (or sensitive report bypassed AI)
        if (! $isAnon && $this->looksLikeComplaintText($messageTrim)) {
            $session->setTempValue('complaint_draft_uraian', $messageTrim);

            return [
                'success' => true,
                'intent' => 'complaint_draft_captured_ask_name',
                'reply' => "Baik, isi laporan Anda sudah kami *catat sementara* (tidak perlu mengetik ulang).\n\n".
                    "Sebelum diteruskan, silakan ketik *Nama Lengkap* Anda atau ketik *ANONIM* jika ingin identitas dirahasiakan.\n\n".
                    '_(Ketik BATAL kapan saja untuk membatalkan)_',
                'state_update' => self::STATE_NAME,
            ];
        }

        $session->setTempValue('complaint_name', $isAnon ? 'ANONIM' : Str::limit($messageTrim, 100, ''));
        $session->setTempValue('complaint_privacy', $isAnon ? PublicService::PRIVACY_ANONIM : PublicService::PRIVACY_NORMAL);

        return [
            'success' => true,
            'intent' => 'complaint_name_received',
            'reply' => ($isAnon ? "Baik, identitas Anda akan kami *rahasiakan (ANONIM)*.\n\n" : "Terima kasih Bapak/Ibu *{$messageTrim}*.\n\n").
                "Langkah 2/3: Kejadian/aduan ini berada di *Desa mana*?\n".
                'Ketik nama desanya (contoh: '.implode(', ', array_map(fn ($d) => "*{$d}*", appProfile()->sampleDesaNames(3)))."), atau ketik *LEWATI* jika umum/luar desa.\n\n".
                '_(Ketik BATAL untuk membatalkan)_',
            'state_update' => self::STATE_DESA,
        ];
    }

    /**
     * Step 2: Receive Desa name -> ask for complaint details (+ optional photo), or jump to confirm if draft exists.
     */
    public function handleDesa(WhatsappSession $session, string $message): array
    {
        $messageTrim = trim($message);
        $messageLower = strtolower($messageTrim);

        if (
            in_array($messageLower, ['0', 'menu'], true)
            || app(CancelIntentDetector::class)->isCancel($messageTrim, 'Pengaduan warga - langkah pilih nama desa', [
                'skip_words' => ['lewati', 'skip', 'umum', 'tidak tahu', 'tidak tau', 'ga tau', 'gak tau', 'gk tau', 'nggak tau', 'kurang tahu', 'luar desa'],
            ])
        ) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'complaint_cancelled',
                'reply' => "Pengaduan dibatalkan.\nKetik *MENU* untuk kembali ke Menu Utama.",
                'state_update' => null,
            ];
        }

        if ($messageTrim === '' || $messageTrim === '[PHOTO_UPLOAD]') {
            return [
                'success' => true,
                'intent' => 'complaint_desa_retry',
                'reply' => 'Mohon ketik *nama desanya* (contoh: '.implode(', ', array_map(fn ($d) => "*{$d}*", appProfile()->sampleDesaNames(2)))."), atau ketik *LEWATI* jika umum/luar desa.\n\n_(Ketik BATAL untuk membatalkan)_",
                'state_update' => self::STATE_DESA,
            ];
        }

        if (app(ContentModerationGuard::class)->isProfane($messageTrim)) {
            return [
                'success' => true,
                'intent' => 'complaint_moderated',
                'reply' => app(ContentModerationGuard::class)->politeWarning(),
                'state_update' => self::STATE_DESA,
            ];
        }

        $desaId = null;
        $desaName = 'Umum / Kecamatan';
        $hasPendingOutside = trim((string) ($session->getTempValue('pending_outside_desa') ?? '')) !== '';

        $skipDesaPhrases = ['lewati', 'skip', '-', 'umum', 'lanjut umum', 'tidak tahu', 'tidak tau', 'ga tau', 'gak tau', 'gk tau', 'nggak tau', 'kurang tahu', 'luar desa', 'kecamatan'];
        if ($hasPendingOutside) {
            $skipDesaPhrases[] = 'lanjut';
        }

        if (! in_array($messageLower, $skipDesaPhrases, true)) {
            $matcher = app(DesaMatcherService::class);
            $match = $matcher->match($messageTrim);

            if ($match['matched'] && $match['desa'] !== null) {
                $desaId = $match['desa']->id;
                $desaName = 'Desa '.$match['desa']->nama_desa;
            } elseif ($matcher->hasKnownDesas()) {
                $candidate = $match['cleaned_input'] !== '' ? $match['cleaned_input'] : $messageTrim;
                $session->setTempValue('pending_outside_desa', Str::limit($candidate, 80, ''));

                return [
                    'success' => true,
                    'intent' => 'complaint_desa_outside',
                    'reply' => $matcher->buildOutsideVillageComplaintConfirmReply(
                        $candidate,
                        false,
                        $match['suggested_names']
                    ),
                    'state_update' => self::STATE_DESA,
                ];
            } else {
                $desaName = Str::limit($messageTrim, 80, '');
            }
        }

        $session->setTempValue('pending_outside_desa', null);
        $session->setTempValue('complaint_desa_id', $desaId);
        $session->setTempValue('complaint_desa_label', $desaName);

        // If user already wrote their complaint text in Step 1, jump straight to confirmation preview!
        $draftUraian = trim((string) ($session->getTempValue('complaint_draft_uraian') ?? ''));
        if ($draftUraian !== '') {
            $session->setTempValue('complaint_uraian', $draftUraian);

            return $this->buildConfirmPrompt($session);
        }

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
     * Step 3: Receive complaint details (+ optional photo) -> show confirmation preview.
     */
    public function handleContent(WhatsappSession $session, string $message, ?string $mediaPath = null, bool $hasMedia = false): array
    {
        $uraian = trim($message);
        $messageLower = strtolower($uraian);
        $hasAttachment = $hasMedia || ($mediaPath !== null && trim($mediaPath) !== '');

        if (
            in_array($messageLower, ['0', 'menu'], true)
            || app(CancelIntentDetector::class)->isCancel($uraian, 'Pengaduan warga - langkah menuliskan isi laporan pengaduan', [
                'has_media' => $hasAttachment,
            ])
        ) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'complaint_cancelled',
                'reply' => "Pengaduan dibatalkan.\nKetik *MENU* untuk kembali ke Menu Utama.",
                'state_update' => null,
            ];
        }

        if ($uraian !== '' && $uraian !== '[PHOTO_UPLOAD]' && app(ContentModerationGuard::class)->isProfane($uraian)) {
            return [
                'success' => true,
                'intent' => 'complaint_moderated',
                'reply' => app(ContentModerationGuard::class)->politeWarning(),
                'state_update' => self::STATE_CONTENT,
            ];
        }

        // If user sent a photo first without caption, keep the photo and invite a short description
        if ($hasAttachment && ($uraian === '' || $uraian === '[PHOTO_UPLOAD]')) {
            if ($mediaPath !== null && trim($mediaPath) !== '') {
                $session->setTempValue('complaint_media_path', $mediaPath);
            }

            return [
                'success' => true,
                'intent' => 'complaint_photo_received_ask_text',
                'reply' => "Foto bukti sudah diterima.\n\n".
                    "Silakan tuliskan *keterangan singkat* mengenai kejadian/aduan tersebut (atau ketik *LANJUT* jika ingin mengirim foto saja).\n\n".
                    '_(Ketik BATAL untuk membatalkan)_',
                'state_update' => self::STATE_CONTENT,
            ];
        }

        // Allow "LANJUT" if a photo was already received in the previous bubble
        $existingMedia = (string) ($session->getTempValue('complaint_media_path') ?? '');
        if ($existingMedia !== '' && in_array($messageLower, ['lanjut', 'kirim', 'selesai', 'lewati', 'skip'], true)) {
            $session->setTempValue('complaint_uraian', '[Laporan disertai foto bukti melalui WhatsApp]');

            return $this->buildConfirmPrompt($session);
        }

        if (mb_strlen($uraian) < 8) {
            return [
                'success' => true,
                'intent' => 'complaint_content_too_short',
                'reply' => "Mohon tuliskan isi pengaduan lebih jelas (minimal beberapa kata) agar petugas dapat menindaklanjuti dengan tepat.\n\n_(Ketik BATAL untuk membatalkan)_",
                'state_update' => self::STATE_CONTENT,
            ];
        }

        if ($hasAttachment && $mediaPath !== null && trim($mediaPath) !== '') {
            $session->setTempValue('complaint_media_path', $mediaPath);
        }
        $session->setTempValue('complaint_uraian', $uraian);

        return $this->buildConfirmPrompt($session);
    }

    /**
     * Step 4: Confirmation preview (allows follow-up photo or extra text before sending to Operator/Pimpinan).
     */
    public function handleConfirm(WhatsappSession $session, string $message, ?string $mediaPath = null, bool $hasMedia = false): array
    {
        $trimmed = trim($message);
        $lower = strtolower($trimmed);
        $hasAttachment = $hasMedia || ($mediaPath !== null && trim($mediaPath) !== '');

        if (
            in_array($lower, ['0', 'menu'], true)
            || app(CancelIntentDetector::class)->isCancel($trimmed, 'Pengaduan warga - langkah konfirmasi sebelum dikirim', [
                'has_media' => $hasAttachment,
                'allow_simple_no' => true,
            ])
        ) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'complaint_cancelled',
                'reply' => "Pengaduan dibatalkan dan belum dikirim ke petugas.\nKetik *MENU* untuk kembali ke Menu Utama.",
                'state_update' => null,
            ];
        }

        if ($trimmed !== '' && $trimmed !== '[PHOTO_UPLOAD]' && app(ContentModerationGuard::class)->isProfane($trimmed)) {
            return [
                'success' => true,
                'intent' => 'complaint_moderated',
                'reply' => app(ContentModerationGuard::class)->politeWarning(),
                'state_update' => self::STATE_CONFIRM,
            ];
        }

        // Accept follow-up photo attachment sent after text
        if ($hasAttachment && $mediaPath !== null && trim($mediaPath) !== '') {
            $session->setTempValue('complaint_media_path', $mediaPath);
            if ($trimmed !== '' && $trimmed !== '[PHOTO_UPLOAD]') {
                $existing = trim((string) ($session->getTempValue('complaint_uraian') ?? ''));
                $combined = $existing !== '' && $existing !== '[Laporan disertai foto bukti melalui WhatsApp]'
                    ? $existing."\n".$trimmed
                    : $trimmed;
                $session->setTempValue('complaint_uraian', $combined);
            }

            return $this->buildConfirmPrompt($session, 'Foto bukti berhasil dilampirkan.');
        }

        // Confirm & submit (supports multi-language "YA", "iya pak", "nggih", "enggi", "lanjut", etc.)
        if (app(CancelIntentDetector::class)->isConfirm($trimmed, 'Pengaduan warga - konfirmasi kirim laporan ke petugas')) {
            return $this->finalizeComplaint($session);
        }

        // Conversational AI: distinguish field revision ("desanya salah harusnya Besuk Agung") or question vs follow-up detail
        if ($trimmed !== '' && $trimmed !== '[PHOTO_UPLOAD]') {
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_COMPLAINT,
                'Konfirmasi Pengiriman Pengaduan',
                $trimmed,
                $session->temp_data ?? []
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    $session->clear();

                    return [
                        'success' => true,
                        'intent' => 'complaint_cancelled',
                        'reply' => "Pengaduan dibatalkan dan belum dikirim ke petugas.\nKetik *MENU* untuk kembali ke Menu Utama.",
                        'state_update' => null,
                    ];
                }

                if ($ai['intent'] === 'CONFIRM' && $ai['confidence'] >= 0.75) {
                    return $this->finalizeComplaint($session);
                }

                if ($ai['intent'] === 'ABUSIVE') {
                    return [
                        'success' => true,
                        'intent' => 'complaint_moderated',
                        'reply' => app(ContentModerationGuard::class)->politeWarning(),
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }

                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    return [
                        'success' => true,
                        'intent' => 'complaint_qa_confirm',
                        'reply' => $ai['reply_to_question']."\n\nBalas *YA* untuk mengirim pengaduan sekarang, atau *BATAL* untuk membatalkan.",
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }

                if ($ai['intent'] === 'REVISE' && ! empty($ai['extracted'])) {
                    $ex = $ai['extracted'];
                    $revised = false;
                    if (! empty($ex['is_anonim'])) {
                        $session->setTempValue('complaint_name', 'ANONIM');
                        $session->setTempValue('complaint_privacy', PublicService::PRIVACY_ANONIM);
                        $revised = true;
                    } elseif (! empty($ex['nama'])) {
                        $session->setTempValue('complaint_name', Str::limit((string) $ex['nama'], 100, ''));
                        $session->setTempValue('complaint_privacy', PublicService::PRIVACY_NORMAL);
                        $revised = true;
                    }
                    if (! empty($ex['desa'])) {
                        $desaResult = $this->storeResolvedDesa($session, (string) $ex['desa']);
                        if (! $desaResult['resolved']) {
                            return [
                                'success' => true,
                                'intent' => 'complaint_desa_outside',
                                'reply' => app(DesaMatcherService::class)->buildOutsideVillageComplaintConfirmReply(
                                    $desaResult['cleaned_input'] ?: (string) $ex['desa'],
                                    false,
                                    $desaResult['suggested_names']
                                ),
                                'state_update' => self::STATE_DESA,
                            ];
                        }
                        $revised = true;
                    }
                    if (! empty($ex['uraian'])) {
                        $session->setTempValue('complaint_uraian', (string) $ex['uraian']);
                        $revised = true;
                    }

                    if ($revised) {
                        return $this->buildConfirmPrompt($session, 'Data pengaduan sudah diperbarui.');
                    }
                }
            }

            // Default: treat follow-up text as additional details appended to the complaint
            $existing = trim((string) ($session->getTempValue('complaint_uraian') ?? ''));
            $combined = $existing !== '' && $existing !== '[Laporan disertai foto bukti melalui WhatsApp]'
                ? $existing."\n".$trimmed
                : $trimmed;
            $session->setTempValue('complaint_uraian', $combined);

            return $this->buildConfirmPrompt($session, 'Keterangan tambahan sudah ditambahkan.');
        }

        return [
            'success' => true,
            'intent' => 'complaint_confirm_retry',
            'reply' => 'Balas *YA* untuk mengirim pengaduan sekarang, kirim *foto bukti* jika ada, atau balas *BATAL* untuk membatalkan.',
            'state_update' => self::STATE_CONFIRM,
        ];
    }

    protected function buildConfirmPrompt(WhatsappSession $session, ?string $notice = null): array
    {
        $name = (string) ($session->getTempValue('complaint_name') ?: 'Warga (WhatsApp)');
        $privacy = (string) ($session->getTempValue('complaint_privacy') ?: PublicService::PRIVACY_NORMAL);
        $desaLabel = (string) ($session->getTempValue('complaint_desa_label') ?: 'Umum / Kecamatan');
        $uraian = (string) ($session->getTempValue('complaint_uraian') ?: '-');
        $hasPhoto = trim((string) ($session->getTempValue('complaint_media_path') ?? '')) !== '';

        $pelaporLabel = $privacy === PublicService::PRIVACY_ANONIM ? 'ANONIM (Dirahasiakan)' : $name;
        $fotoLabel = $hasPhoto ? 'Terlampir (1 foto)' : 'Belum ada (boleh kirim foto sekarang jika ada)';

        $header = $notice ? "{$notice}\n\n" : '';

        return [
            'success' => true,
            'intent' => 'complaint_confirm_prompt',
            'reply' => $header.
                "*KONFIRMASI PENGADUAN*\n\n".
                "• Pelapor: *{$pelaporLabel}*\n".
                "• Lokasi: *{$desaLabel}*\n".
                "• Isi Laporan: {$uraian}\n".
                "• Foto Bukti: {$fotoLabel}\n\n".
                "Jika sudah sesuai, balas *YA* untuk mengirim ke petugas.\n".
                '_Anda juga bisa mengirim foto bukti / tambahan keterangan dulu, atau ketik BATAL untuk membatalkan._',
            'state_update' => self::STATE_CONFIRM,
        ];
    }

    protected function finalizeComplaint(WhatsappSession $session): array
    {
        $uraian = trim((string) ($session->getTempValue('complaint_uraian') ?: '[Laporan pengaduan melalui WhatsApp]'));
        $mediaPath = trim((string) ($session->getTempValue('complaint_media_path') ?? ''));
        $hasMedia = $mediaPath !== '';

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
        if ($hasMedia) {
            $this->attachWhatsAppMedia($service, $mediaPath);
        }

        $session->clear();

        // Notify Operator(s) or Pimpinan (if sensitive)
        try {
            $this->sendToOperator($service);
        } catch (\Throwable $e) {
            Log::warning('[ComplaintHandler] Gagal kirim notifikasi operator: '.$e->getMessage());
        }

        $baseUrl = rtrim((string) app(ApplicationProfileService::class)->getPublicUrl(), '/');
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
     * Resolve and store Desa ID & display label on the active complaint session.
     *
     * @return array{resolved: bool, cleaned_input: string, suggested_names: array<int, string>}
     */
    protected function storeResolvedDesa(WhatsappSession $session, string $rawDesa): array
    {
        $desaLower = mb_strtolower(trim($rawDesa));
        $desaId = null;
        $desaName = 'Umum / Kecamatan';

        $skipDesaPhrases = ['lewati', 'skip', '-', 'umum', 'lanjut umum', 'umum / kecamatan', 'tidak tahu', 'tidak tau', 'ga tau', 'gak tau', 'gk tau', 'nggak tau', 'kurang tahu', 'luar desa', 'kecamatan'];
        if (! in_array($desaLower, $skipDesaPhrases, true)) {
            $matcher = app(DesaMatcherService::class);
            $match = $matcher->match($rawDesa);
            if ($match['matched'] && $match['desa'] !== null) {
                $desaId = $match['desa']->id;
                $desaName = 'Desa '.$match['desa']->nama_desa;
            } elseif ($matcher->hasKnownDesas()) {
                $candidate = $match['cleaned_input'] !== '' ? $match['cleaned_input'] : trim($rawDesa);
                $session->setTempValue('pending_outside_desa', Str::limit($candidate, 80, ''));

                return [
                    'resolved' => false,
                    'cleaned_input' => $candidate,
                    'suggested_names' => $match['suggested_names'],
                ];
            } else {
                $desaName = Str::limit(trim($rawDesa), 80, '');
            }
        }

        $session->setTempValue('pending_outside_desa', null);
        $session->setTempValue('complaint_desa_id', $desaId);
        $session->setTempValue('complaint_desa_label', $desaName);

        return [
            'resolved' => true,
            'cleaned_input' => '',
            'suggested_names' => [],
        ];
    }

    /**
     * Detect whether user wants to remain anonymous using natural Indonesian phrasing.
     */
    protected function isAnonymousIntent(string $messageLower): bool
    {
        if (in_array($messageLower, ['anonim', 'anonymous', 'rahasia', 'tanpa nama', 'privasi'], true)) {
            return true;
        }

        return (bool) preg_match(
            '/\b(anonim|anonymous|dirahasiakan|rahasia\s+aja|rahasia\s+saja|tanpa\s+nama|jangan\s+sebut\s+nama|sembunyikan\s+nama|ga\s+usah\s+nama|gak\s+usah\s+nama|gk\s+usah\s+nama|tidak\s+usah\s+nama)\b/u',
            $messageLower
        );
    }

    /**
     * Detect if citizen jumped straight into describing their complaint instead of typing a person's name.
     */
    protected function looksLikeComplaintText(string $text): bool
    {
        if (str_contains($text, "\n") || mb_strlen($text) > 45) {
            return true;
        }

        $words = preg_split('/\s+/u', trim($text)) ?: [];
        if (count($words) >= 6) {
            return true;
        }

        return count($words) >= 3 && (bool) preg_match(
            '/\b(lapor|mengadu|aduan|keluhan|rusak|berlubang|mati|padam|banjir|sampah|bocor|macet|pungli|korupsi|tolong|mohon|bantuan|bansos|jalan|lampu|saluran|air|jembatan)\b/iu',
            $text
        );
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
