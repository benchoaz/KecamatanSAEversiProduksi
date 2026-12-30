<?php

namespace App\Services\WhatsApp;

use App\Models\AiTrustedNumber;
use App\Models\BmkgAlertLog;
use App\Models\TrantibumKejadian;
use App\Models\TrantibumRelawan;
use App\Models\WaDecisionMessageLink;
use App\Models\WahaN8nSetting;
use App\Models\WhatsappSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Atomic executor for `trantibum` decision cards & BMKG alert controls:
 * - trantibum_kejadian (VERIFIKASI -> ditindaklanjuti, UPDATE catatan, SELESAI)
 * - trantibum_relawan (Aktifkan / Nonaktifkan)
 * - BMKG alerts (#bmkg, BMKG ALERT ON / OFF)
 */
class TrantibumDecisionExecutor
{
    public const EMERGENCY_KEYWORDS = [
        'bencana',
        'banjir',
        'longsor',
        'kebakaran',
        'gempa',
        'angin kencang',
        'puting beliung',
        'darurat',
        'kriminal',
        'korban jiwa',
    ];

    public static function isEmergency(TrantibumKejadian $kejadian): bool
    {
        $haystack = strtolower($kejadian->kategori.' '.$kejadian->jenis_kejadian.' '.$kejadian->kronologi.' '.$kejadian->dampak_kerusakan);
        foreach (self::EMERGENCY_KEYWORDS as $kw) {
            if (Str::contains($haystack, $kw)) {
                return true;
            }
        }

        return false;
    }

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
                'reply' => 'Catatan update wajib diisi. Contoh: balas kartu dengan *2 tim gabungan sudah tiba di lokasi*',
                'state_update' => null,
            ];
        }

        $isRelawan = $link->subject_type === 'trantibum_relawan';
        $label = $isRelawan
            ? match ($action) {
                'approve' => "Aktifkan relawan #{$link->subject_id}",
                'reject' => "Nonaktifkan relawan #{$link->subject_id}",
                default => "{$action} relawan #{$link->subject_id}",
            }
        : match ($action) {
            'approve' => "VERIFIKASI kejadian #KJD-{$link->subject_id} (status ditindaklanjuti)",
            'option_2' => "UPDATE penanganan #KJD-{$link->subject_id}: {$note}",
            'reject' => "Tandai SELESAI kejadian #KJD-{$link->subject_id}",
            default => "{$action} #KJD-{$link->subject_id}",
        };

        $session->updateState(AiManagerRouter::STATE_CONFIRM_L2, [
            'action' => 'trantibum_decision',
            'wa_message_id' => $link->wa_message_id,
            'decision_group_key' => $link->decision_group_key,
            'subject_type' => $link->subject_type,
            'subject_id' => $link->subject_id,
            'decision_action' => $action,
            'note' => $note,
            'expires_at_ts' => now()->timestamp + AiManagerRouter::CONFIRM_TTL_SECONDS,
        ]);

        return [
            'success' => true,
            'intent' => 'ai_manager_confirm_l2',
            'reply' => "*KONFIRMASI TRANTIBUM (LEVEL 2)*\n• Tindakan: *{$label}*\n\nBalas *YA* dalam 5 menit untuk menjalankan, atau *BATAL* untuk membatalkan.",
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
        $subjectType = (string) ($pending['subject_type'] ?? 'trantibum_kejadian');
        $subjectId = (int) ($pending['subject_id'] ?? 0);
        $action = (string) ($pending['decision_action'] ?? '');
        $note = (string) ($pending['note'] ?? '');

        return DB::transaction(function () use ($trusted, $groupKey, $subjectType, $subjectId, $action, $note) {
            $links = WaDecisionMessageLink::where('decision_group_key', $groupKey)
                ->lockForUpdate()
                ->get();

            $already = $links->first(fn (WaDecisionMessageLink $l) => $l->resolved_at !== null);
            if ($already && $action !== 'option_2') {
                return [
                    'success' => true,
                    'message' => "Kartu Trantibum ini sudah diputus sebelumnya ({$already->resolution_action}). Tidak ada tindakan ganda dijalankan.",
                ];
            }

            if ($subjectType === 'trantibum_relawan') {
                $relawan = TrantibumRelawan::find($subjectId);
                if (! $relawan) {
                    return ['success' => false, 'message' => 'Data relawan tidak ditemukan.'];
                }

                $active = $action === 'approve';
                $relawan->update(['status_aktif' => $active]);
                WaDecisionMessageLink::where('decision_group_key', $groupKey)->update([
                    'resolved_at' => now(),
                    'resolved_by_trusted_id' => $trusted->id,
                    'resolution_action' => $action,
                ]);

                return [
                    'success' => true,
                    'message' => "Relawan *{$relawan->nama}* sekarang berstatus *".($active ? 'AKTIF' : 'NONAKTIF').'*.',
                ];
            }

            $kejadian = TrantibumKejadian::find($subjectId);
            if (! $kejadian) {
                return ['success' => false, 'message' => 'Data kejadian tidak ditemukan.'];
            }

            if ($action === 'approve') {
                $append = "Diverifikasi oleh {$trusted->name} via WA.";
                $kejadian->update([
                    'status' => 'ditindaklanjuti',
                    'upaya_penanganan' => trim(($kejadian->upaya_penanganan ? $kejadian->upaya_penanganan."\n" : '').$append),
                ]);

                return [
                    'success' => true,
                    'message' => "Kejadian *#KJD-{$kejadian->id}* ({$kejadian->jenis_kejadian}) ditandai *ditindaklanjuti*.",
                ];
            }

            if ($action === 'option_2') {
                $kejadian->update([
                    'kondisi_mutakhir' => $note,
                    'upaya_penanganan' => trim(($kejadian->upaya_penanganan ? $kejadian->upaya_penanganan."\n" : '')."[{$trusted->name}] {$note}"),
                ]);

                return [
                    'success' => true,
                    'message' => "Kondisi mutakhir *#KJD-{$kejadian->id}* diperbarui: {$note}",
                ];
            }

            if ($action === 'reject') {
                $kejadian->update([
                    'status' => 'selesai',
                    'upaya_penanganan' => $note !== ''
                        ? trim(($kejadian->upaya_penanganan ? $kejadian->upaya_penanganan."\n" : '')."[Selesai - {$trusted->name}] {$note}")
                        : $kejadian->upaya_penanganan,
                ]);
                WaDecisionMessageLink::where('decision_group_key', $groupKey)->update([
                    'resolved_at' => now(),
                    'resolved_by_trusted_id' => $trusted->id,
                    'resolution_action' => $action,
                ]);

                return [
                    'success' => true,
                    'message' => "Kejadian *#KJD-{$kejadian->id}* ({$kejadian->jenis_kejadian}) ditandai *SELESAI*.",
                ];
            }

            return ['success' => false, 'message' => 'Aksi kejadian tidak dikenali.'];
        });
    }

    public function formatBmkgStatus(): string
    {
        $settings = WahaN8nSetting::getSettings();
        $weatherStatus = ($settings?->is_weather_alert_enabled ?? false) ? 'AKTIF' : 'NONAKTIF';
        $eqStatus = ($settings?->is_earthquake_alert_enabled ?? false) ? 'AKTIF' : 'NONAKTIF';
        $lastCheck = $settings?->last_weather_alert_check
            ? $settings->last_weather_alert_check->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB'
            : 'Belum tercatat';

        $lines = [
            '*STATUS PERINGATAN BMKG*',
            '──────────────────',
            "• Alert Cuaca Ekstrem: *{$weatherStatus}*",
            "• Alert Gempa TEWS: *{$eqStatus}*",
            "• Cek terakhir: {$lastCheck}",
        ];

        if (Schema::hasTable('bmkg_alert_logs')) {
            $logs = BmkgAlertLog::latest()->limit(3)->get();
            if ($logs->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '*3 Log Terbaru:*';
                foreach ($logs as $log) {
                    $lines[] = '• '.($log->source_type ?: 'alert').' ('.($log->severity ?: '-').') — '.($log->broadcast_status ?: '-');
                }
            }
        }

        $lines[] = '';
        $lines[] = 'Kontrol cepat: *BMKG ALERT ON* atau *BMKG ALERT OFF* (konfirmasi YA).';

        return implode("\n", $lines);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function executeToggleWeatherAlert(AiTrustedNumber $trusted, bool $enable): array
    {
        $settings = WahaN8nSetting::first();
        if (! $settings) {
            return ['success' => false, 'message' => 'Pengaturan bot/BMKG belum tersedia.'];
        }

        $settings->update(['is_weather_alert_enabled' => $enable]);
        WahaN8nSetting::clearCache();

        return [
            'success' => true,
            'message' => 'Alert cuaca ekstrem BMKG sekarang *'.($enable ? 'AKTIF' : 'NONAKTIF').'*.',
        ];
    }
}
