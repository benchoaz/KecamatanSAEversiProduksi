<?php

namespace App\Services\WhatsApp;

use App\Models\Agenda;
use App\Models\AiTrustedNumber;
use App\Models\Berita;
use App\Models\PublicService;
use App\Models\TrantibumKejadian;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Services\Agenda\AgendaCommandService;
use App\Services\Pelayanan\WalkInLoketService;
use App\Services\Security\SystemHealthService;
use App\Services\Security\SystemSecurityExecutor;
use Illuminate\Support\Facades\Schema;

/**
 * Central AI Asisten Manager router implementing the single 8-step precedence pipeline:
 * 1. Bypass WaRateLimiter::isBotPaused() for active trusted numbers
 * 2. Active Confirm / PIN state (TTL 5 minutes, clean auto-switch on new card Reply)
 * 3. Native Reply to a decision card in `wa_decision_message_links`
 * 4. PartnerComplaintReplyHandler (delegated in WhatsappController)
 * 5. Explicit commands (`#...`, `/...`, and defense keywords)
 * 6. WaBotRouter (NewsCreationBotHandler, UmkmPromoBotHandler)
 * 7. DesaConfirmationBotHandler (OLD & citizen anti-catut)
 * 8. Normal citizen flow (StateHandler -> IntentHandler -> AiHandler)
 */
class AiManagerRouter
{
    public const STATE_CONFIRM_L2 = 'AI_MGR_CONFIRM_L2';

    public const STATE_CONFIRM_L3_PIN = 'AI_MGR_CONFIRM_L3_PIN';

    public const CONFIRM_TTL_SECONDS = 300;

    public function __construct(
        protected SystemHealthService $healthService,
        protected SystemSecurityExecutor $securityExecutor,
        protected TrustedCommandHandler $trustedCommandHandler
    ) {}

    /**
     * Step 1 helper: active trusted numbers bypass human-handoff bot pause.
     */
    public function isActiveTrustedNumber(string $phone): bool
    {
        try {
            return AiTrustedNumber::findActiveByPhone($phone) !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Step 2: handle active L2/L3 confirmation state (TTL 5 minutes).
     * Cleanly clears and returns null if sender natively Replies to a different card.
     */
    public function tryHandleActiveState(
        string $phone,
        string $message,
        WhatsappSession $session,
        string $repliedId = '',
        string $quotedText = ''
    ): ?array {
        if (! in_array($session->state, [self::STATE_CONFIRM_L2, self::STATE_CONFIRM_L3_PIN], true)) {
            return null;
        }

        $trusted = AiTrustedNumber::findActiveByPhone($phone);
        if (! $trusted) {
            $session->clear();

            return [
                'success' => false,
                'intent' => 'ai_manager_denied',
                'reply' => 'Akses nomor petugas Anda sudah tidak aktif. Sesi konfirmasi dibatalkan.',
                'state_update' => null,
            ];
        }

        $pending = $session->temp_data ?? [];
        if (empty($pending) || empty($pending['action'])) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'ai_manager_confirm_expired',
                'reply' => 'Sesi konfirmasi sudah berakhir. Silakan kirim ulang perintah Anda.',
                'state_update' => null,
            ];
        }

        // TTL 5 minutes check
        $expiresTs = (int) ($pending['expires_at_ts'] ?? 0);
        if ($expiresTs > 0 && now()->timestamp > $expiresTs) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'ai_manager_confirm_expired',
                'reply' => 'Konfirmasi kedaluwarsa (melebihi 5 menit). Silakan kirim ulang perintah jika masih diperlukan.',
                'state_update' => null,
            ];
        }

        // Clean auto-switch when user replies to a different decision card
        if ($repliedId !== '' && ! empty($pending['wa_message_id']) && $repliedId !== (string) $pending['wa_message_id']) {
            $session->clear();

            return null;
        }

        $trimmed = trim($message);
        $lower = strtolower($trimmed);

        if (in_array($lower, ['batal', '0', 'tidak', 'cancel'], true)) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'ai_manager_cancelled',
                'reply' => 'Perintah dibatalkan. Tidak ada perubahan yang dijalankan.',
                'state_update' => null,
            ];
        }

        if ($session->state === self::STATE_CONFIRM_L2) {
            if (! in_array($lower, ['ya', 'ok', 'setuju', 'lanjut'], true)) {
                return [
                    'success' => true,
                    'intent' => 'ai_manager_confirm_reminder',
                    'reply' => 'Balas *YA* dalam 5 menit untuk menjalankan, atau *BATAL* untuk membatalkan.',
                    'state_update' => self::STATE_CONFIRM_L2,
                ];
            }

            $res = $this->dispatchStagedAction($trusted, $pending);
            $session->clear();

            return [
                'success' => $res['success'],
                'intent' => 'ai_manager_executed',
                'reply' => $res['message'],
                'state_update' => null,
            ];
        }

        // STATE_CONFIRM_L3_PIN (fail-closed + shared 3-strike lockout across WA & Telegram)
        if ($trusted->isPinLocked()) {
            $session->clear();

            return [
                'success' => false,
                'intent' => 'ai_manager_pin_locked',
                'reply' => 'Aksi Level 3 sedang dikunci karena 3x salah PIN. Coba lagi dalam '.$trusted->pinLockRemainingMinutes().' menit.',
                'state_update' => null,
            ];
        }

        $candidatePin = trim((string) preg_replace('/^ya\s+/i', '', $trimmed));
        if (! $trusted->verifyPinFailClosed($candidatePin)) {
            $fail = $trusted->recordPinFailure();
            if ($fail['locked']) {
                $session->clear();
                $this->securityExecutor->notifyPinLockout($trusted, 'whatsapp');

                return [
                    'success' => false,
                    'intent' => 'ai_manager_pin_locked',
                    'reply' => 'PIN salah 3 kali. Aksi Level 3 dikunci otomatis selama '.AiTrustedNumber::PIN_LOCK_MINUTES.' menit dan peringatan telah dikirim ke sistem keamanan.',
                    'state_update' => null,
                ];
            }

            $remaining = AiTrustedNumber::MAX_PIN_ATTEMPTS - $fail['attempts'];

            return [
                'success' => false,
                'intent' => 'ai_manager_pin_retry',
                'reply' => "PIN tidak cocok. Sisa percobaan: {$remaining} kali. Balas dengan PIN Anda atau ketik *BATAL*.",
                'state_update' => self::STATE_CONFIRM_L3_PIN,
            ];
        }

        $trusted->resetPinFailures();
        $res = $this->dispatchStagedAction($trusted, $pending);
        $session->clear();

        return [
            'success' => $res['success'],
            'intent' => 'ai_manager_executed',
            'reply' => $res['message'],
            'state_update' => null,
        ];
    }

    /**
     * Step 3: inspect native Reply against unified `wa_decision_message_links`.
     * Returns null when no decision card matches so legacy complaint handlers run unchanged in Phase 1.
     */
    public function tryHandleCardReply(
        string $phone,
        string $message,
        WhatsappSession $session,
        ?string $mediaPath = null,
        bool $hasMedia = false,
        string $msgId = '',
        string $repliedId = '',
        string $quotedText = ''
    ): ?array {
        if ($repliedId === '') {
            return null;
        }

        $trusted = $this->findTrustedSafely($phone);
        if (! $trusted) {
            return null;
        }

        try {
            if (! Schema::hasTable('wa_decision_message_links')) {
                return null;
            }

            $link = WaDecisionMessageLink::where('wa_message_id', $repliedId)->first();
            if (! $link) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        if (! $trusted->hasScope($link->scope)) {
            return [
                'success' => false,
                'intent' => 'ai_manager_scope_denied',
                'reply' => "Akses ditolak: kartu ini khusus bidang *{$link->scope}*.",
                'state_update' => null,
            ];
        }

        if ($link->isResolved()) {
            return [
                'success' => true,
                'intent' => 'ai_manager_already_resolved',
                'reply' => "Kartu ini sudah diputus sebelumnya ({$link->resolution_action}). Tidak ada tindakan ganda dijalankan.",
                'state_update' => null,
            ];
        }

        $parsed = app(AiManagerDecisionParser::class)->parse($message, $mediaPath, $hasMedia);
        if ($parsed['action'] === null) {
            return null;
        }

        return match ($link->subject_type) {
            'umkm', 'work_directory', 'job_vacancy', 'umkm_blast_campaign' => app(EconomyDecisionExecutor::class)->stageCardReply($trusted, $link, $parsed, $session),
            'berita' => app(HumasDecisionExecutor::class)->stageCardReply($trusted, $link, $parsed, $session),
            'trantibum_kejadian', 'trantibum_relawan' => app(TrantibumDecisionExecutor::class)->stageCardReply($trusted, $link, $parsed, $session),
            'facility_booking' => app(FacilityDecisionExecutor::class)->stageCardReply($trusted, $link, $parsed, $session),
            default => app(ServiceDecisionExecutor::class)->stageCardReply($trusted, $link, $parsed, $session, $mediaPath),
        };
    }

    /**
     * Step 5: handle explicit manager/security commands and delegate memory commands to TrustedCommandHandler.
     */
    public function tryHandleExplicitCommand(string $phone, string $message, WhatsappSession $session): ?array
    {
        $trusted = $this->findTrustedSafely($phone);
        if (! $trusted) {
            return null;
        }

        $trimmed = trim($message);
        if ($trimmed === '') {
            return null;
        }

        $lower = strtolower($trimmed);

        // Explicit `#` or `/` commands
        if (str_starts_with($trimmed, '#') || str_starts_with($trimmed, '/')) {
            $body = ltrim($trimmed, '#/ ');
            $parts = preg_split('/\s+/', $body, 2);
            $cmd = strtolower($parts[0] ?? '');

            // Teruskan perintah konten/media (#berita, #promo, #video beserta alias /) ke Step 6 (WaBotRouter)
            if (in_array($cmd, ['berita', 'promo', 'video'], true)) {
                return null;
            }

            if (in_array($cmd, ['bantuan', 'help'], true)) {
                return [
                    'success' => true,
                    'intent' => 'ai_manager_help',
                    'reply' => $this->buildScopedHelp($trusted),
                    'state_update' => null,
                ];
            }

            if ($cmd === 'server') {
                if (! $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)) {
                    return $this->denyScope('sistem_keamanan');
                }

                return [
                    'success' => true,
                    'intent' => 'ai_manager_server',
                    'reply' => $this->healthService->formatServerReport(),
                    'state_update' => null,
                ];
            }

            if ($cmd === 'keamanan') {
                if (! $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)) {
                    return $this->denyScope('sistem_keamanan');
                }

                return [
                    'success' => true,
                    'intent' => 'ai_manager_security',
                    'reply' => $this->healthService->formatSecurityReport(),
                    'state_update' => null,
                ];
            }

            if (in_array($cmd, ['sync', 'refresh'], true)) {
                $allowed = $trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA)
                    || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)
                    || $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN);

                if (! $allowed) {
                    return $this->denyScope('humas_berita / camat / sistem_keamanan');
                }

                return $this->stageL2($session, 'sync', [], 'Segarkan cache pengetahuan AI, data pejabat, dan FAQ layanan.');
            }

            if (in_array($cmd, ['reset-ai', 'reset_ai'], true)) {
                return $this->stageL3(
                    $trusted,
                    $session,
                    'reset_ai',
                    [],
                    'Reset circuit breaker seluruh provider AI (Gemini, Z.AI, OpenAI).'
                );
            }

            if ($cmd === 'ringkasan') {
                return [
                    'success' => true,
                    'intent' => 'ai_manager_summary',
                    'reply' => app(AiManagerBriefingService::class)->buildOnDemandSummary($trusted),
                    'state_update' => null,
                ];
            }

            if ($cmd === 'laporan') {
                $isLeader = $trusted->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT);
                if (! $isLeader) {
                    return $this->denyScope('camat');
                }

                $arg = strtolower(trim((string) ($parts[1] ?? 'minggu')));
                $period = str_starts_with($arg, 'bulan') ? 'bulan' : 'minggu';

                return [
                    'success' => true,
                    'intent' => 'ai_manager_executive_report',
                    'reply' => app(AiManagerAnalyticsService::class)->buildExecutiveReportText($period),
                    'state_update' => null,
                ];
            }

            if ($cmd === 'antrean') {
                return $this->handleQueueCommand($trusted, strtolower(trim((string) ($parts[1] ?? ''))));
            }

            if ($cmd === 'banner') {
                if (! $trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA) && ! $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)) {
                    return $this->denyScope('humas_berita');
                }

                return [
                    'success' => true,
                    'intent' => 'ai_manager_banner_list',
                    'reply' => app(HumasDecisionExecutor::class)->formatBannerStatus(),
                    'state_update' => null,
                ];
            }

            if ($cmd === 'pengumuman') {
                if (! $trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA) && ! $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)) {
                    return $this->denyScope('humas_berita');
                }

                $arg = trim((string) ($parts[1] ?? ''));
                if (preg_match('/^tambah\s+(.+)$/iu', $arg, $am)) {
                    if (! $trusted->canExecuteMutation()) {
                        return [
                            'success' => false,
                            'intent' => 'ai_manager_user_unlinked',
                            'reply' => 'Akses ditolak: nomor WA Anda belum ditautkan ke akun pengguna aktif di Dashboard.',
                            'state_update' => null,
                        ];
                    }

                    $rawAnn = trim($am[1]);
                    $annParts = array_map('trim', explode('|', $rawAnn, 2));
                    $annTitle = $annParts[0] ?? '';
                    $annContent = $annParts[1] ?? $annTitle;
                    if (mb_strlen($annTitle) < 3) {
                        return [
                            'success' => false,
                            'intent' => 'ai_manager_announcement_usage',
                            'reply' => 'Format: *#pengumuman tambah Judul | Isi pengumuman*',
                            'state_update' => null,
                        ];
                    }

                    return $this->stageL2(
                        $session,
                        'create_announcement',
                        ['title' => $annTitle, 'content' => $annContent],
                        "Terbitkan pengumuman publik:\n• Judul: *{$annTitle}*\n• Isi: {$annContent}\n• Masa berlaku: 7 hari"
                    );
                }

                return [
                    'success' => true,
                    'intent' => 'ai_manager_announcement_list',
                    'reply' => app(HumasDecisionExecutor::class)->formatAnnouncementsList(),
                    'state_update' => null,
                ];
            }

            if ($cmd === 'agenda') {
                return $this->handleAgendaCommand($trusted, trim((string) ($parts[1] ?? '')), $session);
            }

            if ($cmd === 'bmkg') {
                $allowed = $trusted->hasScope(AiTrustedNumber::SCOPE_TRANTIBUM)
                    || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)
                    || $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN);
                if (! $allowed) {
                    return $this->denyScope('trantibum / camat / sistem_keamanan');
                }

                return [
                    'success' => true,
                    'intent' => 'ai_manager_bmkg_status',
                    'reply' => app(TrantibumDecisionExecutor::class)->formatBmkgStatus(),
                    'state_update' => null,
                ];
            }

            if ($cmd === 'cek') {
                return $this->handleCheckCodeCommand($trusted, trim((string) ($parts[1] ?? '')));
            }

            if ($cmd === 'cuti') {
                $trusted->update(['on_duty' => false]);

                return [
                    'success' => true,
                    'intent' => 'ai_manager_cuti',
                    'reply' => 'Status Anda diubah ke *CUTI*. Kartu baru di bidang Anda akan dialihkan otomatis ke Camat/backup aktif sampai Anda mengetik *#aktif*.',
                    'state_update' => null,
                ];
            }

            if ($cmd === 'aktif') {
                $trusted->update(['on_duty' => true]);

                return [
                    'success' => true,
                    'intent' => 'ai_manager_aktif',
                    'reply' => 'Status Anda kembali *AKTIF bertugas*. Kartu keputusan sesuai bidang Anda akan masuk kembali ke nomor ini.',
                    'state_update' => null,
                ];
            }

            if ($cmd === 'loket') {
                return $this->handleWalkInCommand($trusted, trim((string) ($parts[1] ?? '')));
            }

            // Delegate other `#` memory commands (#catat, #daftar, #cari, #update, #hapus, #perpanjang, #setujui, #perintah, #status)
            return $this->trustedCommandHandler->tryHandle($phone, $message, $session);
        }

        // Plain defense keywords (strictly uppercase/case-insensitive exact prefixes for `sistem_keamanan`)
        if (preg_match('/^BLOKIR\s+IP\s+(\S+)(?:\s+(\d+)(J|H)?)?$/i', $trimmed, $m)) {
            $ip = trim($m[1]);
            $amount = isset($m[2]) ? max(1, (int) $m[2]) : 24;
            $unit = strtoupper((string) ($m[3] ?? 'J'));
            $hours = $unit === 'H' ? $amount * 24 : $amount;

            return $this->stageL3($trusted, $session, 'block_ip', ['ip' => $ip, 'hours' => $hours], "BLOKIR IP {$ip} selama {$hours} jam.");
        }

        if (preg_match('/^BUKA\s+BLOKIR\s+IP\s+(\S+)$/i', $trimmed, $m)) {
            $ip = trim($m[1]);

            return $this->stageL3($trusted, $session, 'unblock_ip', ['ip' => $ip], "BUKA BLOKIR IP {$ip}.");
        }

        if (preg_match('/^MODE\s+DARURAT\s+PUBLIK\s+ON(?:\s+(\d+))?$/i', $trimmed, $m)) {
            $minutes = isset($m[1]) ? (int) $m[1] : 60;

            return $this->stageL3($trusted, $session, 'public_lockdown', ['enable' => true, 'minutes' => $minutes], "AKTIFKAN MODE DARURAT PUBLIK selama {$minutes} menit.");
        }

        if ($lower === 'mode darurat publik off') {
            return $this->stageL3($trusted, $session, 'public_lockdown', ['enable' => false, 'minutes' => 0], 'NONAKTIFKAN MODE DARURAT PUBLIK.');
        }

        if ($lower === 'kunci webhook gowa') {
            return $this->stageL3($trusted, $session, 'gowa_lock', ['lock' => true], 'KUNCI WEBHOOK GOWA (seluruh webhook WA masuk akan ditolak HTTP 503).');
        }

        if ($lower === 'buka webhook gowa') {
            return $this->stageL3($trusted, $session, 'gowa_lock', ['lock' => false], 'BUKA WEBHOOK GOWA (webhook WA masuk kembali normal).');
        }

        if (preg_match('/^BEKUKAN\s+PETUGAS\s+(\S+)$/i', $trimmed, $m)) {
            $targetPhone = trim($m[1]);

            return $this->stageL3($trusted, $session, 'freeze_officer', ['phone' => $targetPhone], "BEKUKAN petugas WA {$targetPhone} & putus sesi web terkait.");
        }

        if (preg_match('/^PUTUS\s+SESI\s+USER\s+(\S+)$/i', $trimmed, $m)) {
            $username = trim($m[1]);

            return $this->stageL3($trusted, $session, 'force_logout', ['username' => $username], "PUTUS SESI aktif akun web {$username}.");
        }

        if (preg_match('/^BEKUKAN\s+TOKEN\s+API\s+(\S+)$/i', $trimmed, $m)) {
            $prefix = trim($m[1]);

            return $this->stageL3($trusted, $session, 'revoke_token', ['prefix' => $prefix], "BEKUKAN token API mitra ber-prefix {$prefix}.");
        }

        if (preg_match('/^MATIKAN\s+WEBHOOK\s+(\d+)$/i', $trimmed, $m)) {
            if (! $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)) {
                return $this->denyScope('sistem_keamanan');
            }
            $id = (int) $m[1];

            return $this->stageL2($session, 'disable_webhook', ['id' => $id], "Nonaktifkan webhook mitra #{$id}.");
        }

        if (preg_match('/^TOGGLE\s+BANNER\s+(\d+)$/i', $trimmed, $m)) {
            if (! $trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA) && ! $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)) {
                return $this->denyScope('humas_berita');
            }
            $id = (int) $m[1];

            return $this->stageL2($session, 'toggle_banner', ['id' => $id], "Ubah status aktif/nonaktif banner berita #{$id}.");
        }

        if (preg_match('/^NONAKTIFKAN\s+PENGUMUMAN\s+(\d+)$/i', $trimmed, $m)) {
            if (! $trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA) && ! $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)) {
                return $this->denyScope('humas_berita');
            }
            $id = (int) $m[1];

            return $this->stageL2($session, 'deactivate_announcement', ['id' => $id], "Nonaktifkan pengumuman ticker #{$id}.");
        }

        if (preg_match('/^BMKG\s+ALERT\s+(ON|OFF)$/i', $trimmed, $m)) {
            $allowed = $trusted->hasScope(AiTrustedNumber::SCOPE_TRANTIBUM)
                || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)
                || $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN);
            if (! $allowed) {
                return $this->denyScope('trantibum / camat / sistem_keamanan');
            }
            $enable = strtoupper($m[1]) === 'ON';

            return $this->stageL2($session, 'toggle_bmkg_alert', ['enable' => $enable], ($enable ? 'Aktifkan' : 'Nonaktifkan').' alert cuaca ekstrem BMKG.');
        }

        // Let natural-language trusted memory commands fall through to TrustedCommandHandler if triggered
        return $this->trustedCommandHandler->tryHandle($phone, $message, $session);
    }

    protected function stageL2(WhatsappSession $session, string $action, array $params, string $summary): array
    {
        $session->updateState(self::STATE_CONFIRM_L2, [
            'action' => $action,
            'params' => $params,
            'summary' => $summary,
            'expires_at_ts' => now()->timestamp + self::CONFIRM_TTL_SECONDS,
        ]);

        return [
            'success' => true,
            'intent' => 'ai_manager_confirm_l2',
            'reply' => "*KONFIRMASI PERINTAH (LEVEL 2)*\n{$summary}\n\nBalas *YA* dalam 5 menit untuk menjalankan, atau *BATAL* untuk membatalkan.",
            'state_update' => self::STATE_CONFIRM_L2,
        ];
    }

    protected function stageL3(
        AiTrustedNumber $trusted,
        WhatsappSession $session,
        string $action,
        array $params,
        string $summary
    ): array {
        if (! $trusted->canExecuteMutation()) {
            return [
                'success' => false,
                'intent' => 'ai_manager_denied',
                'reply' => 'Akses ditolak: nomor Anda harus aktif dan tertaut ke akun pengguna (user_id) aktif.',
                'state_update' => null,
            ];
        }

        if (! $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)) {
            return $this->denyScope('sistem_keamanan');
        }

        if (! $trusted->hasPin()) {
            return [
                'success' => false,
                'intent' => 'ai_manager_pin_unset',
                'reply' => 'Akses ditolak (Fail-Closed): PIN keamanan belum diatur pada nomor petugas Anda. Atur PIN terlebih dahulu di Dashboard.',
                'state_update' => null,
            ];
        }

        if ($trusted->isPinLocked()) {
            return [
                'success' => false,
                'intent' => 'ai_manager_pin_locked',
                'reply' => 'Aksi Level 3 sedang dikunci karena 3x salah PIN. Coba lagi dalam '.$trusted->pinLockRemainingMinutes().' menit.',
                'state_update' => null,
            ];
        }

        $session->updateState(self::STATE_CONFIRM_L3_PIN, [
            'action' => $action,
            'params' => $params,
            'summary' => $summary,
            'expires_at_ts' => now()->timestamp + self::CONFIRM_TTL_SECONDS,
        ]);

        return [
            'success' => true,
            'intent' => 'ai_manager_confirm_l3',
            'reply' => "*KONFIRMASI PERINTAH KRITIS (LEVEL 3)*\n{$summary}\n\nBalas dengan *PIN Anda* (atau *YA PIN*) dalam 5 menit, atau balas *BATAL*.",
            'state_update' => self::STATE_CONFIRM_L3_PIN,
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function dispatchStagedAction(AiTrustedNumber $actor, array $pending): array
    {
        $action = (string) ($pending['action'] ?? '');
        $params = (array) ($pending['params'] ?? []);

        return match ($action) {
            'card_decision' => app(ServiceDecisionExecutor::class)->executeStagedDecision($actor, $pending),
            'economy_decision' => app(EconomyDecisionExecutor::class)->executeStagedDecision($actor, $pending),
            'humas_decision' => app(HumasDecisionExecutor::class)->executeStagedDecision($actor, $pending),
            'trantibum_decision' => app(TrantibumDecisionExecutor::class)->executeStagedDecision($actor, $pending),
            'facility_decision' => app(FacilityDecisionExecutor::class)->executeStagedDecision($actor, $pending),
            'toggle_banner' => app(HumasDecisionExecutor::class)->executeToggleBanner($actor, (int) ($params['id'] ?? 0)),
            'deactivate_announcement' => app(HumasDecisionExecutor::class)->executeDeactivateAnnouncement($actor, (int) ($params['id'] ?? 0)),
            'create_announcement' => app(HumasDecisionExecutor::class)->executeCreateAnnouncement($actor, (string) ($params['title'] ?? ''), (string) ($params['content'] ?? '')),
            'agenda_create' => app(AgendaCommandService::class)->executeCreate((array) ($params['draft'] ?? []), $actor->user()->first(), Agenda::SOURCE_WHATSAPP),
            'agenda_cancel' => app(AgendaCommandService::class)->executeCancel((int) ($params['id'] ?? 0), $actor->user()->first()),
            'toggle_bmkg_alert' => app(TrantibumDecisionExecutor::class)->executeToggleWeatherAlert($actor, (bool) ($params['enable'] ?? false)),
            'sync' => $this->securityExecutor->executeSyncKnowledge($actor, 'whatsapp'),
            'disable_webhook' => $this->securityExecutor->executeDisableWebhook($actor, (int) ($params['id'] ?? 0), 'whatsapp'),
            'block_ip' => $this->securityExecutor->executeBlockIp($actor, (string) ($params['ip'] ?? ''), (int) ($params['hours'] ?? 24), 'whatsapp'),
            'unblock_ip' => $this->securityExecutor->executeUnblockIp($actor, (string) ($params['ip'] ?? ''), 'whatsapp'),
            'public_lockdown' => $this->securityExecutor->executePublicLockdown($actor, (bool) ($params['enable'] ?? false), (int) ($params['minutes'] ?? 60), 'whatsapp'),
            'gowa_lock' => $this->securityExecutor->executeGowaWebhookLock($actor, (bool) ($params['lock'] ?? true), 'whatsapp'),
            'freeze_officer' => $this->securityExecutor->executeFreezeOfficer($actor, (string) ($params['phone'] ?? ''), 'whatsapp'),
            'force_logout' => $this->securityExecutor->executeForceLogoutUser($actor, (string) ($params['username'] ?? ''), 'whatsapp'),
            'revoke_token' => $this->securityExecutor->executeRevokeApiToken($actor, (string) ($params['prefix'] ?? ''), 'whatsapp'),
            'reset_ai' => $this->securityExecutor->executeResetAiCircuit($actor, 'whatsapp'),
            default => ['success' => false, 'message' => 'Aksi tidak dikenal.'],
        };
    }

    protected function buildScopedHelp(AiTrustedNumber $trusted): string
    {
        try {
            $appName = strtoupper((string) (appProfile()->app_name ?: 'ASISTEN MANAGER'));
        } catch (\Throwable) {
            $appName = 'ASISTEN MANAGER';
        }

        $lines = [
            "*PANDUAN PERINTAH WHATSAPP ({$appName})*",
            "Halo {$trusted->name} ({$trusted->role_label}).",
            'Standar awalan perintah petugas: tanda *#* (tanda */* tetap diterima sebagai alias).',
            'Daftar di bawah otomatis disesuaikan dengan hak akses nomor Anda.',
            '',
            '*Operasional & Antrean:*',
            '• #bantuan — tampilkan daftar perintah sesuai hak akses Anda',
            '• #ringkasan — ringkasan cepat antrean & walk-in hari ini',
            '• #antrean [bidang] — daftar berkas & aduan terbuka (layanan/pengaduan/umkm/berita/trantibum)',
            '• #cek <kode> — lacak satu berkas atau aduan warga',
            '• #loket <layanan> | <nama> | <desa> | [wa] | [selesai] — catat warga tatap muka',
            '• #cuti / #aktif — alihkan sementara kartu keputusan saat cuti',
            '',
            '*Memori & Info AI:*',
            '• #catat <isi> — simpan info baru ke memori AI',
            '• #daftar — lihat memori AI yang sedang aktif',
            '• #cari <kata> — cari informasi dalam memori AI',
        ];

        if ($trusted->canManageGlobalMemories()) {
            $lines[] = '• #update M-12 <isi baru> — perbarui info lama di memori AI';
            $lines[] = '• #hapus M-12 — nonaktifkan memori AI tertentu';
            $lines[] = '• #perpanjang M-12 7h — perpanjang masa berlaku memori';
            $lines[] = '• #setujui M-12 — setujui usulan memori dari kontributor';
            $lines[] = '• #status — ringkasan status bot & antrean berkas';
        }

        if ($trusted->canModifySystemInstruction()) {
            $lines[] = '• #perintah <aturan> — tambah aturan perilaku AI (wajib PIN)';
        }

        $contentLines = [];
        if ($trusted->canCreateNews()) {
            $contentLines[] = '• #berita [cerita] — buat berita via WA (pilih panduan 5W+1H atau cerita bebas AI)';
        }
        if ($trusted->canAutoPublishNews()) {
            $contentLines[] = '• SETUJU #<ID> / TOLAK #<ID> <alasan> — setujui atau tolak draf berita';
            $contentLines[] = '• TARIK BERITA #<ID> [alasan] — tarik berita yang sudah terbit dari portal & medsos';
            $contentLines[] = '• SELESAI TARIK BERITA #<ID> — konfirmasi selesai hapus manual (mis. TikTok)';
        }
        if ($trusted->canCreateUmkmPromo()) {
            $contentLines[] = '• #promo [cerita] — buat promosi produk UMKM via WA (panduan 5 langkah / cerita bebas)';
        }
        if ($trusted->canAutoPublishUmkmPromo()) {
            $contentLines[] = '• SETUJU PROMO #<ID> / TOLAK PROMO #<ID> <alasan> — setujui atau tolak promosi UMKM';
            $contentLines[] = '• TARIK PROMO #<ID> [alasan] — tarik promosi UMKM yang sudah tayang';
            $contentLines[] = '• SELESAI TARIK #<ID> — konfirmasi selesai hapus manual promosi UMKM';
        }
        if (
            $trusted->canCreateNews()
            || $trusted->canCreateUmkmPromo()
            || $trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)
        ) {
            $contentLines[] = '• #video — buka wizard video vertikal 9:16 dari berita/UMKM terbaru';
            $contentLines[] = '• #video berita #<ID> / #video umkm #<ID> — buat video 9:16 untuk konten tertentu (mode, BGM & VO/Voice Note)';
            $contentLines[] = '• SETUJU BLAST #<ID> / REVISI #<ID>: <catatan> — setujui atau minta revisi video sebelum blast';
        }

        if ($contentLines !== []) {
            $lines[] = '';
            $lines[] = '*Berita, Promosi UMKM & Studio Video 9:16:*';
            foreach ($contentLines as $line) {
                $lines[] = $line;
            }
        }

        $domainLines = [];
        if ($trusted->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)) {
            $domainLines[] = '• #laporan minggu / #laporan bulan — rekap eksekutif lintas modul (khusus Pimpinan)';
        }
        if (
            $trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)
        ) {
            $domainLines[] = '• #sync — segarkan cache AI, data pejabat & FAQ layanan (konfirmasi YA)';
        }
        if ($trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA) || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)) {
            $domainLines[] = '• #banner | TOGGLE BANNER <ID> — lihat & aktif/nonaktifkan 4 slot banner berita';
            $domainLines[] = '• #pengumuman | #pengumuman tambah Judul | Isi | NONAKTIFKAN PENGUMUMAN <ID>';
        }
        if (app(AgendaBotHandler::class)->hasAgendaScope($trusted)) {
            $domainLines[] = '• #agenda [hari ini|besok|minggu ini] — lihat jadwal agenda resmi kecamatan';
            $domainLines[] = '• #agenda tambah <tanggal> <jam> <judul> di <lokasi> — tambah agenda cepat (atau ketik #agenda tambah untuk mode panduan)';
            $domainLines[] = '• #agenda batal <ID> — batalkan agenda terjadwal (konfirmasi YA)';
        }
        if (
            $trusted->hasScope(AiTrustedNumber::SCOPE_TRANTIBUM)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)
        ) {
            $domainLines[] = '• #bmkg | BMKG ALERT ON / OFF — cek & kontrol peringatan cuaca ekstrem BMKG';
        }

        if ($domainLines !== []) {
            $lines[] = '';
            $lines[] = '*Pimpinan, Humas & Trantibum:*';
            foreach ($domainLines as $line) {
                $lines[] = $line;
            }
        }

        if ($trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)) {
            $lines[] = '';
            $lines[] = '*Kesehatan & Keamanan VPS:*';
            $lines[] = '• #server — cek status RAM, SSD, container, SSL & GOWA';
            $lines[] = '• #keamanan — ringkasan kejadian keamanan 24 jam terakhir';
            $lines[] = '• #reset-ai — reset circuit breaker provider AI (wajib PIN)';
            $lines[] = '• BLOKIR IP <ip> [24J/7H] | BUKA BLOKIR IP <ip> — blokir/buka akses IP (wajib PIN)';
            $lines[] = '• MODE DARURAT PUBLIK ON / OFF — aktif/matikan mode darurat portal publik (wajib PIN)';
            $lines[] = '• KUNCI WEBHOOK GOWA | BUKA WEBHOOK GOWA — kunci/buka webhook WA masuk (wajib PIN)';
            $lines[] = '• BEKUKAN PETUGAS <nomor_wa> — nonaktifkan petugas WA & putus sesi terkait (wajib PIN)';
            $lines[] = '• PUTUS SESI USER <username> — keluarkan paksa sesi web pengguna (wajib PIN)';
            $lines[] = '• BEKUKAN TOKEN API <prefix> — bekukan token API mitra (wajib PIN)';
            $lines[] = '• MATIKAN WEBHOOK <ID> — nonaktifkan webhook mitra tertentu (konfirmasi YA)';
        }

        $lines[] = '';
        $lines[] = '*Catatan Balas Kartu:*';
        $lines[] = 'Balas (Reply/Swipe) langsung kartu keputusan dari bot dengan: *1* (Setuju), *2* (Revisi/Lengkapi), *3* (Tolak/Tarik), *4* (Disposisi), *JADWALKAN*, *SIAP AMBIL*, atau kirim lampiran PDF.';

        return implode("\n", $lines);
    }

    protected function handleQueueCommand(AiTrustedNumber $trusted, string $filter = ''): array
    {
        $isLeader = $trusted->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT);
        $showAll = $filter === '';
        $lines = [$showAll ? '*ANTREAN TERBUKA SAAT INI*' : '*ANTREAN TERBUKA ('.strtoupper($filter).')*'];
        $hasAny = false;

        if (($showAll || in_array($filter, ['layanan', 'ttd'], true)) && Schema::hasTable('public_services')) {
            $services = PublicService::with('desa')
                ->where('category', PublicService::CATEGORY_PELAYANAN)
                ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
                ->orderBy('created_at')
                ->limit(10)
                ->get();

            if ($services->isNotEmpty()) {
                $hasAny = true;
                $lines[] = '';
                $lines[] = '*Pelayanan Berkas:*';
                foreach ($services as $i => $s) {
                    $desa = $s->desa?->nama_desa ?? 'Umum';
                    $lines[] = ($i + 1).". *{$s->tracking_code}* — {$s->jenis_layanan} ({$s->nama_pemohon}, {$desa}) [{$s->status}]";
                }
            }
        }

        if (($showAll || $filter === 'pengaduan') && Schema::hasTable('public_services')) {
            $complaints = PublicService::with('desa')
                ->where('category', PublicService::CATEGORY_PENGADUAN)
                ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
                ->when(! $isLeader, fn ($q) => $q->where('is_sensitive', false))
                ->orderBy('created_at')
                ->limit(10)
                ->get();

            if ($complaints->isNotEmpty()) {
                $hasAny = true;
                $lines[] = '';
                $lines[] = '*Pengaduan Warga:*';
                foreach ($complaints as $i => $c) {
                    $desa = $c->desa?->nama_desa ?? 'Umum';
                    $lines[] = ($i + 1).". *LAPOR-{$c->tracking_code}* — {$desa} [{$c->status}]";
                }
            }
        }

        if (($showAll || $filter === 'umkm') && ($isLeader || $trusted->hasScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI))) {
            $umkmPending = Schema::hasTable('umkm')
                ? Umkm::where('status', Umkm::STATUS_PENDING)->limit(5)->get()
                : collect();
            $blastDrafts = Schema::hasTable('umkm_blast_campaigns')
                ? UmkmBlastCampaign::where('status', 'draft')->limit(5)->get()
                : collect();

            if ($umkmPending->isNotEmpty() || $blastDrafts->isNotEmpty()) {
                $hasAny = true;
                $lines[] = '';
                $lines[] = '*UMKM & Blasting:*';
                foreach ($umkmPending as $u) {
                    $lines[] = "• UMKM pending: *{$u->nama_usaha}* ({$u->desa})";
                }
                foreach ($blastDrafts as $b) {
                    $lines[] = "• Draf: *#BLAST-{$b->id}* — {$b->title}";
                }
            }
        }

        if (($showAll || $filter === 'berita') && ($isLeader || $trusted->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA))) {
            $draftNews = Schema::hasTable('berita')
                ? Berita::where('status', 'draft')->latest()->limit(5)->get()
                : collect();

            if ($draftNews->isNotEmpty()) {
                $hasAny = true;
                $lines[] = '';
                $lines[] = '*Berita Draf:*';
                foreach ($draftNews as $n) {
                    $lines[] = "• *#BRT-{$n->id}* — {$n->judul}";
                }
            }
        }

        if (($showAll || $filter === 'trantibum') && ($isLeader || $trusted->hasScope(AiTrustedNumber::SCOPE_TRANTIBUM))) {
            $openKjd = Schema::hasTable('trantibum_kejadians')
                ? TrantibumKejadian::with('desa')->whereNotIn('status', ['selesai', 'Selesai'])->latest()->limit(5)->get()
                : collect();

            if ($openKjd->isNotEmpty()) {
                $hasAny = true;
                $lines[] = '';
                $lines[] = '*Trantibum Kejadian:*';
                foreach ($openKjd as $k) {
                    $lines[] = "• *#KJD-{$k->id}* — {$k->jenis_kejadian} (".($k->desa?->nama_desa ?? 'Umum').") [{$k->status}]";
                }
            }
        }

        if (! $hasAny) {
            $lines[] = 'Tidak ada antrean terbuka pada filter ini. Semua beres!';
        }

        return [
            'success' => true,
            'intent' => 'ai_manager_queue',
            'reply' => implode("\n", $lines),
            'state_update' => null,
        ];
    }

    protected function handleCheckCodeCommand(AiTrustedNumber $trusted, string $rawCode): array
    {
        $cleanRaw = strtoupper(ltrim(trim($rawCode), '#'));

        if (preg_match('/^BLAST-(\d+)$/', $cleanRaw, $m) && Schema::hasTable('umkm_blast_campaigns')) {
            $c = UmkmBlastCampaign::with('umkm')->find((int) $m[1]);
            if (! $c) {
                return ['success' => false, 'intent' => 'ai_manager_check_not_found', 'reply' => "Kampanye *#BLAST-{$m[1]}* tidak ditemukan.", 'state_update' => null];
            }

            return [
                'success' => true,
                'intent' => 'ai_manager_check_ok',
                'reply' => "*DETAIL #BLAST-{$c->id}*\n• Judul: {$c->title}\n• UMKM: ".($c->umkm?->nama_usaha ?? '-')."\n• Status: *{$c->status}*",
                'state_update' => null,
            ];
        }

        if (preg_match('/^BRT-(\d+)$/', $cleanRaw, $m) && Schema::hasTable('berita')) {
            $b = Berita::find((int) $m[1]);
            if (! $b) {
                return ['success' => false, 'intent' => 'ai_manager_check_not_found', 'reply' => "Berita *#BRT-{$m[1]}* tidak ditemukan.", 'state_update' => null];
            }

            return [
                'success' => true,
                'intent' => 'ai_manager_check_ok',
                'reply' => "*DETAIL #BRT-{$b->id}*\n• Judul: {$b->judul}\n• Kategori: ".($b->kategori ?? '-')."\n• Status: *{$b->status}*",
                'state_update' => null,
            ];
        }

        if (preg_match('/^KJD-(\d+)$/', $cleanRaw, $m) && Schema::hasTable('trantibum_kejadians')) {
            $k = TrantibumKejadian::with('desa')->find((int) $m[1]);
            if (! $k) {
                return ['success' => false, 'intent' => 'ai_manager_check_not_found', 'reply' => "Kejadian *#KJD-{$m[1]}* tidak ditemukan.", 'state_update' => null];
            }

            return [
                'success' => true,
                'intent' => 'ai_manager_check_ok',
                'reply' => "*DETAIL #KJD-{$k->id}*\n• Jenis: {$k->jenis_kejadian}\n• Desa: ".($k->desa?->nama_desa ?? 'Umum')."\n• Status: *{$k->status}*",
                'state_update' => null,
            ];
        }

        $code = strtoupper(preg_replace('/^LAPOR-/i', '', trim($rawCode)) ?? '');
        if ($code === '') {
            return [
                'success' => false,
                'intent' => 'ai_manager_check_usage',
                'reply' => 'Format: *#cek <kode_tracking>* (contoh: #cek T-2026-0001).',
                'state_update' => null,
            ];
        }

        $service = PublicService::with('desa')
            ->where('tracking_code', $code)
            ->first();

        if (! $service) {
            return [
                'success' => false,
                'intent' => 'ai_manager_check_not_found',
                'reply' => "Berkas dengan kode *{$code}* tidak ditemukan.",
                'state_update' => null,
            ];
        }

        $isLeader = $trusted->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT);
        if (! empty($service->is_sensitive) && ! $isLeader) {
            return [
                'success' => false,
                'intent' => 'ai_manager_scope_denied',
                'reply' => 'Aduan ini bersifat Rahasia Pimpinan dan hanya dapat dibuka oleh Camat / Super Admin.',
                'state_update' => null,
            ];
        }

        $desa = $service->desa?->nama_desa ?? ($service->nama_desa_manual ?: 'Umum');
        $jalur = $service->source === 'loket_kecamatan' ? 'Loket Tatap Muka' : ($service->source ?: 'online');

        return [
            'success' => true,
            'intent' => 'ai_manager_check_ok',
            'reply' => "*DETAIL BERKAS {$service->tracking_code}*\n".
                "• Jenis: {$service->jenis_layanan}\n".
                "• Pemohon: {$service->nama_pemohon}\n".
                "• Desa: {$desa}\n".
                "• Jalur: {$jalur}\n".
                "• Status: *{$service->status}*\n".
                '• Konfirmasi Desa: '.($service->desa_confirmation_status ?: 'tidak_perlu'),
            'state_update' => null,
        ];
    }

    protected function handleWalkInCommand(AiTrustedNumber $trusted, string $rawArgs): array
    {
        $allowed = $trusted->hasScope(AiTrustedNumber::SCOPE_PELAYANAN_CAPIL)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_KESRA)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_TRANTIBUM)
            || $trusted->hasScope(AiTrustedNumber::SCOPE_CAMAT)
            || $trusted->role === AiTrustedNumber::ROLE_SUPER_ADMIN;

        if (! $allowed) {
            return $this->denyScope('pelayanan_capil / kesra / camat');
        }

        $loketService = app(WalkInLoketService::class);
        $parsed = $loketService->parseWhatsappCommand($rawArgs);
        if (! ($parsed['valid'] ?? false)) {
            return [
                'success' => false,
                'intent' => 'ai_manager_loket_usage',
                'reply' => "Format: *#loket <layanan> | <nama> | <desa> | [no_wa] | [selesai]*\nContoh: #loket nikah | Budi Santoso | ".(appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju').' | 081234567890',
                'state_update' => null,
            ];
        }

        $res = $loketService->createWalkIn($parsed, $trusted->user()->first(), $trusted);

        return [
            'success' => $res['success'],
            'intent' => 'ai_manager_loket_created',
            'reply' => $res['message'],
            'state_update' => null,
        ];
    }

    protected function handleAgendaCommand(AiTrustedNumber $trusted, string $rawArgs, WhatsappSession $session): ?array
    {
        if (! app(AgendaBotHandler::class)->hasAgendaScope($trusted)) {
            return $this->denyScope('camat / humas_berita / pemerintahan / kesra / pelayanan_capil');
        }

        $arg = trim($rawArgs);
        $argLower = mb_strtolower($arg);
        $cmdService = app(AgendaCommandService::class);

        // `#agenda tambah` tanpa argumen diteruskan ke Step 6 (AgendaBotHandler wizard)
        if ($argLower === 'tambah') {
            return null;
        }

        if ($arg === '' || in_array($argLower, ['hari ini', 'besok', 'minggu ini', 'daftar', 'list'], true)) {
            return [
                'success' => true,
                'intent' => 'ai_manager_agenda_list',
                'reply' => $cmdService->formatAdminList($argLower ?: 'upcoming'),
                'state_update' => null,
            ];
        }

        if (! $trusted->canExecuteMutation()) {
            return [
                'success' => false,
                'intent' => 'ai_manager_user_unlinked',
                'reply' => 'Akses ditolak: nomor WA Anda belum ditautkan ke akun pengguna aktif di Dashboard.',
                'state_update' => null,
            ];
        }

        if (preg_match('/^(?:batal|hapus)\s+#?(?:AGD-)?(\d+)$/iu', $arg, $m)) {
            $id = (int) $m[1];
            $agenda = Agenda::find($id);
            if (! $agenda) {
                return [
                    'success' => false,
                    'intent' => 'ai_manager_agenda_not_found',
                    'reply' => "Agenda *#AGD-{$id}* tidak ditemukan.",
                    'state_update' => null,
                ];
            }

            return $this->stageL2(
                $session,
                'agenda_cancel',
                ['id' => $agenda->id],
                "Batalkan agenda *#AGD-{$agenda->id}* (\"{$agenda->title}\", ".$agenda->agenda_date?->translatedFormat('d M Y').').'
            );
        }

        if (preg_match('/^tambah\s+(.+)$/iu', $arg, $m)) {
            $parsed = $cmdService->parseNaturalAgendaInput(trim($m[1]));
            if (! ($parsed['valid'] ?? false)) {
                return [
                    'success' => false,
                    'intent' => 'ai_manager_agenda_parse_error',
                    'reply' => (string) ($parsed['error'] ?? 'Format agenda tidak dikenali.'),
                    'state_update' => null,
                ];
            }

            $draft = $parsed['draft'];
            $conflicts = $cmdService->detectFacilityConflicts($draft);
            if ($conflicts !== []) {
                return [
                    'success' => false,
                    'intent' => 'ai_manager_agenda_conflict',
                    'reply' => $cmdService->formatConflictRejection($draft, $conflicts),
                    'state_update' => null,
                ];
            }

            $session->updateState(self::STATE_CONFIRM_L2, [
                'action' => 'agenda_create',
                'params' => ['draft' => $draft],
                'summary' => "Tambah agenda {$draft['title']}",
                'expires_at_ts' => now()->timestamp + self::CONFIRM_TTL_SECONDS,
            ]);

            return [
                'success' => true,
                'intent' => 'ai_manager_confirm_l2',
                'reply' => $cmdService->formatConfirmationPreview($draft),
                'state_update' => self::STATE_CONFIRM_L2,
            ];
        }

        return [
            'success' => true,
            'intent' => 'ai_manager_agenda_usage',
            'reply' => "Format perintah *#agenda*:\n• #agenda [hari ini|besok|minggu ini]\n• #agenda tambah <tanggal> <jam> <judul> di <lokasi>\n• #agenda tambah (mode panduan)\n• #agenda batal <ID>",
            'state_update' => null,
        ];
    }

    protected function denyScope(string $requiredScope): array
    {
        return [
            'success' => false,
            'intent' => 'ai_manager_scope_denied',
            'reply' => "Akses ditolak: perintah ini khusus bidang *{$requiredScope}*.",
            'state_update' => null,
        ];
    }

    protected function findTrustedSafely(string $phone): ?AiTrustedNumber
    {
        try {
            return AiTrustedNumber::findActiveByPhone($phone);
        } catch (\Throwable) {
            return null;
        }
    }
}
