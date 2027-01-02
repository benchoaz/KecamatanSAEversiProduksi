<?php

namespace App\Services\WhatsApp;

use App\Models\AiCommandLog;
use App\Models\AiGlobalMemory;
use App\Models\AiTrustedNumber;
use App\Models\PublicService;
use App\Models\WhatsappSession;
use App\Services\ProbolinggoOfficialsService;
use App\Services\Security\SystemSecurityExecutor;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

class TrustedCommandHandler
{
    public const STATE_CONFIRM_ACTION = 'TRUSTED_CONFIRM_ACTION';

    public const STATE_CONFIRM_PIN = 'TRUSTED_CONFIRM_PIN';

    protected TrustedMemoryService $memoryService;

    public function __construct(TrustedMemoryService $memoryService)
    {
        $this->memoryService = $memoryService;
    }

    /**
     * Entry point called before normal citizen IntentHandler routing.
     * Returns null if sender is not an active trusted number or message is a normal citizen chat.
     */
    public function tryHandle(string $phone, string $message, WhatsappSession $session): ?array
    {
        $trusted = AiTrustedNumber::findActiveByPhone($phone);
        if (! $trusted) {
            return null;
        }

        $trimmed = trim($message);
        if ($trimmed === '') {
            return null;
        }

        // 1. Explicit deterministic commands (# or /)
        if (str_starts_with($trimmed, '#') || str_starts_with($trimmed, '/')) {
            $cmdHead = strtolower(preg_split('/\s+/', ltrim($trimmed, '#/ '), 2)[0] ?? '');
            if (in_array($cmdHead, ['berita', 'promo', 'video'], true)) {
                return null;
            }

            return $this->handleExplicitCommand($trusted, $trimmed, $session);
        }

        // 2. Natural-language command (only when strict trigger words are present)
        if ($this->memoryService->hasNaturalCommandTrigger($trimmed)) {
            $activeList = AiGlobalMemory::activeNow()
                ->orderByDesc('updated_at')
                ->limit(15)
                ->get(['id', 'topic_key', 'category', 'content'])
                ->toArray();

            $extracted = $this->memoryService->extractNaturalCommand($trimmed, $activeList);
            if ($extracted) {
                return $this->stageNaturalCommand($trusted, $trimmed, $extracted, $session);
            }
        }

        // 3. Otherwise let trusted user chat normally as a citizen (useful for testing bot replies)
        return null;
    }

    /**
     * Handle active TRUSTED_CONFIRM_ACTION and TRUSTED_CONFIRM_PIN session states.
     */
    public function handleSessionState(WhatsappSession $session, string $message): array
    {
        $trusted = AiTrustedNumber::findActiveByPhone($session->phone);
        $trimmed = trim($message);
        $lower = strtolower($trimmed);

        if (! $trusted) {
            $session->clear();

            return [
                'success' => false,
                'intent' => 'trusted_denied',
                'reply' => 'Akses nomor khusus Anda sudah tidak aktif. Sesi dibatalkan.',
                'state_update' => null,
            ];
        }

        $pending = $session->temp_data ?? [];
        if (empty($pending) || empty($pending['action'])) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'trusted_session_expired',
                'reply' => 'Sesi konfirmasi sudah berakhir. Silakan kirim ulang perintah Anda.',
                'state_update' => null,
            ];
        }

        if (
            $lower === '0'
            || app(CancelIntentDetector::class)->isCancel($trimmed, "Konfirmasi perintah admin ({$session->state})", [
                'allow_simple_no' => true,
            ])
        ) {
            $this->logCommand($trusted, $trimmed, (string) $pending['action'], $pending, null, 'cancelled', 'Dibatalkan oleh admin.');
            $session->clear();

            return [
                'success' => true,
                'intent' => 'trusted_cancelled',
                'reply' => 'Perintah dibatalkan. Tidak ada perubahan pada memori AI.',
                'state_update' => null,
            ];
        }

        if ($session->state === self::STATE_CONFIRM_PIN) {
            if ($trusted->isPinLocked()) {
                $session->clear();

                return [
                    'success' => false,
                    'intent' => 'trusted_pin_locked',
                    'reply' => 'Aksi Level 3 sedang dikunci karena 3x salah PIN. Coba lagi dalam '.$trusted->pinLockRemainingMinutes().' menit.',
                    'state_update' => null,
                ];
            }

            if (! $trusted->verifyPinFailClosed($trimmed)) {
                $fail = $trusted->recordPinFailure();
                if ($fail['locked']) {
                    $this->logCommand($trusted, '[PIN_REDACTED]', (string) $pending['action'], ['reason' => 'max_pin_attempts'], null, 'denied', 'PIN salah 3 kali (lockout 30 menit).');
                    app(SystemSecurityExecutor::class)->notifyPinLockout($trusted, 'whatsapp');
                    $session->clear();

                    return [
                        'success' => false,
                        'intent' => 'trusted_pin_locked',
                        'reply' => 'PIN salah 3 kali. Perintah dibatalkan dan akses Level 3 dikunci selama '.AiTrustedNumber::PIN_LOCK_MINUTES.' menit demi keamanan.',
                        'state_update' => null,
                    ];
                }

                $remaining = AiTrustedNumber::MAX_PIN_ATTEMPTS - $fail['attempts'];

                return [
                    'success' => false,
                    'intent' => 'trusted_pin_retry',
                    'reply' => "PIN tidak cocok. Sisa percobaan: {$remaining} kali. Masukkan PIN Anda atau balas *BATAL*.",
                    'state_update' => self::STATE_CONFIRM_PIN,
                ];
            }

            $trusted->resetPinFailures();
            // PIN verified — execute without storing plaintext PIN in command logs
            $result = $this->executeStagedAction($trusted, $pending, '[PIN_VERIFIED]');
            $session->clear();

            return $result;
        }

        // STATE_CONFIRM_ACTION
        if (app(CancelIntentDetector::class)->isConfirm($trimmed, 'Konfirmasi penyimpanan perintah admin ke memori AI')) {
            $result = $this->executeStagedAction($trusted, $pending, $trimmed);
            $session->clear();

            return $result;
        }

        return [
            'success' => true,
            'intent' => 'trusted_confirm_reminder',
            'reply' => 'Mohon balas *YA* untuk menyimpan perubahan, atau *BATAL* untuk membatalkan.',
            'state_update' => self::STATE_CONFIRM_ACTION,
        ];
    }

    /**
     * Dispatch explicit # / commands.
     */
    private function handleExplicitCommand(AiTrustedNumber $trusted, string $raw, WhatsappSession $session): array
    {
        $body = ltrim($raw, '#/ ');
        $parts = preg_split('/\s+/', $body, 2);
        $cmd = strtolower($parts[0] ?? '');
        $args = trim($parts[1] ?? '');

        $trusted->update(['last_command_at' => Carbon::now('Asia/Jakarta')]);

        return match ($cmd) {
            'bantuan', 'help' => $this->cmdHelp($trusted),
            'daftar', 'list', 'memori' => $this->cmdList($trusted),
            'cari', 'search' => $this->cmdSearch($trusted, $args),
            'status' => $this->cmdStatus($trusted),
            'sync', 'refresh' => $this->cmdSync($trusted),
            'catat', 'info', 'simpan' => $this->cmdCatat($trusted, $raw, $args, $session),
            'update', 'ubah' => $this->cmdUpdate($trusted, $raw, $args, $session),
            'hapus', 'arsip', 'nonaktifkan' => $this->cmdDeactivate($trusted, $raw, $args, $session),
            'perpanjang', 'extend' => $this->cmdExtend($trusted, $raw, $args),
            'setujui', 'approve' => $this->cmdApprove($trusted, $raw, $args),
            'perintah', 'instruksi' => $this->cmdInstruction($trusted, $raw, $args, $session),
            default => [
                'success' => true,
                'intent' => 'trusted_unknown_cmd',
                'reply' => "Perintah *#{$cmd}* tidak dikenali.\nKetik *#bantuan* untuk melihat daftar perintah khusus.",
                'state_update' => null,
            ],
        };
    }

    private function cmdHelp(AiTrustedNumber $trusted): array
    {
        $reply = "*PANDUAN PERINTAH KHUSUS AI BOT*\n";
        $reply .= "Halo {$trusted->name} ({$trusted->role_label}).\n\n";
        $reply .= "Perintah cepat:\n";
        $reply .= "• #catat <isi> — Simpan info baru (default 7 hari)\n";
        $reply .= "• #catat <kategori> <durasi> <isi> — Contoh: #catat layanan 3h Blanko KTP kosong\n";
        $reply .= "  Kategori: pengumuman, layanan, jadwal, kegiatan, kebijakan, pejabat\n";
        $reply .= "  Durasi: 1h, 3h, 7h, 30h, permanen\n";
        $reply .= "• #daftar — Lihat memori aktif saat ini\n";
        $reply .= "• #cari <kata> — Cari memori aktif\n";

        if ($trusted->canManageGlobalMemories()) {
            $reply .= "• #update M-12 <isi baru> — Ganti info lama dengan versi baru\n";
            $reply .= "• #hapus M-12 — Nonaktifkan memori tertentu\n";
            $reply .= "• #perpanjang M-12 7h — Perpanjang masa berlaku\n";
            $reply .= "• #setujui M-12 — Setujui usulan kontributor\n";
            $reply .= "• #sync — Segarkan cache AI, data pejabat, & FAQ\n";
            $reply .= "• #status — Cek ringkasan bot & antrean berkas\n";
        }

        if ($trusted->canModifySystemInstruction()) {
            $reply .= "• #perintah <instruksi> — Tambah aturan perilaku AI\n";
        }

        $reply .= "\nAnda juga bisa menulis bahasa biasa, contoh:\n";
        $reply .= '"Bot, catat ya: besok loket tutup jam 12.00 karena rakor."';

        return [
            'success' => true,
            'intent' => 'trusted_help',
            'reply' => $reply,
            'state_update' => null,
        ];
    }

    private function cmdList(AiTrustedNumber $trusted): array
    {
        $active = AiGlobalMemory::activeNow()
            ->orderByDesc('priority')
            ->orderByDesc('updated_at')
            ->limit(15)
            ->get();

        $pendingCount = AiGlobalMemory::where('status', AiGlobalMemory::STATUS_PENDING)->count();

        if ($active->isEmpty() && $pendingCount === 0) {
            return [
                'success' => true,
                'intent' => 'trusted_list',
                'reply' => "Belum ada memori global AI yang aktif.\nKetik #catat <isi informasi> untuk menambahkan.",
                'state_update' => null,
            ];
        }

        $lines = ["*MEMORI GLOBAL AI AKTIF ({$active->count()}/".TrustedMemoryService::MAX_ACTIVE_IN_PROMPT.')*'];
        foreach ($active as $m) {
            $exp = $m->expires_at ? $m->expires_at->timezone('Asia/Jakarta')->format('d/m/Y') : 'Permanen';
            $lines[] = "- *{$m->code}* [{$m->category}] ({$exp}): ".Str::limit($m->content, 95);
        }

        if ($pendingCount > 0) {
            $lines[] = "\nMenunggu persetujuan: *{$pendingCount}* entri (kelola via #setujui M-ID atau Dashboard Web).";
        }

        $this->logCommand($trusted, '#daftar', 'list', null, null, 'executed', 'Menampilkan '.$active->count().' memori aktif.');

        return [
            'success' => true,
            'intent' => 'trusted_list',
            'reply' => implode("\n", $lines),
            'state_update' => null,
        ];
    }

    private function cmdSearch(AiTrustedNumber $trusted, string $query): array
    {
        if ($query === '') {
            return [
                'success' => true,
                'intent' => 'trusted_search',
                'reply' => 'Format: #cari <kata kunci> (contoh: #cari blanko).',
                'state_update' => null,
            ];
        }

        $matches = AiGlobalMemory::activeNow()
            ->where(function ($q) use ($query) {
                $q->where('content', 'like', "%{$query}%")
                    ->orWhere('title', 'like', "%{$query}%")
                    ->orWhere('topic_key', 'like', "%{$query}%");
            })
            ->orderByDesc('updated_at')
            ->limit(10)
            ->get();

        if ($matches->isEmpty()) {
            return [
                'success' => true,
                'intent' => 'trusted_search',
                'reply' => "Tidak ditemukan memori aktif dengan kata kunci \"{$query}\".",
                'state_update' => null,
            ];
        }

        $lines = ["*HASIL PENCARIAN MEMORI: \"{$query}\"*"];
        foreach ($matches as $m) {
            $exp = $m->expires_at ? $m->expires_at->timezone('Asia/Jakarta')->format('d/m/Y') : 'Permanen';
            $lines[] = "- *{$m->code}* [{$m->category}] ({$exp}): ".Str::limit($m->content, 110);
        }

        return [
            'success' => true,
            'intent' => 'trusted_search',
            'reply' => implode("\n", $lines),
            'state_update' => null,
        ];
    }

    private function cmdStatus(AiTrustedNumber $trusted): array
    {
        if (! $trusted->canManageGlobalMemories()) {
            return $this->denyResponse($trusted, '#status', 'status', 'Hanya Editor atau Super Admin yang dapat melihat status sistem.');
        }

        $activeMem = AiGlobalMemory::activeNow()->count();
        $pendingMem = AiGlobalMemory::where('status', AiGlobalMemory::STATUS_PENDING)->count();
        $trustedCount = AiTrustedNumber::where('is_active', true)->count();
        $todayServices = PublicService::whereDate('created_at', Carbon::today('Asia/Jakarta'))->count();
        $waitingServices = PublicService::where('status', PublicService::STATUS_MENUNGGU)->count();

        $appLabel = strtoupper((string) (appProfile()->app_name ?: 'KECAMATAN SAE'));
        $reply = "*STATUS BOT & MEMORI AI {$appLabel}*\n";
        $reply .= '- Waktu Server: '.Carbon::now('Asia/Jakarta')->format('d M Y, H:i')." WIB\n";
        $reply .= "- Nomor Khusus Aktif: {$trustedCount}\n";
        $reply .= "- Memori Global Aktif: {$activeMem}/".TrustedMemoryService::MAX_ACTIVE_IN_PROMPT."\n";
        $reply .= "- Usulan Menunggu Persetujuan: {$pendingMem}\n";
        $reply .= "- Permohonan Masuk Hari Ini: {$todayServices}\n";
        $reply .= "- Berkas Menunggu Verifikasi: {$waitingServices}";

        $this->logCommand($trusted, '#status', 'status', null, null, 'executed', 'Cek status sistem.');

        return [
            'success' => true,
            'intent' => 'trusted_status',
            'reply' => $reply,
            'state_update' => null,
        ];
    }

    private function cmdSync(AiTrustedNumber $trusted): array
    {
        if (! $trusted->canManageGlobalMemories()) {
            return $this->denyResponse($trusted, '#sync', 'sync', 'Hanya Editor atau Super Admin yang dapat menyinkronkan memori AI.');
        }

        $expired = $this->memoryService->expireStaleMemories();
        $this->memoryService->flushAiKnowledgeCache();

        $pejabatNote = 'tetap memakai data terakhir';
        try {
            $res = app(ProbolinggoOfficialsService::class)->sync();
            $pejabatNote = "{$res['count']} pejabat (update {$res['last_updated']})";
        } catch (\Throwable $e) {
            // Keep graceful fallback
        }

        try {
            Artisan::call('faq:sync-services');
        } catch (\Throwable $e) {
            // Ignore non-critical FAQ sync error
        }

        $reply = "*SINKRONISASI MEMORI AI SELESAI*\n";
        $reply .= "- Cache pengetahuan AI disegarkan.\n";
        $reply .= "- Memori kedaluwarsa dibersihkan: {$expired}\n";
        $reply .= "- Data pejabat Pemkab Probolinggo: {$pejabatNote}\n";
        $reply .= '- FAQ layanan tersinkron.';

        $this->logCommand($trusted, '#sync', 'sync', ['expired' => $expired], null, 'executed', $pejabatNote);

        return [
            'success' => true,
            'intent' => 'trusted_sync',
            'reply' => $reply,
            'state_update' => null,
        ];
    }

    private function cmdCatat(AiTrustedNumber $trusted, string $raw, string $args, WhatsappSession $session): array
    {
        if ($args === '') {
            return [
                'success' => true,
                'intent' => 'trusted_catat_usage',
                'reply' => "Format:\n#catat <isi informasi>\natau\n#catat <kategori> <durasi> <isi>\n\nContoh:\n#catat layanan 3h Blanko KTP-el sedang kosong hingga Senin.",
                'state_update' => null,
            ];
        }

        $tokens = preg_split('/\s+/', $args) ?: [];
        $category = 'pengumuman';
        $isPermanent = false;
        $expiresAt = null;

        // Optional token 1: category or duration
        if (! empty($tokens)) {
            $firstLower = strtolower($tokens[0]);
            if (array_key_exists($firstLower, AiGlobalMemory::CATEGORIES) && $firstLower !== 'instruksi_ai') {
                $category = $firstLower;
                array_shift($tokens);
            }
        }

        // Optional next token: duration
        if (! empty($tokens)) {
            $dur = $this->memoryService->parseDurationToken($tokens[0]);
            if ($dur['matched']) {
                $isPermanent = $dur['is_permanent'];
                $expiresAt = $dur['expires_at']?->toIso8601String();
                array_shift($tokens);
            }
        }

        $content = trim(implode(' ', $tokens));
        if ($content === '') {
            return [
                'success' => true,
                'intent' => 'trusted_catat_empty',
                'reply' => 'Isi informasi masih kosong. Mohon sertakan teks informasi setelah kategori/durasi.',
                'state_update' => null,
            ];
        }

        $staged = [
            'action' => 'create',
            'category' => $category,
            'topic_key' => Str::slug(Str::words($content, 5, ''), '_'),
            'title' => Str::limit($content, 72, '...'),
            'content' => $this->memoryService->sanitizeContent($content),
            'is_permanent' => $isPermanent,
            'expires_at' => $expiresAt,
            'priority' => $category === 'layanan' ? 8 : 6,
            'raw_message' => $raw,
        ];

        return $this->promptConfirmation($trusted, $staged, $session, false);
    }

    private function cmdUpdate(AiTrustedNumber $trusted, string $raw, string $args, WhatsappSession $session): array
    {
        if (! $trusted->canManageGlobalMemories()) {
            return $this->denyResponse($trusted, $raw, 'update', 'Hanya Editor atau Super Admin yang dapat memperbarui memori.');
        }

        $parts = preg_split('/\s+/', $args, 2);
        $targetId = $this->parseMemoryId($parts[0] ?? '');
        $newContent = trim($parts[1] ?? '');

        if (! $targetId || $newContent === '') {
            return [
                'success' => true,
                'intent' => 'trusted_update_usage',
                'reply' => 'Format: #update M-12 <isi informasi terbaru>',
                'state_update' => null,
            ];
        }

        $memory = AiGlobalMemory::find($targetId);
        if (! $memory) {
            return [
                'success' => true,
                'intent' => 'trusted_not_found',
                'reply' => "Memori *M-{$targetId}* tidak ditemukan.",
                'state_update' => null,
            ];
        }

        $staged = [
            'action' => 'update',
            'target_memory_id' => $memory->id,
            'category' => $memory->category,
            'topic_key' => $memory->topic_key,
            'content' => $this->memoryService->sanitizeContent($newContent),
            'is_permanent' => is_null($memory->expires_at),
            'expires_at' => $memory->expires_at?->toIso8601String(),
            'raw_message' => $raw,
        ];

        return $this->promptConfirmation($trusted, $staged, $session, false);
    }

    private function cmdDeactivate(AiTrustedNumber $trusted, string $raw, string $args, WhatsappSession $session): array
    {
        if (! $trusted->canManageGlobalMemories()) {
            return $this->denyResponse($trusted, $raw, 'deactivate', 'Hanya Editor atau Super Admin yang dapat menghapus memori.');
        }

        $targetId = $this->parseMemoryId($args);
        if (! $targetId) {
            return [
                'success' => true,
                'intent' => 'trusted_delete_usage',
                'reply' => 'Format: #hapus M-12 (gunakan #daftar untuk melihat kode memori).',
                'state_update' => null,
            ];
        }

        $memory = AiGlobalMemory::find($targetId);
        if (! $memory) {
            return [
                'success' => true,
                'intent' => 'trusted_not_found',
                'reply' => "Memori *M-{$targetId}* tidak ditemukan.",
                'state_update' => null,
            ];
        }

        $staged = [
            'action' => 'deactivate',
            'target_memory_id' => $memory->id,
            'category' => $memory->category,
            'content' => $memory->content,
            'raw_message' => $raw,
        ];

        $requirePin = (is_null($memory->expires_at) || $memory->category === 'instruksi_ai');

        return $this->promptConfirmation($trusted, $staged, $session, $requirePin);
    }

    private function cmdExtend(AiTrustedNumber $trusted, string $raw, string $args): array
    {
        if (! $trusted->canManageGlobalMemories()) {
            return $this->denyResponse($trusted, $raw, 'extend', 'Hanya Editor atau Super Admin yang dapat memperpanjang memori.');
        }

        $parts = preg_split('/\s+/', $args, 2);
        $targetId = $this->parseMemoryId($parts[0] ?? '');
        $durToken = trim($parts[1] ?? '7h');

        if (! $targetId) {
            return [
                'success' => true,
                'intent' => 'trusted_extend_usage',
                'reply' => 'Format: #perpanjang M-12 7h atau #perpanjang M-12 permanen.',
                'state_update' => null,
            ];
        }

        $memory = AiGlobalMemory::find($targetId);
        if (! $memory) {
            return [
                'success' => true,
                'intent' => 'trusted_not_found',
                'reply' => "Memori *M-{$targetId}* tidak ditemukan.",
                'state_update' => null,
            ];
        }

        $dur = $this->memoryService->parseDurationToken($durToken);
        if (! $dur['matched']) {
            return [
                'success' => true,
                'intent' => 'trusted_extend_usage',
                'reply' => 'Durasi tidak valid. Gunakan contoh 3h, 7h, 30h, atau permanen.',
                'state_update' => null,
            ];
        }

        $updated = $this->memoryService->extendMemory($memory, $dur['expires_at'], $dur['is_permanent']);
        $expLabel = $updated->expires_at ? $updated->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : 'Permanen';
        $this->logCommand($trusted, $raw, 'extend', ['duration' => $durToken], $updated->id, 'executed', "Diperpanjang s.d. {$expLabel}");

        return [
            'success' => true,
            'intent' => 'trusted_extended',
            'reply' => "Masa berlaku *{$updated->code}* berhasil diperpanjang hingga *{$expLabel}* dan langsung aktif di AI.",
            'state_update' => null,
        ];
    }

    private function cmdApprove(AiTrustedNumber $trusted, string $raw, string $args): array
    {
        if (! $trusted->canManageGlobalMemories()) {
            return $this->denyResponse($trusted, $raw, 'approve', 'Hanya Editor atau Super Admin yang dapat menyetujui usulan.');
        }

        $targetId = $this->parseMemoryId($args);
        if (! $targetId) {
            return [
                'success' => true,
                'intent' => 'trusted_approve_usage',
                'reply' => 'Format: #setujui M-12.',
                'state_update' => null,
            ];
        }

        $memory = AiGlobalMemory::find($targetId);
        if (! $memory || $memory->status !== AiGlobalMemory::STATUS_PENDING) {
            return [
                'success' => true,
                'intent' => 'trusted_not_pending',
                'reply' => "Memori *M-{$targetId}* tidak ditemukan atau tidak sedang menunggu persetujuan.",
                'state_update' => null,
            ];
        }

        $approved = $this->memoryService->approveMemory($memory, $trusted->name);
        $this->logCommand($trusted, $raw, 'approve', null, $approved->id, 'executed', 'Disetujui dan diaktifkan.');

        return [
            'success' => true,
            'intent' => 'trusted_approved',
            'reply' => "Usulan *{$approved->code}* berhasil disetujui dan langsung aktif sebagai informasi terbaru AI.",
            'state_update' => null,
        ];
    }

    private function cmdInstruction(AiTrustedNumber $trusted, string $raw, string $args, WhatsappSession $session): array
    {
        if (! $trusted->canModifySystemInstruction()) {
            return $this->denyResponse($trusted, $raw, 'instruction', 'Hanya Super Admin yang dapat menambahkan instruksi perilaku AI.');
        }

        if ($args === '') {
            return [
                'success' => true,
                'intent' => 'trusted_instruction_usage',
                'reply' => 'Format: #perintah <aturan perilaku AI> (contoh: #perintah Selama libur Nataru, sebutkan jadwal piket di akhir balasan.).',
                'state_update' => null,
            ];
        }

        $staged = [
            'action' => 'create',
            'category' => 'instruksi_ai',
            'topic_key' => 'instruksi_'.Str::slug(Str::words($args, 4, ''), '_'),
            'title' => Str::limit($args, 72, '...'),
            'content' => $this->memoryService->sanitizeContent($args),
            'is_permanent' => true,
            'expires_at' => null,
            'priority' => 9,
            'raw_message' => $raw,
        ];

        return $this->promptConfirmation($trusted, $staged, $session, true);
    }

    private function stageNaturalCommand(AiTrustedNumber $trusted, string $raw, array $extracted, WhatsappSession $session): array
    {
        $action = $extracted['action'];

        if (in_array($action, ['update', 'deactivate'], true) && ! $trusted->canManageGlobalMemories()) {
            return $this->denyResponse($trusted, $raw, $action, 'Role Anda (Kontributor) hanya dapat mengusulkan informasi baru.');
        }

        if (($extracted['category'] ?? '') === 'instruksi_ai' && ! $trusted->canModifySystemInstruction()) {
            return $this->denyResponse($trusted, $raw, 'instruction', 'Hanya Super Admin yang dapat mengubah instruksi perilaku AI.');
        }

        $extracted['raw_message'] = $raw;
        $requirePin = (
            ($extracted['category'] ?? '') === 'instruksi_ai'
            || ($action === 'deactivate' && ! empty($extracted['target_memory_id']) && is_null(AiGlobalMemory::find($extracted['target_memory_id'])?->expires_at))
        );

        return $this->promptConfirmation($trusted, $extracted, $session, $requirePin);
    }

    private function promptConfirmation(AiTrustedNumber $trusted, array $staged, WhatsappSession $session, bool $requirePin): array
    {
        if ($requirePin && ! $trusted->hasPin()) {
            return [
                'success' => false,
                'intent' => 'trusted_pin_unset',
                'reply' => 'Akses ditolak (Fail-Closed): PIN keamanan belum diatur pada nomor petugas Anda. Atur PIN terlebih dahulu di Dashboard.',
                'state_update' => null,
            ];
        }

        if ($requirePin && $trusted->isPinLocked()) {
            return [
                'success' => false,
                'intent' => 'trusted_pin_locked',
                'reply' => 'Aksi Level 3 sedang dikunci karena 3x salah PIN. Coba lagi dalam '.$trusted->pinLockRemainingMinutes().' menit.',
                'state_update' => null,
            ];
        }

        $nextState = $requirePin ? self::STATE_CONFIRM_PIN : self::STATE_CONFIRM_ACTION;
        $session->updateState($nextState, $staged);

        $actionLabel = match ($staged['action']) {
            'update' => 'Perbarui Memori M-'.($staged['target_memory_id'] ?? '?'),
            'deactivate' => 'Nonaktifkan Memori M-'.($staged['target_memory_id'] ?? '?'),
            default => $trusted->role === AiTrustedNumber::ROLE_CONTRIBUTOR
                ? 'Kirim Usulan Informasi (Menunggu Persetujuan)'
                : 'Simpan Informasi Baru',
        };

        $expLabel = ! empty($staged['is_permanent'])
            ? 'Permanen'
            : (! empty($staged['expires_at'])
                ? Carbon::parse($staged['expires_at'], 'Asia/Jakarta')->format('d M Y H:i').' WIB'
                : 'Default '.TrustedMemoryService::DEFAULT_TTL_DAYS.' hari');

        $reply = "*KONFIRMASI PERINTAH AI*\n";
        $reply .= "- Aksi: {$actionLabel}\n";
        if (! empty($staged['category'])) {
            $reply .= '- Kategori: '.(AiGlobalMemory::CATEGORIES[$staged['category']] ?? $staged['category'])."\n";
        }
        $reply .= "- Isi: {$staged['content']}\n";
        if ($staged['action'] !== 'deactivate') {
            $reply .= "- Masa Berlaku: {$expLabel}\n";
        }

        if ($requirePin) {
            $reply .= "\nAksi kritis ini memerlukan verifikasi.\nBalas dengan *PIN Anda* untuk mengeksekusi, atau balas *BATAL*.";
        } else {
            $reply .= "\nBalas *YA* untuk mengaktifkan sekarang, atau *BATAL* untuk membatalkan.";
        }

        $this->logCommand($trusted, (string) ($staged['raw_message'] ?? ''), (string) $staged['action'], $staged, $staged['target_memory_id'] ?? null, 'pending_confirm', 'Menunggu konfirmasi admin.');

        return [
            'success' => true,
            'intent' => 'trusted_pending_confirm',
            'reply' => $reply,
            'state_update' => $nextState,
        ];
    }

    private function executeStagedAction(AiTrustedNumber $trusted, array $staged, string $confirmText): array
    {
        $action = (string) ($staged['action'] ?? 'create');
        $rawForLog = (string) ($staged['raw_message'] ?? $confirmText);

        if ($action === 'deactivate') {
            $memory = AiGlobalMemory::find((int) ($staged['target_memory_id'] ?? 0));
            if (! $memory) {
                return [
                    'success' => false,
                    'intent' => 'trusted_not_found',
                    'reply' => 'Memori target sudah tidak ditemukan.',
                    'state_update' => null,
                ];
            }
            $this->memoryService->deactivateMemory($memory);
            $this->logCommand($trusted, $rawForLog, 'deactivate', $staged, $memory->id, 'executed', "Memori {$memory->code} dinonaktifkan.");

            return [
                'success' => true,
                'intent' => 'trusted_deactivated',
                'reply' => "Memori *{$memory->code}* berhasil dinonaktifkan dan langsung dihapus dari acuan AI.",
                'state_update' => null,
            ];
        }

        if ($action === 'update' && ! empty($staged['target_memory_id'])) {
            $old = AiGlobalMemory::find((int) $staged['target_memory_id']);
            if ($old) {
                $exp = ! empty($staged['expires_at']) ? Carbon::parse($staged['expires_at'], 'Asia/Jakarta') : null;
                $newMem = $this->memoryService->updateMemory(
                    $old,
                    (string) $staged['content'],
                    $exp,
                    (bool) ($staged['is_permanent'] ?? false),
                    $trusted,
                    null
                );
                $this->logCommand($trusted, $rawForLog, 'update', $staged, $newMem->id, 'executed', "Memperbarui {$old->code} -> {$newMem->code}.");

                return [
                    'success' => true,
                    'intent' => 'trusted_updated',
                    'reply' => "Berhasil diperbarui. *{$old->code}* digantikan oleh *{$newMem->code}* dan langsung aktif di AI untuk seluruh warga.",
                    'state_update' => null,
                ];
            }
        }

        // Default: create
        $memory = $this->memoryService->saveMemory($staged, $trusted, null);
        $expLabel = $memory->expires_at ? $memory->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : 'Permanen';

        if ($memory->status === AiGlobalMemory::STATUS_PENDING) {
            $this->logCommand($trusted, $rawForLog, 'create_pending', $staged, $memory->id, 'executed', "Usulan {$memory->code} menunggu persetujuan.");

            return [
                'success' => true,
                'intent' => 'trusted_pending_saved',
                'reply' => "Usulan informasi *{$memory->code}* berhasil dicatat dengan status *Menunggu Persetujuan* Operator/Admin Kecamatan.",
                'state_update' => null,
            ];
        }

        $supNote = $memory->supersedes_id ? " (menggantikan M-{$memory->supersedes_id})" : '';
        $this->logCommand($trusted, $rawForLog, 'create', $staged, $memory->id, 'executed', "Aktif sebagai {$memory->code}{$supNote}.");

        return [
            'success' => true,
            'intent' => 'trusted_saved',
            'reply' => "Tersimpan sebagai *{$memory->code}*{$supNote}.\nBerlaku: {$expLabel}.\nCache AI sudah disegarkan dan langsung dipakai untuk menjawab warga.",
            'state_update' => null,
        ];
    }

    private function parseMemoryId(string $token): ?int
    {
        if (preg_match('/^(?:m-)?(\d+)$/i', trim($token), $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function denyResponse(AiTrustedNumber $trusted, string $raw, string $action, string $reason): array
    {
        $this->logCommand($trusted, $raw, $action, null, null, 'denied', $reason);

        return [
            'success' => false,
            'intent' => 'trusted_denied',
            'reply' => "Akses ditolak: {$reason}",
            'state_update' => null,
        ];
    }

    private function logCommand(
        ?AiTrustedNumber $trusted,
        string $rawMessage,
        string $action,
        ?array $payload,
        ?int $targetMemoryId,
        string $status,
        string $summary
    ): void {
        try {
            AiCommandLog::create([
                'trusted_number_id' => $trusted?->id,
                'phone_number' => $trusted?->phone_number ?? '',
                'raw_message' => mb_substr($rawMessage, 0, 2000),
                'parsed_action' => $action,
                'parsed_payload' => $payload,
                'target_memory_id' => $targetMemoryId,
                'execution_status' => $status,
                'response_summary' => mb_substr($summary, 0, 1000),
                'created_at' => Carbon::now('Asia/Jakarta'),
            ]);
        } catch (\Throwable $e) {
            // Never break bot flow if logging fails
        }
    }
}
