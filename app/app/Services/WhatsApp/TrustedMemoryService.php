<?php

namespace App\Services\WhatsApp;

use App\Models\AiGlobalMemory;
use App\Models\AiMemory;
use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TrustedMemoryService
{
    public const MAX_CONTENT_LENGTH = 1000;

    public const MAX_ACTIVE_IN_PROMPT = 25;

    public const DEFAULT_TTL_DAYS = 7;

    /**
     * Sanitize content to prevent internal tag injection or oversized text.
     */
    public function sanitizeContent(string $content): string
    {
        $clean = preg_replace('/\[SET_NAME:[^\]]*\]/i', '', $content) ?? $content;
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);

        return mb_substr($clean, 0, self::MAX_CONTENT_LENGTH);
    }

    /**
     * Parse duration shorthand (e.g. 1h, 3h, 7h, 30h, permanen) into Carbon|null.
     * Returns ['matched' => bool, 'expires_at' => ?Carbon, 'is_permanent' => bool].
     */
    public function parseDurationToken(string $token): array
    {
        $t = strtolower(trim($token));
        $now = Carbon::now('Asia/Jakarta');

        if (in_array($t, ['permanen', 'permanent', 'tetap', 'selamanya'], true)) {
            return ['matched' => true, 'expires_at' => null, 'is_permanent' => true];
        }

        if (preg_match('/^(\d{1,3})(h|hari|d)$/', $t, $m)) {
            $days = max(1, min(365, (int) $m[1]));

            return [
                'matched' => true,
                'expires_at' => $now->copy()->addDays($days)->endOfDay(),
                'is_permanent' => false,
            ];
        }

        if (preg_match('/^(\d{1,2})(j|jam)$/', $t, $m)) {
            $hours = max(1, min(72, (int) $m[1]));

            return [
                'matched' => true,
                'expires_at' => $now->copy()->addHours($hours),
                'is_permanent' => false,
            ];
        }

        return ['matched' => false, 'expires_at' => null, 'is_permanent' => false];
    }

    /**
     * Save a new global AI memory, automatically superseding any active memory on the same topic_key.
     */
    public function saveMemory(array $payload, ?AiTrustedNumber $trusted = null, ?int $userId = null): AiGlobalMemory
    {
        $content = $this->sanitizeContent((string) ($payload['content'] ?? ''));
        if ($content === '') {
            throw new \InvalidArgumentException('Isi informasi memori tidak boleh kosong.');
        }

        $category = strtolower(trim((string) ($payload['category'] ?? 'pengumuman')));
        if (! array_key_exists($category, AiGlobalMemory::CATEGORIES)) {
            $category = 'pengumuman';
        }

        $title = trim((string) ($payload['title'] ?? ''));
        if ($title === '') {
            $title = Str::limit($content, 72, '...');
        }
        $title = mb_substr($title, 0, 180);

        $topicKey = trim((string) ($payload['topic_key'] ?? ''));
        $topicKey = $topicKey !== '' ? Str::slug($topicKey, '_') : Str::slug(Str::words($title, 5, ''), '_');
        if ($topicKey === '') {
            $topicKey = 'info_'.time();
        }
        $topicKey = mb_substr($topicKey, 0, 100);

        $priority = max(1, min(10, (int) ($payload['priority'] ?? ($category === 'instruksi_ai' ? 9 : 6))));

        $status = (string) ($payload['status'] ?? AiGlobalMemory::STATUS_ACTIVE);
        if ($trusted && $trusted->role === AiTrustedNumber::ROLE_CONTRIBUTOR && $status === AiGlobalMemory::STATUS_ACTIVE) {
            $status = AiGlobalMemory::STATUS_PENDING;
        }

        $isPermanent = (bool) ($payload['is_permanent'] ?? false);
        $validFrom = ! empty($payload['valid_from'])
            ? Carbon::parse($payload['valid_from'], 'Asia/Jakarta')
            : Carbon::now('Asia/Jakarta');

        $expiresAt = null;
        if (! $isPermanent) {
            if (! empty($payload['expires_at'])) {
                $expiresAt = Carbon::parse($payload['expires_at'], 'Asia/Jakarta');
            } else {
                $expiresAt = Carbon::now('Asia/Jakarta')->addDays(self::DEFAULT_TTL_DAYS)->endOfDay();
            }
        }

        $supersedesId = $payload['supersedes_id'] ?? null;

        // Auto-supersede existing active memory with the exact same topic_key when saving active memory
        if ($status === AiGlobalMemory::STATUS_ACTIVE && $topicKey !== 'umum') {
            $existingActive = AiGlobalMemory::where('status', AiGlobalMemory::STATUS_ACTIVE)
                ->where('topic_key', $topicKey)
                ->orderByDesc('id')
                ->get();

            if ($existingActive->isNotEmpty()) {
                $supersedesId = $supersedesId ?? $existingActive->first()->id;
                foreach ($existingActive as $old) {
                    $old->update(['status' => AiGlobalMemory::STATUS_SUPERSEDED]);
                }
            }
        }

        $memory = AiGlobalMemory::create([
            'topic_key' => $topicKey,
            'category' => $category,
            'title' => $title,
            'content' => $content,
            'priority' => $priority,
            'status' => $status,
            'valid_from' => $validFrom,
            'expires_at' => $expiresAt,
            'supersedes_id' => $supersedesId,
            'source_type' => $trusted ? 'whatsapp' : 'web_dashboard',
            'source_trusted_number_id' => $trusted?->id,
            'created_by_user_id' => $userId,
            'approved_by' => $status === AiGlobalMemory::STATUS_ACTIVE
                ? ($trusted?->name ?? ($userId ? 'Admin Web' : 'System'))
                : null,
        ]);

        $this->flushAiKnowledgeCache();

        return $memory;
    }

    /**
     * Create a new memory version superseding an existing memory.
     */
    public function updateMemory(
        AiGlobalMemory $old,
        string $newContent,
        ?Carbon $expiresAt = null,
        bool $isPermanent = false,
        ?AiTrustedNumber $trusted = null,
        ?int $userId = null
    ): AiGlobalMemory {
        $old->update(['status' => AiGlobalMemory::STATUS_SUPERSEDED]);

        return $this->saveMemory([
            'topic_key' => $old->topic_key,
            'category' => $old->category,
            'title' => Str::limit($this->sanitizeContent($newContent), 72, '...'),
            'content' => $newContent,
            'priority' => $old->priority,
            'status' => AiGlobalMemory::STATUS_ACTIVE,
            'valid_from' => Carbon::now('Asia/Jakarta'),
            'expires_at' => $isPermanent ? null : ($expiresAt ?? $old->expires_at ?? Carbon::now('Asia/Jakarta')->addDays(self::DEFAULT_TTL_DAYS)->endOfDay()),
            'is_permanent' => $isPermanent,
            'supersedes_id' => $old->id,
        ], $trusted, $userId);
    }

    /**
     * Edit an existing memory in place (same code, e.g. M-5) without creating a new version.
     * Status is preserved; only the provided fields are changed.
     */
    public function editMemory(AiGlobalMemory $memory, array $data): AiGlobalMemory
    {
        $updates = [];

        if (array_key_exists('content', $data)) {
            $content = $this->sanitizeContent((string) $data['content']);
            if ($content === '') {
                throw new \InvalidArgumentException('Isi informasi memori tidak boleh kosong.');
            }
            $updates['content'] = $content;
        }

        if (! empty($data['title'])) {
            $updates['title'] = mb_substr(trim((string) $data['title']), 0, 180);
        } elseif (isset($updates['content']) && (trim((string) $memory->title) === '' || str_ends_with((string) $memory->title, '...'))) {
            $updates['title'] = Str::limit($updates['content'], 72, '...');
        }

        if (! empty($data['category']) && array_key_exists($data['category'], AiGlobalMemory::CATEGORIES)) {
            $updates['category'] = $data['category'];
        }

        if (isset($data['priority']) && $data['priority'] !== '') {
            $updates['priority'] = max(1, min(10, (int) $data['priority']));
        }

        if (! empty($data['duration']) && $data['duration'] !== 'keep') {
            $dur = $this->parseDurationToken((string) $data['duration']);
            if ($dur['matched']) {
                $updates['expires_at'] = $dur['is_permanent'] ? null : $dur['expires_at'];
            }
        }

        if (! empty($updates)) {
            $memory->update($updates);
        }

        $this->flushAiKnowledgeCache();

        return $memory->fresh();
    }

    /**
     * Permanently delete a non-active memory. Active memories must be deactivated first.
     */
    public function deleteMemory(AiGlobalMemory $memory): void
    {
        if ($memory->status === AiGlobalMemory::STATUS_ACTIVE) {
            throw new \InvalidArgumentException('Memori aktif tidak bisa dihapus. Nonaktifkan terlebih dahulu.');
        }

        $memory->delete();
        $this->flushAiKnowledgeCache();
    }

    /**
     * Permanently delete all expired memories. Returns number of deleted rows.
     */
    public function purgeExpiredMemories(): int
    {
        $count = AiGlobalMemory::where('status', AiGlobalMemory::STATUS_EXPIRED)->delete();
        if ($count > 0) {
            $this->flushAiKnowledgeCache();
        }

        return $count;
    }

    /**
     * Archive / deactivate a memory so AI stops using it immediately.
     */
    public function deactivateMemory(AiGlobalMemory $memory): void
    {
        $memory->update(['status' => AiGlobalMemory::STATUS_ARCHIVED]);
        $this->flushAiKnowledgeCache();
    }

    /**
     * Reactivate an archived, expired, or superseded memory so AI uses it again immediately.
     */
    public function activateMemory(AiGlobalMemory $memory, ?string $approverName = null): AiGlobalMemory
    {
        $now = Carbon::now('Asia/Jakarta');

        if ($memory->topic_key && $memory->topic_key !== 'umum') {
            $oldActives = AiGlobalMemory::where('status', AiGlobalMemory::STATUS_ACTIVE)
                ->where('topic_key', $memory->topic_key)
                ->where('id', '!=', $memory->id)
                ->get();

            foreach ($oldActives as $old) {
                $old->update(['status' => AiGlobalMemory::STATUS_SUPERSEDED]);
            }
        }

        $expiresAt = $memory->expires_at;
        if ($expiresAt && $expiresAt->lt($now)) {
            $expiresAt = $now->copy()->addDays(self::DEFAULT_TTL_DAYS)->endOfDay();
        }

        $updates = [
            'status' => AiGlobalMemory::STATUS_ACTIVE,
            'expires_at' => $expiresAt,
        ];

        if (! $memory->valid_from || $memory->valid_from->gt($now)) {
            $updates['valid_from'] = $now;
        }

        if ($approverName) {
            $updates['approved_by'] = $approverName;
        }

        $memory->update($updates);
        $this->flushAiKnowledgeCache();

        return $memory->fresh();
    }

    /**
     * Extend expiration of an active or expired memory.
     */
    public function extendMemory(AiGlobalMemory $memory, ?Carbon $newExpiresAt, bool $isPermanent = false): AiGlobalMemory
    {
        $memory->update([
            'status' => AiGlobalMemory::STATUS_ACTIVE,
            'expires_at' => $isPermanent ? null : $newExpiresAt,
        ]);
        $this->flushAiKnowledgeCache();

        return $memory->fresh();
    }

    /**
     * Approve a pending contributor memory and supersede any active memory on the same topic.
     */
    public function approveMemory(AiGlobalMemory $memory, string $approverName): AiGlobalMemory
    {
        if ($memory->topic_key && $memory->topic_key !== 'umum') {
            $oldActives = AiGlobalMemory::where('status', AiGlobalMemory::STATUS_ACTIVE)
                ->where('topic_key', $memory->topic_key)
                ->where('id', '!=', $memory->id)
                ->get();

            foreach ($oldActives as $old) {
                $old->update(['status' => AiGlobalMemory::STATUS_SUPERSEDED]);
            }
        }

        $memory->update([
            'status' => AiGlobalMemory::STATUS_ACTIVE,
            'approved_by' => $approverName,
        ]);

        $this->flushAiKnowledgeCache();

        return $memory->fresh();
    }

    /**
     * Mark all expired active memories as expired and clear AI cache if any changed.
     */
    public function expireStaleMemories(): int
    {
        $count = AiGlobalMemory::where('status', AiGlobalMemory::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', Carbon::now('Asia/Jakarta'))
            ->update(['status' => AiGlobalMemory::STATUS_EXPIRED]);

        if ($count > 0) {
            $this->flushAiKnowledgeCache();
        }

        return $count;
    }

    /**
     * Flush cached AI knowledge so updates take effect on the very next citizen message.
     */
    public function flushAiKnowledgeCache(): void
    {
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');
        Cache::forget('whatsapp_ai_knowledge');
        Cache::forget('ai_context_data');
        $this->clearConversationHistory();
    }

    /**
     * Clear per-number conversation history (last 6 turns) so old answers generated under
     * previous instructions do not leak into new answers. Saved user names are kept.
     */
    public function clearConversationHistory(): int
    {
        try {
            return AiMemory::query()->whereNotNull('context')->update(['context' => null]);
        } catch (\Throwable $e) {
            Log::warning('[TrustedMemory] Gagal mengosongkan riwayat percakapan: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Format up to $limit active global memories as the highest-priority knowledge block for AiHandler.
     */
    public function getActiveKnowledgeBlock(int $limit = self::MAX_ACTIVE_IN_PROMPT): string
    {
        try {
            $memories = AiGlobalMemory::activeNow()
                ->orderByDesc('priority')
                ->orderByDesc('updated_at')
                ->limit($limit)
                ->get();
        } catch (\Throwable $e) {
            return '';
        }

        if ($memories->isEmpty()) {
            return '';
        }

        $infoLines = [];
        $instructionLines = [];

        foreach ($memories as $mem) {
            $updated = $mem->updated_at ? $mem->updated_at->timezone('Asia/Jakarta')->format('d M Y H:i') : '-';
            $expiry = $mem->expires_at
                ? 'Berlaku s.d. '.$mem->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                : 'Berlaku Permanen';

            $line = "- [{$mem->code} | ".strtoupper($mem->category)." | Update: {$updated} WIB | {$expiry}] {$mem->content}";

            if ($mem->category === 'instruksi_ai') {
                $instructionLines[] = $line;
            } else {
                $infoLines[] = $line;
            }
        }

        $block = '';
        if (! empty($infoLines)) {
            $block .= "📌 INFORMASI & PEMBARUAN TERBARU DARI KECAMATAN (PRIORITAS TERTINGGI — WAJIB DIACU):\n";
            $block .= implode("\n", $infoLines)."\n\n";
        }

        if (! empty($instructionLines)) {
            $block .= "⚙️ PERINTAH & INSTRUKSI PERILAKU AKTIF DARI PIMPINAN/ADMIN:\n";
            $block .= implode("\n", $instructionLines)."\n\n";
        }

        return $block;
    }

    /**
     * Strict trigger check so normal citizen test messages from trusted numbers
     * (e.g. "halo", "syarat KTP") NEVER incur an extra AI extractor call.
     */
    public function hasNaturalCommandTrigger(string $message): bool
    {
        $lower = mb_strtolower(trim($message));
        if (mb_strlen($lower) < 10) {
            return false;
        }

        $patterns = [
            '/^(bot[\s,]+)?(tolong\s+)?(catat|simpan(\s+info|\s+memori)?|ingat(\s+ya)?|update(\s+info|\s+memori)?|perbarui(\s+info|\s+memori)?|ubah\s+info|hapus\s+info|batalkan\s+info|nonaktifkan\s+info|perintah(\s+ai)?)\b/u',
            '/\b(tolong\s+catat|catat\s+ya|simpan\s+sebagai\s+info|update\s+informasi|perbarui\s+informasi|info\s+terbaru\s*:|pengumuman\s+terbaru\s*:|hapus\s+memori|nonaktifkan\s+memori)\b/u',
        ];

        foreach ($patterns as $regex) {
            if (preg_match($regex, $lower)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse natural-language instruction from a trusted number into structured JSON.
     * Uses ONLY the WhatsApp Bot AI key (never touches Document Screening AI key).
     */
    public function extractNaturalCommand(string $message, array $activeMemories = []): ?array
    {
        $profile = AppProfile::first();
        if (! $profile || ! $profile->is_ai_active) {
            return null;
        }

        $nowStr = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $activeList = '';
        foreach (array_slice($activeMemories, 0, 15) as $m) {
            $activeList .= "- ID={$m['id']} (M-{$m['id']}) | topic_key={$m['topic_key']} | kategori={$m['category']} | isi={$m['content']}\n";
        }
        if ($activeList === '') {
            $activeList = "(belum ada memori aktif)\n";
        }

        $regionFull = appProfile()->full_region_name ?: 'Kecamatan';
        $prompt = <<<PROMPT
Anda adalah parser perintah admin untuk Bot WhatsApp {$regionFull}.
Waktu server saat ini (WIB): {$nowStr}

Daftar memori aktif saat ini:
{$activeList}

Tugas Anda: Analisis pesan admin berikut dan ekstrak menjadi JSON terstruktur.
Pesan admin:
"{$message}"

Aturan:
1. Jika pesan BUKAN perintah untuk menambah/mengubah/menghapus informasi/memori/instruksi AI (misalnya hanya pertanyaan warga biasa), set "action": "none" dan "confidence": 0.
2. Pilih category dari: pengumuman, layanan, jadwal, kegiatan, kebijakan, pejabat, instruksi_ai.
3. Buat topic_key snake_case singkat yang konsisten (mis. "blanko_ktp", "jam_pelayanan", "lokasi_pelayanan", "jalan_sehat"). Jika memperbarui/menghapus memori yang sudah ada di daftar atas, isi "target_memory_id" dengan angka ID tersebut dan pakai topic_key yang sama.
4. Jika admin menyebut batas waktu (mis. "besok", "sampai Jumat", "3 hari", "tanggal 25 Des"), hitung "expires_at" format "YYYY-MM-DD HH:MM:SS". Jika menyebut "permanen"/"tetap", set "is_permanent": true dan "expires_at": null. Jika tidak menyebut batas waktu, set "is_permanent": false dan "expires_at": null (sistem akan memakai default 7 hari).
5. Tulis "content" dalam Bahasa Indonesia yang rapi, jelas, dan siap dijadikan acuan AI menjawab warga.

Keluarkan HANYA JSON valid tanpa backtick:
{
  "action": "create | update | deactivate | none",
  "category": "pengumuman",
  "topic_key": "",
  "title": "",
  "content": "",
  "valid_from": null,
  "expires_at": null,
  "is_permanent": false,
  "target_memory_id": null,
  "priority": 6,
  "confidence": 0
}
PROMPT;

        $provider = $profile->ai_provider ?? 'gemini';
        $rawText = null;

        try {
            if ($provider === 'gemini' && ! empty($profile->google_api_key)) {
                $rawText = $this->callGeminiJson(trim((string) $profile->google_api_key), $prompt);
            } elseif ($provider === 'openai' && ! empty($profile->openai_api_key)) {
                $resp = Http::timeout(12)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withToken(trim((string) $profile->openai_api_key))
                    ->post('https://api.openai.com/v1/chat/completions', [
                        'model' => 'gpt-4o-mini',
                        'temperature' => 0.1,
                        'response_format' => ['type' => 'json_object'],
                        'messages' => [['role' => 'user', 'content' => $prompt]],
                    ]);
                if ($resp->successful()) {
                    $rawText = $resp->json('choices.0.message.content');
                }
            }
        } catch (\Throwable $e) {
            Log::warning('TrustedMemoryService extractNaturalCommand failed: '.$e->getMessage());

            return null;
        }

        if (! is_string($rawText) || trim($rawText) === '') {
            return null;
        }

        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', trim($rawText)) ?? $rawText;
        $cleaned = preg_replace('/\s*```$/', '', $cleaned) ?? $cleaned;
        $decoded = json_decode(trim($cleaned), true);

        if (! is_array($decoded)) {
            return null;
        }

        $action = strtolower((string) ($decoded['action'] ?? 'none'));
        $confidence = (int) ($decoded['confidence'] ?? 0);

        if (! in_array($action, ['create', 'update', 'deactivate'], true) || $confidence < 75) {
            return null;
        }

        return [
            'action' => $action,
            'category' => array_key_exists((string) ($decoded['category'] ?? ''), AiGlobalMemory::CATEGORIES)
                ? (string) $decoded['category']
                : 'pengumuman',
            'topic_key' => trim((string) ($decoded['topic_key'] ?? '')),
            'title' => trim((string) ($decoded['title'] ?? '')),
            'content' => $this->sanitizeContent((string) ($decoded['content'] ?? '')),
            'valid_from' => $decoded['valid_from'] ?? null,
            'expires_at' => $decoded['expires_at'] ?? null,
            'is_permanent' => (bool) ($decoded['is_permanent'] ?? false),
            'target_memory_id' => ! empty($decoded['target_memory_id']) ? (int) $decoded['target_memory_id'] : null,
            'priority' => max(1, min(10, (int) ($decoded['priority'] ?? 6))),
            'confidence' => $confidence,
        ];
    }

    private function callGeminiJson(string $apiKey, string $prompt): ?string
    {
        $models = [
            'gemini-flash-lite-latest',
            'gemini-2.5-flash-lite',
            'gemini-2.5-flash',
            'gemini-flash-latest',
        ];

        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.1,
                'response_mime_type' => 'application/json',
                'maxOutputTokens' => 700,
            ],
        ];

        foreach ($models as $model) {
            try {
                $resp = Http::timeout(10)
                    ->connectTimeout(4)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);

                if ($resp->successful()) {
                    $text = $resp->json('candidates.0.content.parts.0.text');
                    if (is_string($text) && trim($text) !== '') {
                        return $text;
                    }
                }
                if (! in_array($resp->status(), [404, 429, 503], true)) {
                    break;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }
}
