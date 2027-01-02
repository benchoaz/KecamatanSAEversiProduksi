<?php

namespace App\Console\Commands;

use App\Models\AppProfile;
use App\Models\BackupLog;
use App\Models\ModuleSetting;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RecordBackupLogCommand extends Command
{
    protected $signature = 'backup:record
        {--trigger=daily : Jenis pemicu (daily, pre_deploy, manual, restore_drill)}
        {--status=success : Status akhir (success, warning, failed)}
        {--filename= : Nama file backup}
        {--size=0 : Ukuran file dalam byte}
        {--sha256= : Checksum SHA-256 file}
        {--duration=0 : Durasi eksekusi dalam milidetik}
        {--local-status=success : Status penyimpanan lokal}
        {--offsite-status=skipped : Status upload off-site}
        {--encryption=none : Jenis enkripsi (none, age, aes256, restic)}
        {--error= : Ringkasan pesan error/peringatan}
        {--meta= : Metadata tambahan dalam format JSON}';

    protected $description = 'Mencatat hasil backup database ke backup_logs dan mengirim alert WA jika gagal/anomali';

    public function handle(): int
    {
        $trigger = $this->normalize((string) $this->option('trigger'), ['daily', 'pre_deploy', 'manual', 'restore_drill'], 'daily');
        $status = $this->normalize((string) $this->option('status'), [BackupLog::STATUS_SUCCESS, BackupLog::STATUS_WARNING, BackupLog::STATUS_FAILED], BackupLog::STATUS_FAILED);
        $localStatus = $this->normalize((string) $this->option('local-status'), ['success', 'failed', 'skipped'], 'skipped');
        $offsiteStatus = $this->normalize((string) $this->option('offsite-status'), ['success', 'failed', 'skipped'], 'skipped');
        $encryption = $this->normalize((string) $this->option('encryption'), ['none', 'age', 'aes256', 'restic'], 'none');

        $sizeBytes = max(0, (int) $this->option('size'));
        $durationMs = max(0, (int) $this->option('duration'));
        $filename = trim((string) $this->option('filename')) ?: null;
        $sha256 = trim((string) $this->option('sha256'));
        $sha256 = preg_match('/^[a-fA-F0-9]{64}$/', $sha256) ? strtolower($sha256) : null;

        $errorMessage = $this->sanitizeError((string) $this->option('error'));

        $meta = null;
        $rawMeta = trim((string) $this->option('meta'));
        if ($rawMeta !== '') {
            $decoded = json_decode($rawMeta, true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        $now = now();
        $startedAt = $durationMs > 0 ? $now->copy()->subMilliseconds($durationMs) : $now;

        $log = BackupLog::create([
            'trigger_type' => $trigger,
            'filename' => $filename,
            'size_bytes' => $sizeBytes > 0 ? $sizeBytes : null,
            'sha256_checksum' => $sha256,
            'duration_ms' => $durationMs > 0 ? $durationMs : null,
            'local_status' => $localStatus,
            'offsite_status' => $offsiteStatus,
            'encryption_type' => $encryption,
            'status' => $status,
            'error_message' => $errorMessage,
            'meta' => $meta,
            'started_at' => $startedAt,
            'completed_at' => $now,
        ]);

        if (in_array($status, [BackupLog::STATUS_FAILED, BackupLog::STATUS_WARNING], true)) {
            $this->sendAdminAlert($log);
        }

        $this->info("Backup log #{$log->id} tercatat dengan status: {$status}");

        return self::SUCCESS;
    }

    private function normalize(string $value, array $allowed, string $default): string
    {
        $clean = strtolower(trim($value));

        return in_array($clean, $allowed, true) ? $clean : $default;
    }

    private function sanitizeError(string $message): ?string
    {
        $clean = trim($message);
        if ($clean === '') {
            return null;
        }

        // Redact accidental secret patterns before persisting or alerting
        $clean = preg_replace('/(MYSQL_PWD|DB_PASSWORD|PASSWORD|TOKEN|SECRET|API_KEY)\s*=\s*\S+/i', '$1=[REDACTED]', $clean) ?? $clean;

        return mb_substr($clean, 0, 1000);
    }

    private function sendAdminAlert(BackupLog $log): void
    {
        try {
            $target = trim((string) ModuleSetting::getValue('backup', 'alert_wa_number', ''));
            if ($target === '') {
                $target = trim((string) (AppProfile::first()?->umkm_blast_admin_wa ?? ''));
            }
            if ($target === '') {
                Log::info('[BackupAlert] Nomor WA admin belum dikonfigurasi; alert dilewati.', ['backup_log_id' => $log->id]);

                return;
            }

            $label = $log->status === BackupLog::STATUS_FAILED ? 'GAGAL' : 'PERINGATAN';
            $lines = [
                "*[ALERT BACKUP DB — {$label}]*",
                'Sistem: '.(appProfile()->full_region_name ?: 'Kecamatan').' ('.(appProfile()->app_name ?: 'Kecamatan SAE').')',
                "Waktu: {$log->completed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i')} WIB",
                "Pemicu: {$log->trigger_type}",
                "Ukuran: {$log->formatted_size}",
                "Lokal: {$log->local_status} | Off-site: {$log->offsite_status}",
            ];

            if ($log->error_message) {
                $lines[] = 'Catatan: '.mb_substr($log->error_message, 0, 300);
            }

            $lines[] = '';
            $lines[] = 'Silakan cek menu Pengaturan > Backup & Recovery.';

            WhatsAppManager::send($target, implode("\n", $lines));
        } catch (\Throwable $e) {
            Log::warning('[BackupAlert] Gagal mengirim notifikasi WA backup: '.$e->getMessage());
        }
    }
}
