<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\BackupLog;
use App\Models\ModuleSetting;
use Illuminate\Http\Request;

class BackupController extends Controller
{
    public function index()
    {
        $gdrivePath = ModuleSetting::getValue('backup', 'gdrive_path', 'gdrive:besuksae-backup/db/');
        $offsiteEnabled = (bool) ModuleSetting::getValue('backup', 'offsite_enabled', false);
        $alertWaNumber = (string) ModuleSetting::getValue('backup', 'alert_wa_number', '');
        $retentionLocalDays = (int) ModuleSetting::getValue('backup', 'retention_local_days', 14);
        $staleThresholdHours = (int) ModuleSetting::getValue('backup', 'stale_threshold_hours', 26);

        $latestLog = BackupLog::latest('created_at')->first();
        $latestHealthy = BackupLog::latestHealthy();
        $isStale = ! $latestHealthy
            || ! $latestHealthy->created_at
            || $latestHealthy->created_at->lt(now()->subHours(max(6, $staleThresholdHours)));

        $logs = BackupLog::latest('created_at')->paginate(15);

        return view('kecamatan.settings.backup', compact(
            'gdrivePath',
            'offsiteEnabled',
            'alertWaNumber',
            'retentionLocalDays',
            'staleThresholdHours',
            'latestLog',
            'latestHealthy',
            'isStale',
            'logs',
        ));
    }

    public function update(Request $request)
    {
        $request->validate([
            'gdrive_path' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! BackupLog::isValidRclonePath((string) $value)) {
                        $fail('Format path rclone tidak valid. Gunakan format remote:folder/ (tanpa spasi, "..", atau karakter khusus).');
                    }
                },
            ],
            'alert_wa_number' => 'nullable|string|max:30|regex:/^[0-9+\-\s]*$/',
            'retention_local_days' => 'required|integer|min:3|max:90',
            'stale_threshold_hours' => 'required|integer|min:6|max:168',
            'offsite_enabled' => 'nullable|boolean',
        ]);

        ModuleSetting::setValue('backup', 'gdrive_path', trim((string) $request->gdrive_path), 'string', 'Lokasi folder Google Drive/R2 untuk backup cronjob (Rclone)');
        ModuleSetting::setValue('backup', 'offsite_enabled', $request->boolean('offsite_enabled'), 'boolean', 'Aktifkan upload otomatis off-site setelah dump DB');
        ModuleSetting::setValue('backup', 'alert_wa_number', trim((string) $request->input('alert_wa_number', '')), 'string', 'Nomor WhatsApp admin penerima alert backup DB');
        ModuleSetting::setValue('backup', 'retention_local_days', (int) $request->retention_local_days, 'integer', 'Masa simpan backup harian lokal di VPS (hari)');
        ModuleSetting::setValue('backup', 'stale_threshold_hours', (int) $request->stale_threshold_hours, 'integer', 'Ambang batas dead-man switch backup DB (jam)');

        return redirect()->back()->with('success', 'Pengaturan backup & monitoring berhasil disimpan.');
    }
}
