<?php

namespace App\Services\WhatsApp;

use App\Models\AiTrustedNumber;
use App\Models\Announcement;
use App\Models\Berita;
use App\Models\NewsBanner;
use App\Models\NewsDistributionLog;
use App\Models\NewsDistributionTarget;
use App\Models\SocialMediaAccount;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Services\News\NewsDistributionOrchestrator;
use Illuminate\Support\Facades\DB;

/**
 * Atomic executor for `humas_berita` decision cards & banner/announcement controls:
 * - berita (TERBITKAN + omnichannel distribution, REVISI, ARSIPKAN, COBA LAGI failed logs)
 * - news_banner (#banner & TOGGLE BANNER <ID>)
 * - announcement (#pengumuman & NONAKTIFKAN PENGUMUMAN <ID>)
 */
class HumasDecisionExecutor
{
    /**
     * @param  array{action: ?string, note: string, target: string}  $parsed
     * @return array<string, mixed>|null
     */
    public function stageCardReply(
        AiTrustedNumber $trusted,
        WaDecisionMessageLink $link,
        array $parsed,
        WhatsappSession $session
    ): ?array {
        $action = $parsed['action'] ?? null;
        if ($action === null) {
            return null;
        }

        if ($action === 'studio_web') {
            return [
                'success' => true,
                'intent' => 'ai_manager_berita_deferred',
                'reply' => "Berita *#BRT-{$link->subject_id}* ditunda di antrean pemeriksaan.",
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

        $note = trim((string) ($parsed['note'] ?? ''));
        if ($action === 'option_2' && mb_strlen($note) < 3) {
            return [
                'success' => false,
                'intent' => 'ai_manager_note_required',
                'reply' => 'Catatan revisi wajib diisi. Contoh: balas kartu dengan *2 perjelas nama pejabat di paragraf 1*',
                'state_update' => null,
            ];
        }

        $label = match ($action) {
            'approve' => "TERBITKAN berita #BRT-{$link->subject_id} ke web & target aktif",
            'option_2' => "Minta REVISI #BRT-{$link->subject_id}: {$note}",
            'reject' => "ARSIPKAN berita #BRT-{$link->subject_id}",
            'retry_distribution' => "COBA LAGI distribusi gagal untuk #BRT-{$link->subject_id}",
            default => "{$action} #BRT-{$link->subject_id}",
        };

        $session->updateState(AiManagerRouter::STATE_CONFIRM_L2, [
            'action' => 'humas_decision',
            'wa_message_id' => $link->wa_message_id,
            'decision_group_key' => $link->decision_group_key,
            'subject_id' => $link->subject_id,
            'decision_action' => $action,
            'note' => $note,
            'expires_at_ts' => now()->timestamp + AiManagerRouter::CONFIRM_TTL_SECONDS,
        ]);

        return [
            'success' => true,
            'intent' => 'ai_manager_confirm_l2',
            'reply' => "*KONFIRMASI BERITA / HUMAS (LEVEL 2)*\n• Tindakan: *{$label}*\n\nBalas *YA* dalam 5 menit untuk menjalankan, atau *BATAL* untuk membatalkan.",
            'state_update' => AiManagerRouter::STATE_CONFIRM_L2,
        ];
    }

    /**
     * @param  array<string, mixed>  $pending
     * @return array{success: bool, message: string}
     */
    public function executeStagedDecision(AiTrustedNumber $trusted, array $pending): array
    {
        $groupKey = (string) ($pending['decision_group_key'] ?? '');
        $beritaId = (int) ($pending['subject_id'] ?? 0);
        $action = (string) ($pending['decision_action'] ?? '');
        $note = (string) ($pending['note'] ?? '');
        $actor = $trusted->user()->first();

        return DB::transaction(function () use ($trusted, $actor, $groupKey, $beritaId, $action, $note) {
            $links = WaDecisionMessageLink::where('decision_group_key', $groupKey)
                ->lockForUpdate()
                ->get();

            $already = $links->first(fn (WaDecisionMessageLink $l) => $l->resolved_at !== null);
            if ($already && $action !== 'retry_distribution') {
                return [
                    'success' => true,
                    'message' => "Kartu berita ini sudah diputus sebelumnya ({$already->resolution_action}). Tidak ada tindakan ganda dijalankan.",
                ];
            }

            $berita = Berita::find($beritaId);
            if (! $berita) {
                return ['success' => false, 'message' => 'Data berita tidak ditemukan.'];
            }

            if ($action === 'approve') {
                $captions = is_array($berita->social_captions) ? $berita->social_captions : [];
                $prefs = is_array($captions['_target_prefs'] ?? null) ? $captions['_target_prefs'] : null;
                $publishInternalWeb = $prefs !== null
                    ? (bool) ($prefs['publish_internal_web'] ?? true)
                    : (($captions['_publish_mode'] ?? '') !== 'social_only');

                $updates = [
                    'reviewed_by' => $actor?->id,
                    'reviewed_at' => now(),
                ];
                if ($publishInternalWeb) {
                    $updates['status'] = 'published';
                    $updates['published_at'] = $berita->published_at ?? now();
                }
                $berita->update($updates);

                $dispatched = 0;
                try {
                    $targetIds = $prefs !== null
                        ? array_values(array_map('intval', (array) ($prefs['website_ids'] ?? [])))
                        : ($publishInternalWeb
                            ? NewsDistributionTarget::where('is_active', true)->where('is_default_selected', true)->pluck('id')->all()
                            : []);
                    $socialIds = $prefs !== null
                        ? array_values(array_map('intval', (array) ($prefs['social_ids'] ?? [])))
                        : SocialMediaAccount::where('is_active', true)->pluck('id')->all();
                    if (! empty($targetIds) || ! empty($socialIds)) {
                        $logs = app(NewsDistributionOrchestrator::class)->dispatchForBerita($berita, $targetIds, $socialIds);
                        $dispatched = count($logs);
                    }
                } catch (\Throwable) {
                    // Non-blocking distribution dispatch
                }

                WaDecisionMessageLink::where('decision_group_key', $groupKey)->update([
                    'resolved_at' => now(),
                    'resolved_by_trusted_id' => $trusted->id,
                    'resolution_action' => $action,
                ]);

                $modeLabel = $publishInternalWeb ? 'DITERBITKAN' : 'DIPROSES (KHUSUS MEDSOS, TANPA WEB)';

                return [
                    'success' => true,
                    'message' => "Berita *#BRT-{$berita->id}* (\"{$berita->judul}\") resmi *{$modeLabel}* ({$dispatched} target distribusi diantrekan).",
                ];
            }

            if ($action === 'option_2') {
                $berita->update([
                    'status' => 'draft',
                    'rejection_reason' => $note,
                    'reviewed_by' => $actor?->id,
                    'reviewed_at' => now(),
                ]);

                WaDecisionMessageLink::where('decision_group_key', $groupKey)->update([
                    'resolved_at' => now(),
                    'resolved_by_trusted_id' => $trusted->id,
                    'resolution_action' => $action,
                ]);

                return [
                    'success' => true,
                    'message' => "Berita *#BRT-{$berita->id}* dikembalikan untuk *REVISI*.\nCatatan: {$note}",
                ];
            }

            if ($action === 'reject') {
                $berita->update([
                    'status' => 'draft',
                    'rejection_reason' => $note !== '' ? $note : 'Diarsipkan via WA AI Manager',
                    'reviewed_by' => $actor?->id,
                    'reviewed_at' => now(),
                ]);

                WaDecisionMessageLink::where('decision_group_key', $groupKey)->update([
                    'resolved_at' => now(),
                    'resolved_by_trusted_id' => $trusted->id,
                    'resolution_action' => $action,
                ]);

                return [
                    'success' => true,
                    'message' => "Berita *#BRT-{$berita->id}* disimpan sebagai *ARSIP/DRAF* (tidak ditayangkan).",
                ];
            }

            if ($action === 'retry_distribution') {
                $failedLogs = NewsDistributionLog::where('berita_id', $berita->id)
                    ->where('status', NewsDistributionLog::STATUS_FAILED)
                    ->get();

                if ($failedLogs->isEmpty()) {
                    return ['success' => true, 'message' => "Tidak ada distribusi gagal untuk berita *#BRT-{$berita->id}*."];
                }

                $orchestrator = app(NewsDistributionOrchestrator::class);
                $retried = 0;
                foreach ($failedLogs as $log) {
                    try {
                        $orchestrator->executeLog($log);
                        $retried++;
                    } catch (\Throwable) {
                        // Continue remaining logs
                    }
                }

                return [
                    'success' => true,
                    'message' => "Distribusi ulang *#BRT-{$berita->id}* dijalankan untuk {$retried} kanal gagal.",
                ];
            }

            return ['success' => false, 'message' => 'Aksi berita tidak dikenali.'];
        });
    }

    public function formatBannerStatus(): string
    {
        $banners = NewsBanner::orderBy('position')->orderByDesc('priority')->get();
        $slots = [
            NewsBanner::POSITION_TOP => 'Atas (top)',
            NewsBanner::POSITION_IN_FEED => 'Tengah (in_feed)',
            NewsBanner::POSITION_SIDEBAR => 'Sidebar (sidebar)',
            NewsBanner::POSITION_BOTTOM => 'Bawah (bottom)',
        ];

        $lines = ['*STATUS 4 SLOT BANNER BERITA*'];
        foreach ($slots as $key => $label) {
            $slotItems = $banners->where('position', $key);
            $autoNote = $slotItems->isEmpty() ? ' (kosong)' : '';
            $lines[] = '';
            $lines[] = "*Slot {$label}*{$autoNote}";
            foreach ($slotItems as $b) {
                $st = $b->is_active ? 'AKTIF' : 'NONAKTIF';
                $lines[] = "• ID *{$b->id}* — {$b->title} [{$st}]";
            }
        }

        $autoItems = $banners->where('position', NewsBanner::POSITION_AUTO);
        if ($autoItems->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '*Slot Otomatis (auto)*';
            foreach ($autoItems as $b) {
                $st = $b->is_active ? 'AKTIF' : 'NONAKTIF';
                $lines[] = "• ID *{$b->id}* — {$b->title} [{$st}]";
            }
        }

        $lines[] = '';
        $lines[] = 'Ubah status: ketik *TOGGLE BANNER <ID>* (konfirmasi YA).';

        return implode("\n", $lines);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeToggleBanner(AiTrustedNumber $trusted, int $bannerId): array
    {
        $banner = NewsBanner::find($bannerId);
        if (! $banner) {
            return ['success' => false, 'message' => "Banner dengan ID {$bannerId} tidak ditemukan."];
        }

        $newState = ! (bool) $banner->is_active;
        $banner->update(['is_active' => $newState]);
        $label = $newState ? 'AKTIF' : 'NONAKTIF';

        return [
            'success' => true,
            'message' => "Banner *#{$banner->id}* (\"{$banner->title}\") sekarang berstatus *{$label}*.",
        ];
    }

    public function formatAnnouncementsList(): string
    {
        $items = Announcement::active()->orderedByPriority()->limit(10)->get();
        if ($items->isEmpty()) {
            return "*PENGUMUMAN AKTIF*\nTidak ada pengumuman aktif saat ini.\n\nTambah pengumuman: ketik *#pengumuman tambah Judul | Isi pengumuman*";
        }

        $lines = ['*PENGUMUMAN AKTIF SAAT INI*'];
        foreach ($items as $item) {
            $exp = $item->end_date ? $item->end_date->translatedFormat('d M Y') : '-';
            $lines[] = "• ID *{$item->id}* — {$item->title} (s.d. {$exp})";
        }
        $lines[] = '';
        $lines[] = 'Tambah: *#pengumuman tambah Judul | Isi* | Nonaktifkan: *NONAKTIFKAN PENGUMUMAN <ID>* (konfirmasi YA).';

        return implode("\n", $lines);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeCreateAnnouncement(AiTrustedNumber $trusted, string $title, string $content, int $days = 7, string $priority = 'important'): array
    {
        $actor = $trusted->user()->first();
        $now = now('Asia/Jakarta');

        $ann = Announcement::create([
            'title' => mb_substr(trim($title), 0, 255),
            'content' => mb_substr(trim($content), 0, 500),
            'target_type' => 'public',
            'display_mode' => 'ticker',
            'ticker_speed' => Announcement::SPEED_SLOW,
            'start_date' => $now->toDateString(),
            'end_date' => $now->copy()->addDays(max(1, min(90, $days)))->toDateString(),
            'priority' => in_array($priority, ['normal', 'important'], true) ? $priority : 'important',
            'is_active' => true,
            'created_by' => $actor?->id,
        ]);

        return [
            'success' => true,
            'message' => "Pengumuman *#{$ann->id}* (\"{$ann->title}\") resmi *DITERBITKAN* di Beranda, Ticker, & Asisten AI (berlaku s.d. {$ann->end_date->translatedFormat('d M Y')}).",
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeDeactivateAnnouncement(AiTrustedNumber $trusted, int $id): array
    {
        $item = Announcement::find($id);
        if (! $item) {
            return ['success' => false, 'message' => "Pengumuman ID {$id} tidak ditemukan."];
        }

        $item->update(['is_active' => false]);

        return [
            'success' => true,
            'message' => "Pengumuman *#{$item->id}* (\"{$item->title}\") berhasil *dinonaktifkan*.",
        ];
    }
}
