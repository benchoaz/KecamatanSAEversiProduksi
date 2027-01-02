<?php

namespace App\Services\Security;

use App\Models\AiCommandLog;
use App\Models\AiTrustedNumber;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Services\AI\AiRouterService;
use App\Services\WhatsApp\WhatsAppManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Shared privileged executor for `sistem_keamanan` & `#sync` operations.
 * Invoked identically by WhatsApp (`AiManagerRouter`) and Telegram (`TelegramBreakGlassService`).
 */
class SystemSecurityExecutor
{
    public function __construct(
        protected SecurityControlService $securityControls,
        protected AiRouterService $aiRouter,
        protected TelegramSecurityService $telegram
    ) {}

    /**
     * @return array{success: bool, message: string}
     */
    public function executeBlockIp(AiTrustedNumber $actor, string $ip, int $hours = 24, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, "BLOKIR IP {$ip}", 'security_block_ip', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $res = $this->securityControls->blockIp(
            $ip,
            $hours,
            "Blokir darurat via {$channel} oleh {$actor->name}",
            $actor->id
        );

        $this->log($actor, "BLOKIR IP {$ip} {$hours}J", 'security_block_ip', $res['success'] ? 'executed' : 'failed', $res['message'], $channel);

        return ['success' => $res['success'], 'message' => $res['message']];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeUnblockIp(AiTrustedNumber $actor, string $ip, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, "BUKA BLOKIR IP {$ip}", 'security_unblock_ip', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $count = $this->securityControls->unblockIp($ip);
        $msg = $count > 0
            ? "Blokir untuk IP {$ip} telah dibuka ({$count} entri dinonaktifkan)."
            : "Tidak ditemukan blokir aktif untuk IP {$ip}.";

        $this->log($actor, "BUKA BLOKIR IP {$ip}", 'security_unblock_ip', 'executed', $msg, $channel);

        return ['success' => true, 'message' => $msg];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executePublicLockdown(AiTrustedNumber $actor, bool $enable, int $minutes = 60, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, 'MODE DARURAT PUBLIK '.($enable ? 'ON' : 'OFF'), 'security_public_lockdown', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $this->securityControls->setPublicLockdown(
            $enable,
            $minutes,
            'Mode darurat publik via '.$channel.' oleh '.$actor->name,
            $actor->id
        );

        $safeMinutes = max(5, min(1440, $minutes));
        $msg = $enable
            ? "MODE DARURAT PUBLIK *AKTIF* selama {$safeMinutes} menit. Formulir POST publik anonim ditutup sementara (503). Webhook WA/Telegram, pelacakan berkas, berita, dan dashboard admin tetap aktif."
            : 'MODE DARURAT PUBLIK *NONAKTIF*. Seluruh formulir pengajuan publik kembali dibuka.';

        $this->log($actor, 'MODE DARURAT PUBLIK '.($enable ? 'ON' : 'OFF'), 'security_public_lockdown', 'executed', $msg, $channel);

        return ['success' => true, 'message' => $msg];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeGowaWebhookLock(AiTrustedNumber $actor, bool $lock, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, $lock ? 'KUNCI WEBHOOK GOWA' : 'BUKA WEBHOOK GOWA', 'security_gowa_lock', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $this->securityControls->setGowaWebhookLock(
            $lock,
            ($lock ? 'Dikunci' : 'Dibuka')." via {$channel} oleh {$actor->name}",
            $actor->id
        );

        $msg = $lock
            ? 'Kill-Switch *KUNCI WEBHOOK GOWA* AKTIF. Seluruh webhook masuk GOWA kini ditolak (HTTP 503) hingga GOWA_WEBHOOK_SECRET diganti dan dibuka kembali.'
            : 'Kill-Switch webhook GOWA telah *DIBUKA*. Lalu lintas webhook WhatsApp kembali diproses normal.';

        $this->log($actor, $lock ? 'KUNCI WEBHOOK GOWA' : 'BUKA WEBHOOK GOWA', 'security_gowa_lock', 'executed', $msg, $channel);

        $appUpper = strtoupper((string) (appProfile()->app_name ?: 'KECAMATAN SAE'));
        $this->telegram->sendAlert(
            "[KEAMANAN {$appUpper}]\n{$msg}\nEksekutor: {$actor->name} (via {$channel})",
            'gowa_lock_'.($lock ? 'on' : 'off'),
            60
        );

        return ['success' => true, 'message' => $msg];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeFreezeOfficer(AiTrustedNumber $actor, string $targetPhone, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, "BEKUKAN PETUGAS {$targetPhone}", 'security_freeze_officer', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $normalized = AiTrustedNumber::normalizePhone($targetPhone);
        if ($normalized === '' || $normalized === $actor->phone_number) {
            return ['success' => false, 'message' => 'Tidak dapat membekukan nomor sendiri atau format nomor tidak valid.'];
        }

        $target = AiTrustedNumber::where('phone_number', $normalized)->first();
        if (! $target) {
            return ['success' => false, 'message' => "Nomor petugas {$normalized} tidak ditemukan."];
        }

        $target->update(['is_active' => false]);

        $webMsg = '';
        if ($target->user_id !== null) {
            User::where('id', $target->user_id)->update(['force_logout_at' => now()]);
            $webMsg = ' Sesi web akun terkait ikut diputus.';
        }

        $msg = "Akses petugas {$target->name} ({$normalized}) telah dibekukan.{$webMsg}";
        $this->log($actor, "BEKUKAN PETUGAS {$normalized}", 'security_freeze_officer', 'executed', $msg, $channel);

        return ['success' => true, 'message' => $msg];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeForceLogoutUser(AiTrustedNumber $actor, string $username, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, "PUTUS SESI USER {$username}", 'security_force_logout', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $cleanUser = trim($username);
        $user = User::where('username', $cleanUser)->first();
        if (! $user) {
            return ['success' => false, 'message' => "Akun username {$cleanUser} tidak ditemukan."];
        }

        if ($actor->user_id !== null && (int) $user->id === (int) $actor->user_id) {
            return ['success' => false, 'message' => 'Tidak dapat memutus sesi akun Anda sendiri.'];
        }

        $user->update(['force_logout_at' => now()]);

        $msg = "Sesi aktif akun {$user->username} telah ditandai untuk diputus otomatis pada request berikutnya.";
        $this->log($actor, "PUTUS SESI USER {$user->username}", 'security_force_logout', 'executed', $msg, $channel);

        return ['success' => true, 'message' => $msg];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeRevokeApiToken(AiTrustedNumber $actor, string $prefix, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, "BEKUKAN TOKEN API {$prefix}", 'security_revoke_token', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $clean = trim($prefix);
        if (mb_strlen($clean) < 6) {
            return ['success' => false, 'message' => 'Masukkan minimal 6 karakter prefix token API (contoh: bsk_live_a4f9).'];
        }

        $tokens = ApiToken::whereNull('revoked_at')
            ->where('token_prefix', 'like', $clean.'%')
            ->get();

        if ($tokens->isEmpty()) {
            return ['success' => false, 'message' => "Token API aktif dengan prefix {$clean} tidak ditemukan."];
        }

        if ($tokens->count() > 1) {
            return ['success' => false, 'message' => "Ditemukan {$tokens->count()} token dengan prefix {$clean}. Mohon masukkan prefix lebih spesifik."];
        }

        $token = $tokens->first();
        $token->revoke();

        $msg = "Token API {$token->name} ({$token->token_prefix}) berhasil dibekukan.";
        $this->log($actor, "BEKUKAN TOKEN API {$clean}", 'security_revoke_token', 'executed', $msg, $channel);

        return ['success' => true, 'message' => $msg];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeDisableWebhook(AiTrustedNumber $actor, int $webhookId, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, "MATIKAN WEBHOOK {$webhookId}", 'security_disable_webhook', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $endpoint = WebhookEndpoint::find($webhookId);
        if (! $endpoint) {
            return ['success' => false, 'message' => "Webhook mitra ID {$webhookId} tidak ditemukan."];
        }

        $endpoint->update(['is_active' => false]);

        $msg = "Webhook mitra #{$endpoint->id} ({$endpoint->name}) berhasil dinonaktifkan.";
        $this->log($actor, "MATIKAN WEBHOOK {$webhookId}", 'security_disable_webhook', 'executed', $msg, $channel);

        return ['success' => true, 'message' => $msg];
    }

    /**
     * Reset AI provider circuit breakers (L3 PIN, strictly `sistem_keamanan`).
     *
     * @return array{success: bool, message: string}
     */
    public function executeResetAiCircuit(AiTrustedNumber $actor, string $channel = 'whatsapp'): array
    {
        if ($err = $this->authorizeSecurityMutation($actor)) {
            $this->log($actor, '#reset-ai', 'security_reset_ai_circuit', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        foreach (['gemini', 'zai', 'openai'] as $provider) {
            $this->aiRouter->recordSuccess($provider);
        }

        $msg = 'Circuit breaker seluruh provider AI (Gemini, Z.AI, OpenAI) berhasil di-reset.';
        $this->log($actor, '#reset-ai', 'security_reset_ai_circuit', 'executed', $msg, $channel);

        return ['success' => true, 'message' => $msg];
    }

    /**
     * Refresh AI knowledge, officials, & FAQ caches (L2 YA — separated from #reset-ai).
     *
     * @return array{success: bool, message: string}
     */
    public function executeSyncKnowledge(AiTrustedNumber $actor, string $channel = 'whatsapp'): array
    {
        if (! $actor->canExecuteMutation()) {
            $err = 'Akses mutasi ditolak: nomor Anda harus aktif dan tertaut ke akun pengguna (user_id).';
            $this->log($actor, '#sync', 'sync_knowledge', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $allowed = $actor->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA)
            || $actor->hasScope(AiTrustedNumber::SCOPE_CAMAT)
            || $actor->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN);

        if (! $allowed) {
            $err = 'Perintah #sync hanya untuk bidang humas_berita, camat, atau sistem_keamanan.';
            $this->log($actor, '#sync', 'sync_knowledge', 'denied', $err, $channel);

            return ['success' => false, 'message' => $err];
        }

        $keys = [
            'whatsapp_ai_knowledge_blocks_v2',
            'ai_global_memories_active_prompt',
            'faq_search_all_v1',
        ];
        foreach ($keys as $key) {
            Cache::forget($key);
        }

        $msg = 'Cache pengetahuan AI, data pejabat, dan FAQ layanan berhasil disegarkan.';
        $this->log($actor, '#sync', 'sync_knowledge', 'executed', $msg, $channel);

        return ['success' => true, 'message' => $msg];
    }

    /**
     * Alert `sistem_keamanan` via Telegram & WhatsApp when a trusted number triggers 3-strike PIN lockout.
     */
    public function notifyPinLockout(AiTrustedNumber $target, string $channel): void
    {
        $this->securityControls->recordSecurityMetric('pin_lockout', $target->phone_number);

        $alert = "PERINGATAN KEAMANAN 24/7\n".
            "Salah PIN 3 kali pada nomor petugas: {$target->name} ({$target->phone_number})\n".
            "Kanal percobaan: {$channel}\n".
            'Status: Aksi Level 3 dikunci otomatis selama '.AiTrustedNumber::PIN_LOCK_MINUTES.' menit.';

        $this->telegram->sendAlert($alert, 'pin_lockout_'.$target->id, 300);

        try {
            $admins = AiTrustedNumber::where('is_active', true)->get()
                ->filter(fn (AiTrustedNumber $n) => $n->isEffectivelyActive()
                    && $n->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)
                    && $n->id !== $target->id);

            foreach ($admins as $admin) {
                WhatsAppManager::send($admin->phone_number, "*{$alert}*");
            }
        } catch (\Throwable) {
            Log::warning('[SystemSecurityExecutor] Gagal mengirim alert lockout WA');
        }
    }

    protected function authorizeSecurityMutation(AiTrustedNumber $actor): ?string
    {
        if (! $actor->canExecuteMutation()) {
            return 'Akses ditolak: nomor Anda harus aktif dan tertaut ke akun pengguna (user_id) yang aktif.';
        }

        if (! $actor->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)) {
            return 'Akses ditolak: perintah ini khusus bidang sistem_keamanan.';
        }

        return null;
    }

    protected function log(
        AiTrustedNumber $actor,
        string $raw,
        string $action,
        string $status,
        string $summary,
        string $channel
    ): void {
        try {
            AiCommandLog::create([
                'trusted_number_id' => $actor->id,
                'phone_number' => $actor->phone_number,
                'raw_message' => mb_substr("[{$channel}] {$raw}", 0, 2000),
                'parsed_action' => $action,
                'parsed_payload' => ['channel' => $channel, 'actor_user_id' => $actor->user_id],
                'execution_status' => $status,
                'response_summary' => mb_substr($summary, 0, 1000),
                'created_at' => Carbon::now('Asia/Jakarta'),
            ]);
        } catch (\Throwable) {
        }
    }
}
