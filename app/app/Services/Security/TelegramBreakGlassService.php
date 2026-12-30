<?php

namespace App\Services\Security;

use App\Models\AiTrustedNumber;
use Illuminate\Support\Facades\Cache;

/**
 * 2-Way Break-Glass emergency command handler for Telegram Admin IT (`sistem_keamanan`).
 * Uses 5-minute confirmation TTL and shares Fail-Closed PIN + 3-strike lockout with WhatsApp.
 */
class TelegramBreakGlassService
{
    public const CONFIRM_TTL_SECONDS = 300;

    public function __construct(
        protected SystemHealthService $healthService,
        protected SystemSecurityExecutor $executor
    ) {}

    public function handleIncoming(AiTrustedNumber $actor, string $chatId, string $rawText): string
    {
        $text = trim($rawText);
        if ($text === '') {
            return $this->helpText($actor);
        }

        $lower = strtolower($text);
        $stateKey = "tg_bg_state:{$chatId}";
        $pending = Cache::get($stateKey);

        if (is_array($pending) && ! empty($pending['action'])) {
            if (in_array($lower, ['batal', '/batal', '0', 'tidak', 'cancel'], true)) {
                Cache::forget($stateKey);

                return 'Perintah dibatalkan. Tidak ada perubahan yang dijalankan.';
            }

            return $this->handlePendingState($actor, $stateKey, $pending, $text);
        }

        if (in_array($lower, ['/bantuan', '/start', '/help', 'bantuan'], true)) {
            return $this->helpText($actor);
        }

        if ($lower === '/server') {
            return $this->healthService->formatServerReport();
        }

        if ($lower === '/keamanan') {
            return $this->healthService->formatSecurityReport();
        }

        if ($lower === '/status_gowa') {
            return $this->healthService->formatGowaStatusReport();
        }

        // L2 commands (confirm with YA)
        if ($lower === '/sync') {
            return $this->stageL2($stateKey, 'sync', [], 'Segarkan cache pengetahuan AI, data pejabat, dan FAQ layanan.');
        }

        if (preg_match('/^\/matikan_webhook\s+(\d+)$/i', $text, $m)) {
            $id = (int) $m[1];

            return $this->stageL2($stateKey, 'disable_webhook', ['id' => $id], "Nonaktifkan Webhook mitra #{$id}.");
        }

        // L3 commands (fail-closed PIN required)
        if ($lower === '/kunci_gowa') {
            return $this->stageL3($actor, $stateKey, 'gowa_lock', ['lock' => true], 'KUNCI WEBHOOK GOWA (seluruh webhook WA masuk akan ditolak HTTP 503).');
        }

        if ($lower === '/buka_gowa') {
            return $this->stageL3($actor, $stateKey, 'gowa_lock', ['lock' => false], 'BUKA WEBHOOK GOWA (webhook WA masuk kembali normal).');
        }

        if (preg_match('/^\/blokir_ip\s+(\S+)(?:\s+(\d+)[jh]?)?$/i', $text, $m)) {
            $ip = trim($m[1]);
            $hours = isset($m[2]) ? (int) $m[2] : 24;
            if (preg_match('/h$/i', $text)) {
                $hours = max(1, (int) $m[2]) * 24;
            }

            return $this->stageL3($actor, $stateKey, 'block_ip', ['ip' => $ip, 'hours' => $hours], "BLOKIR IP {$ip} selama {$hours} jam.");
        }

        if (preg_match('/^\/buka_ip\s+(\S+)$/i', $text, $m)) {
            $ip = trim($m[1]);

            return $this->stageL3($actor, $stateKey, 'unblock_ip', ['ip' => $ip], "BUKA BLOKIR IP {$ip}.");
        }

        if (preg_match('/^\/darurat_on(?:\s+(\d+))?$/i', $text, $m)) {
            $minutes = isset($m[1]) ? (int) $m[1] : 60;

            return $this->stageL3($actor, $stateKey, 'public_lockdown', ['enable' => true, 'minutes' => $minutes], "AKTIFKAN MODE DARURAT PUBLIK selama {$minutes} menit.");
        }

        if ($lower === '/darurat_off') {
            return $this->stageL3($actor, $stateKey, 'public_lockdown', ['enable' => false, 'minutes' => 0], 'NONAKTIFKAN MODE DARURAT PUBLIK.');
        }

        if (preg_match('/^\/bekukan_petugas\s+(\S+)$/i', $text, $m)) {
            $phone = trim($m[1]);

            return $this->stageL3($actor, $stateKey, 'freeze_officer', ['phone' => $phone], "BEKUKAN akses petugas WA {$phone} & putus sesi web terkait.");
        }

        if (preg_match('/^\/putus_sesi\s+(\S+)$/i', $text, $m)) {
            $username = trim($m[1]);

            return $this->stageL3($actor, $stateKey, 'force_logout', ['username' => $username], "PUTUS SESI aktif akun web {$username}.");
        }

        if (preg_match('/^\/bekukan_token\s+(\S+)$/i', $text, $m)) {
            $prefix = trim($m[1]);

            return $this->stageL3($actor, $stateKey, 'revoke_token', ['prefix' => $prefix], "BEKUKAN token API mitra ber-prefix {$prefix}.");
        }

        if ($lower === '/reset_ai') {
            return $this->stageL3($actor, $stateKey, 'reset_ai', [], 'RESET circuit breaker seluruh provider AI (Gemini, Z.AI, OpenAI).');
        }

        return "Perintah tidak dikenali.\nKetik /bantuan untuk melihat daftar perintah darurat Telegram Break-Glass.";
    }

    protected function stageL2(string $stateKey, string $action, array $params, string $summary): string
    {
        Cache::put($stateKey, [
            'level' => 2,
            'action' => $action,
            'params' => $params,
            'summary' => $summary,
        ], now()->addSeconds(self::CONFIRM_TTL_SECONDS));

        return "KONFIRMASI LEVEL 2\n{$summary}\n\nBalas YA dalam 5 menit untuk menjalankan, atau BATAL untuk membatalkan.";
    }

    protected function stageL3(AiTrustedNumber $actor, string $stateKey, string $action, array $params, string $summary): string
    {
        if (! $actor->canExecuteMutation()) {
            return 'Akses ditolak: akun Telegram ini belum tertaut ke user_id aktif.';
        }

        if (! $actor->hasPin()) {
            return 'Akses ditolak (Fail-Closed): PIN keamanan belum diatur pada nomor petugas Anda.';
        }

        if ($actor->isPinLocked()) {
            $mins = $actor->pinLockRemainingMinutes();

            return "Aksi Level 3 sedang dikunci karena 3x salah PIN. Coba lagi dalam {$mins} menit.";
        }

        Cache::put($stateKey, [
            'level' => 3,
            'action' => $action,
            'params' => $params,
            'summary' => $summary,
        ], now()->addSeconds(self::CONFIRM_TTL_SECONDS));

        return "KONFIRMASI LEVEL 3 (WAJIB PIN)\n{$summary}\n\nBalas PIN Anda (atau YA <PIN>) dalam 5 menit, atau BATAL untuk membatalkan.";
    }

    protected function handlePendingState(AiTrustedNumber $actor, string $stateKey, array $pending, string $text): string
    {
        $level = (int) ($pending['level'] ?? 2);

        if ($level === 2) {
            if (! in_array(strtolower($text), ['ya', 'ok', 'setuju', 'lanjut'], true)) {
                return 'Mohon balas YA untuk melanjutkan, atau BATAL untuk membatalkan.';
            }

            Cache::forget($stateKey);

            return $this->dispatchAction($actor, (string) $pending['action'], (array) ($pending['params'] ?? []))['message'];
        }

        // L3 PIN verification (shared lockout across WhatsApp & Telegram)
        if ($actor->isPinLocked()) {
            Cache::forget($stateKey);

            return 'Aksi dibatalkan: akun sedang terkunci karena 3x salah PIN. Coba lagi dalam '.$actor->pinLockRemainingMinutes().' menit.';
        }

        $candidatePin = trim((string) preg_replace('/^ya\s+/i', '', $text));
        if (! $actor->verifyPinFailClosed($candidatePin)) {
            $fail = $actor->recordPinFailure();
            if ($fail['locked']) {
                Cache::forget($stateKey);
                $this->executor->notifyPinLockout($actor, 'telegram');

                return 'PIN salah 3 kali. Aksi Level 3 dikunci selama '.AiTrustedNumber::PIN_LOCK_MINUTES.' menit dan peringatan telah dikirim.';
            }

            $remaining = AiTrustedNumber::MAX_PIN_ATTEMPTS - $fail['attempts'];

            return "PIN tidak cocok. Sisa percobaan: {$remaining} kali. Masukkan PIN atau balas BATAL.";
        }

        $actor->resetPinFailures();
        Cache::forget($stateKey);

        return $this->dispatchAction($actor, (string) $pending['action'], (array) ($pending['params'] ?? []))['message'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function dispatchAction(AiTrustedNumber $actor, string $action, array $params): array
    {
        return match ($action) {
            'sync' => $this->executor->executeSyncKnowledge($actor, 'telegram'),
            'disable_webhook' => $this->executor->executeDisableWebhook($actor, (int) ($params['id'] ?? 0), 'telegram'),
            'gowa_lock' => $this->executor->executeGowaWebhookLock($actor, (bool) ($params['lock'] ?? true), 'telegram'),
            'block_ip' => $this->executor->executeBlockIp($actor, (string) ($params['ip'] ?? ''), (int) ($params['hours'] ?? 24), 'telegram'),
            'unblock_ip' => $this->executor->executeUnblockIp($actor, (string) ($params['ip'] ?? ''), 'telegram'),
            'public_lockdown' => $this->executor->executePublicLockdown($actor, (bool) ($params['enable'] ?? false), (int) ($params['minutes'] ?? 60), 'telegram'),
            'freeze_officer' => $this->executor->executeFreezeOfficer($actor, (string) ($params['phone'] ?? ''), 'telegram'),
            'force_logout' => $this->executor->executeForceLogoutUser($actor, (string) ($params['username'] ?? ''), 'telegram'),
            'revoke_token' => $this->executor->executeRevokeApiToken($actor, (string) ($params['prefix'] ?? ''), 'telegram'),
            'reset_ai' => $this->executor->executeResetAiCircuit($actor, 'telegram'),
            default => ['success' => false, 'message' => 'Aksi tidak dikenal.'],
        };
    }

    protected function helpText(AiTrustedNumber $actor): string
    {
        return implode("\n", [
            'PANDUAN DARURAT TELEGRAM BREAK-GLASS',
            "Admin: {$actor->name} (sistem_keamanan)",
            '',
            'Pantau (L1):',
            '• /server — kesehatan VPS, 12 container, antrean, AI & GOWA',
            '• /keamanan — ringkasan keamanan 24 jam & audit host',
            '• /status_gowa — status koneksi & Kill-Switch GOWA',
            '',
            'Operasional (L2 — konfirmasi YA):',
            '• /sync — segarkan cache pengetahuan AI & FAQ',
            '• /matikan_webhook <id> — nonaktifkan webhook mitra',
            '',
            'Pertahanan Kritis (L3 — wajib PIN fail-closed):',
            '• /kunci_gowa — tolak semua webhook GOWA (HTTP 503)',
            '• /buka_gowa — buka kembali webhook GOWA',
            '• /blokir_ip <ip> [24J/7H] — blokir IP penyerang',
            '• /buka_ip <ip> — buka blokir IP',
            '• /darurat_on [menit] / /darurat_off — kunci POST publik',
            '• /bekukan_petugas <nomor_wa> — bekukan akses petugas',
            '• /putus_sesi <username> — putus sesi web akun',
            '• /bekukan_token <prefix> — cabut token API mitra',
            '• /reset_ai — reset circuit breaker AI',
        ]);
    }
}
