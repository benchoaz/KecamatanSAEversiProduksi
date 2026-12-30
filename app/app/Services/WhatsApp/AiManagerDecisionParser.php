<?php

namespace App\Services\WhatsApp;

/**
 * Parses operator/Camat/Kasi replies to unified WhatsApp decision cards (0 AI tokens).
 */
class AiManagerDecisionParser
{
    /**
     * @return array{action: ?string, note: string, target: string}
     */
    public function parse(string $message, ?string $mediaPath = null, bool $hasMedia = false): array
    {
        $trimmed = trim($message);
        $lower = strtolower($trimmed);

        // PDF attachment takes precedence (e.g. Camat/Kasi replies with signed PDF)
        if ($hasMedia && $mediaPath !== null && str_ends_with(strtolower($mediaPath), '.pdf')) {
            return [
                'action' => 'attach_pdf',
                'note' => $trimmed,
                'target' => '',
            ];
        }

        if ($lower === '') {
            return ['action' => null, 'note' => '', 'target' => ''];
        }

        if (preg_match('/^(?:siap\s+ambil|siap\s+diambil|selesai\s+fisik)$/i', $trimmed)) {
            return ['action' => 'ready_pickup', 'note' => '', 'target' => ''];
        }

        if (preg_match('/^selesai\s+tarik$/i', $trimmed)) {
            return ['action' => 'complete_takedown', 'note' => '', 'target' => ''];
        }

        if (preg_match('/^coba\s+lagi$/i', $trimmed)) {
            return ['action' => 'retry_distribution', 'note' => '', 'target' => ''];
        }

        if (preg_match('/^jadwalkan(?:\s+(.*))?$/is', $trimmed, $m)) {
            return ['action' => 'schedule', 'note' => trim((string) ($m[1] ?? '')), 'target' => ''];
        }

        if (preg_match('/^(?:studio\s+web|tunda)$/i', $trimmed)) {
            return ['action' => 'studio_web', 'note' => '', 'target' => ''];
        }

        if (preg_match('/^(?:1|setuju|setujui|acc|proses|tayangkan|terbitkan|verifikasi)(?:\s+(.*))?$/is', $trimmed, $m)) {
            return ['action' => 'approve', 'note' => trim((string) ($m[1] ?? '')), 'target' => ''];
        }

        if (preg_match('/^(?:2|revisi|lengkapi|selesai|ganti\s+caption|update)(?:\s+(.*))?$/is', $trimmed, $m)) {
            return ['action' => 'option_2', 'note' => trim((string) ($m[1] ?? '')), 'target' => ''];
        }

        if (preg_match('/^(?:3|tolak|tarik|arsipkan)(?:\s+(.*))?$/is', $trimmed, $m)) {
            return ['action' => 'reject', 'note' => trim((string) ($m[1] ?? '')), 'target' => ''];
        }

        if (preg_match('/^disposisi(?:\s+(.*))?$/is', $trimmed, $m)) {
            return ['action' => 'disposition', 'note' => '', 'target' => trim((string) ($m[1] ?? ''))];
        }

        if (preg_match('/^4(?:\s+(.*))?$/is', $trimmed, $m)) {
            $target = trim((string) ($m[1] ?? ''));
            if ($target === '') {
                return ['action' => 'studio_web', 'note' => '', 'target' => ''];
            }

            return ['action' => 'disposition', 'note' => '', 'target' => $target];
        }

        return ['action' => null, 'note' => '', 'target' => ''];
    }
}
