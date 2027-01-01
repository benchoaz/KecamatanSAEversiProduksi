<?php

namespace App\Services;

use App\Models\AiGlobalMemory;
use App\Models\AppProfile;
use App\Models\BmkgAlertLog;
use App\Models\WaBroadcastDelivery;
use App\Models\WaBroadcastGroup;
use App\Models\WahaN8nSetting;
use App\Services\WhatsApp\WhatsAppManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class WeatherBroadcastService
{
    public const MAX_GROUPS_PER_RUN = 20;

    public function __construct(protected WeatherService $weatherService) {}

    /**
     * Check BMKG CAP Nowcast alerts and broadcast new extreme alerts to active WhatsApp groups.
     * Uses concurrency lock, SHA-256 deduplication, daily rate limits, and anti-ban jitter.
     */
    public function runScheduledCheck(bool $dryRun = false): array
    {
        $lock = Cache::lock('bmkg_weather_broadcast_lock', 120);
        if (! $lock->get()) {
            return [
                'success' => false,
                'status' => 'locked',
                'message' => 'Pemeriksaan broadcast cuaca lain sedang berjalan.',
                'sent_alerts' => 0,
                'skipped_duplicates' => 0,
            ];
        }

        try {
            $settings = WahaN8nSetting::first();
            if (! $settings || ! $settings->is_weather_alert_enabled) {
                return [
                    'success' => true,
                    'status' => 'disabled',
                    'message' => 'Alert cuaca ekstrem sedang dinonaktifkan.',
                    'sent_alerts' => 0,
                    'skipped_duplicates' => 0,
                ];
            }

            $this->bootstrapLegacyGroupsIfEmpty($settings);

            $groups = WaBroadcastGroup::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->limit(self::MAX_GROUPS_PER_RUN)
                ->get();

            if ($groups->isEmpty()) {
                return [
                    'success' => true,
                    'status' => 'no_groups',
                    'message' => 'Belum ada grup WhatsApp aktif yang dipilih untuk broadcast.',
                    'sent_alerts' => 0,
                    'skipped_duplicates' => 0,
                ];
            }

            $scope = $settings->weather_alert_scope ?: 'kecamatan';
            $minSeverity = $settings->weather_alert_min_severity ?: 'Moderate';
            $dailyLimit = max(1, min(20, (int) ($settings->weather_alert_daily_limit ?: 6)));

            $result = $this->weatherService->checkBmkgAlerts($scope, $minSeverity);

            // Always record last check timestamp even when no alert matches
            $settings->update(['last_weather_alert_check' => now()]);
            WahaN8nSetting::clearCache();

            if (! ($result['success'] ?? false)) {
                return [
                    'success' => false,
                    'status' => 'bmkg_error',
                    'message' => $result['message'] ?? 'Gagal mengambil data BMKG.',
                    'sent_alerts' => 0,
                    'skipped_duplicates' => 0,
                ];
            }

            $alerts = $result['alerts'] ?? [];
            if (empty($alerts)) {
                return [
                    'success' => true,
                    'status' => 'no_alerts',
                    'message' => 'Tidak ada peringatan dini cuaca ekstrem aktif untuk wilayah '.$result['region']['kecamatan'].'.',
                    'sent_alerts' => 0,
                    'skipped_duplicates' => 0,
                ];
            }

            $sentAlerts = 0;
            $skippedDuplicates = 0;
            $skippedDailyLimit = 0;
            $region = $result['region'];
            $whatsapp = WhatsAppManager::driver();

            $sentTodayCount = BmkgAlertLog::query()
                ->where('source_type', 'nowcast')
                ->where('broadcast_status', '!=', 'skipped')
                ->whereDate('created_at', today('Asia/Jakarta'))
                ->count();

            foreach ($alerts as $alert) {
                $guid = (string) $alert['id'];
                $hash = (string) $alert['content_hash'];

                $severity = (string) ($alert['severity'] ?? 'Moderate');
                $severityRankMap = ['minor' => 1, 'moderate' => 2, 'severe' => 3, 'extreme' => 4];
                $currentRank = $severityRankMap[strtolower($severity)] ?? 2;

                // Strict deduplication: exact (source_type, alert_guid, content_hash)
                // OR same alert_guid already sent/partial with equal or higher severity
                $exists = BmkgAlertLog::query()
                    ->where('source_type', 'nowcast')
                    ->where('alert_guid', $guid)
                    ->where('content_hash', $hash)
                    ->exists();

                if (! $exists) {
                    $previousLogs = BmkgAlertLog::query()
                        ->where('source_type', 'nowcast')
                        ->where('alert_guid', $guid)
                        ->whereIn('broadcast_status', ['sent', 'partial'])
                        ->get(['severity']);

                    foreach ($previousLogs as $prev) {
                        $prevRank = $severityRankMap[strtolower((string) $prev->severity)] ?? 2;
                        if ($prevRank >= $currentRank) {
                            $exists = true;
                            break;
                        }
                    }
                }

                if ($exists) {
                    $skippedDuplicates++;

                    continue;
                }

                $isExtreme = strtolower($severity) === 'extreme';

                if (! $isExtreme && $sentTodayCount >= $dailyLimit) {
                    $skippedDailyLimit++;
                    if (! $dryRun) {
                        BmkgAlertLog::create([
                            'source_type' => 'nowcast',
                            'alert_guid' => $guid,
                            'content_hash' => $hash,
                            'severity' => $severity,
                            'urgency' => $alert['urgency'] ?? null,
                            'headline' => mb_substr((string) ($alert['title'] ?? 'Peringatan Dini Cuaca'), 0, 255),
                            'area_matched' => mb_substr((string) ($alert['area_matched'] ?? ''), 0, 255),
                            'effective_at' => ! empty($alert['effective_at']) ? Carbon::parse($alert['effective_at']) : null,
                            'expires_at' => ! empty($alert['expires_at']) ? Carbon::parse($alert['expires_at']) : null,
                            'raw_payload' => $alert,
                            'broadcast_status' => 'skipped',
                            'sent_groups_count' => 0,
                            'failed_groups_count' => 0,
                        ]);
                    }

                    continue;
                }

                if ($dryRun) {
                    $sentAlerts++;

                    continue;
                }

                $log = BmkgAlertLog::create([
                    'source_type' => 'nowcast',
                    'alert_guid' => $guid,
                    'content_hash' => $hash,
                    'severity' => $severity,
                    'urgency' => $alert['urgency'] ?? null,
                    'headline' => mb_substr((string) ($alert['title'] ?? 'Peringatan Dini Cuaca'), 0, 255),
                    'area_matched' => mb_substr((string) ($alert['area_matched'] ?? ''), 0, 255),
                    'effective_at' => ! empty($alert['effective_at']) ? Carbon::parse($alert['effective_at']) : null,
                    'expires_at' => ! empty($alert['expires_at']) ? Carbon::parse($alert['expires_at']) : null,
                    'raw_payload' => $alert,
                    'broadcast_status' => 'pending',
                ]);

                $message = $this->formatAlertMessage($alert, $region);
                $sentCount = 0;
                $failedCount = 0;
                $totalGroups = $groups->count();

                foreach ($groups as $index => $group) {
                    try {
                        $res = $whatsapp->sendMessage($group->group_jid, $message);
                        $ok = (bool) ($res['success'] ?? false);

                        WaBroadcastDelivery::create([
                            'bmkg_alert_log_id' => $log->id,
                            'wa_broadcast_group_id' => $group->id,
                            'group_jid' => $group->group_jid,
                            'message_type' => 'nowcast',
                            'status' => $ok ? 'sent' : 'failed',
                            'provider_response' => mb_substr((string) ($res['message'] ?? ''), 0, 1000),
                            'sent_at' => now(),
                        ]);

                        if ($ok) {
                            $sentCount++;
                        } else {
                            $failedCount++;
                        }
                    } catch (\Throwable $e) {
                        $failedCount++;
                        Log::error("Weather broadcast failed for {$group->group_jid}: ".$e->getMessage());
                        WaBroadcastDelivery::create([
                            'bmkg_alert_log_id' => $log->id,
                            'wa_broadcast_group_id' => $group->id,
                            'group_jid' => $group->group_jid,
                            'message_type' => 'nowcast',
                            'status' => 'failed',
                            'provider_response' => mb_substr($e->getMessage(), 0, 1000),
                            'sent_at' => now(),
                        ]);
                    }

                    // Anti-ban randomized delay between groups (2-4 seconds)
                    if ($index < $totalGroups - 1) {
                        usleep(random_int(2000000, 4000000));
                    }
                }

                $status = $sentCount === 0
                    ? 'failed'
                    : ($failedCount > 0 ? 'partial' : 'sent');

                $log->update([
                    'broadcast_status' => $status,
                    'sent_groups_count' => $sentCount,
                    'failed_groups_count' => $failedCount,
                ]);

                $settings->update(['last_alert_id' => $guid]);
                $sentTodayCount++;
                $sentAlerts++;
            }

            // Refresh AI weather alert summary cache
            Cache::forget('bmkg_active_alert_summary');
            WahaN8nSetting::clearCache();

            return [
                'success' => true,
                'status' => 'completed',
                'message' => "Selesai: {$sentAlerts} alert dikirim, {$skippedDuplicates} duplikat dilewati, {$skippedDailyLimit} melebihi batas harian.",
                'sent_alerts' => $sentAlerts,
                'skipped_duplicates' => $skippedDuplicates,
                'skipped_daily_limit' => $skippedDailyLimit,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Send a clearly labeled one-way test message to a single WhatsApp group (@g.us).
     */
    public function sendTestBroadcast(string $groupJid): array
    {
        $groupJid = trim($groupJid);
        if (! str_ends_with(strtolower($groupJid), '@g.us')) {
            return ['success' => false, 'message' => 'JID grup harus berakhiran @g.us.'];
        }

        $region = $this->weatherService->getTargetRegionContext();
        $forecast = $this->weatherService->getForecast($region['adm4']);
        $alertSummary = $this->weatherService->getActiveAlertSummary();
        $alertSummaryClean = trim((string) preg_replace('/\s*\(?Sumber:\s*BMKG[^)]*\)?\)?\.?$/iu', '', $alertSummary));
        $alertSummaryClean = trim((string) preg_replace('/\s*Sumber:\s*BMKG.*$/iu', '', $alertSummaryClean));

        $kecUpper = mb_strtoupper($region['kecamatan']);
        $desaLabel = ! empty($region['desa']) ? "{$region['desa']}, " : '';
        $cuacaLine = ($forecast['success'] ?? false)
            ? ($forecast['current'] ?? 'Berawan').' ('.($forecast['current_temp'] ?? '-').'°C, Lembab '.($forecast['current_humidity'] ?? '-').'%)'
            : 'Data prakiraan sementara tidak tersedia';

        $botName = $this->resolveBotName($region['kecamatan'] ?? 'Kecamatan');
        $customDirectives = $this->getActiveWeatherDirectives();
        $directiveBlock = $customDirectives !== ''
            ? "\n\n*Arahan Khusus Wilayah:*\n{$customDirectives}"
            : '';

        $crossCheckLine = $this->buildOpenMeteoCrossCheckLine();
        $crossCheckBlock = $crossCheckLine !== '' ? "\n{$crossCheckLine}" : '';

        $message = "*[UJI COBA SISTEM — BROADCAST CUACA BMKG]*\n\n"
            ."Ini adalah pesan uji coba dari layanan peringatan dini satu arah *Pemerintah Kecamatan {$region['kecamatan']}*.\n\n"
            ."*Wilayah Pantau:* {$desaLabel}Kec. {$region['kecamatan']}, Kab. {$region['kabupaten']}\n"
            ."*Prakiraan Saat Ini:* {$cuacaLine}"
            .$crossCheckBlock."\n"
            ."*Status Peringatan Ekstrem:* {$alertSummaryClean}"
            .$directiveBlock."\n\n"
            .'_Sumber Resmi: '.WeatherService::SOURCE_ATTRIBUTION."_\n"
            ."_Dikirim oleh {$botName} — KEC. {$kecUpper}_";

        $groupModel = WaBroadcastGroup::where('group_jid', $groupJid)->first();

        try {
            $res = WhatsAppManager::driver()->sendMessage($groupJid, $message);
            $ok = (bool) ($res['success'] ?? false);

            WaBroadcastDelivery::create([
                'bmkg_alert_log_id' => null,
                'wa_broadcast_group_id' => $groupModel?->id,
                'group_jid' => $groupJid,
                'message_type' => 'test',
                'status' => $ok ? 'sent' : 'failed',
                'provider_response' => mb_substr((string) ($res['message'] ?? ''), 0, 1000),
                'sent_at' => now(),
            ]);

            return [
                'success' => $ok,
                'message' => $ok
                    ? "Pesan uji coba berhasil dikirim ke grup {$groupJid}."
                    : ($res['message'] ?? 'Gagal mengirim pesan uji coba ke grup.'),
                'data' => $res,
            ];
        } catch (\Throwable $e) {
            WaBroadcastDelivery::create([
                'bmkg_alert_log_id' => null,
                'wa_broadcast_group_id' => $groupModel?->id,
                'group_jid' => $groupJid,
                'message_type' => 'test',
                'status' => 'failed',
                'provider_response' => mb_substr($e->getMessage(), 0, 1000),
                'sent_at' => now(),
            ]);

            return ['success' => false, 'message' => 'Error kirim tes: '.$e->getMessage()];
        }
    }

    /**
     * Format institutional extreme weather warning message with mandatory BMKG attribution.
     */
    public function formatAlertMessage(array $alert, array $region): string
    {
        $kecUpper = mb_strtoupper($region['kecamatan']);
        $severityUpper = mb_strtoupper((string) ($alert['severity'] ?? 'MODERATE'));
        $severityLabel = match ($severityUpper) {
            'EXTREME' => 'EXTREME (Sangat Berbahaya)',
            'SEVERE' => 'SEVERE (Waspada Tinggi)',
            'MODERATE' => 'MODERATE (Waspada)',
            default => $severityUpper,
        };

        $effective = ! empty($alert['effective_at'])
            ? Carbon::parse($alert['effective_at'])->setTimezone('Asia/Jakarta')->format('d M Y, H:i')
            : null;
        $expires = ! empty($alert['expires_at'])
            ? Carbon::parse($alert['expires_at'])->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB'
            : null;
        $waktuLine = ($effective && $expires)
            ? "{$effective} – {$expires}"
            : ($expires ?: ($alert['pubDate'] ?? now('Asia/Jakarta')->format('d M Y, H:i').' WIB'));

        $area = $alert['area_matched'] ?: "Kec. {$region['kecamatan']}, Kab. {$region['kabupaten']}";
        $desc = trim((string) ($alert['description'] ?? $alert['title'] ?? ''));
        // Ringkas daftar panjang kecamatan se-Jatim agar pesan fokus pada wilayah sendiri & tidak terpotong "Read more"
        if (mb_strlen($desc) > 220 && preg_match('/^(.*?\b(?:di\s+sebagian\s+wilayah\s+[^,.]+|berpotensi\s+[^,.]+))/iu', $desc, $dm)) {
            $desc = rtrim($dm[1], ' ,.').", termasuk wilayah Kecamatan {$region['kecamatan']} dan sekitarnya (Kabupaten {$region['kabupaten']}).";
        } elseif (mb_strlen($desc) > 320) {
            $desc = mb_substr($desc, 0, 317).'...';
        }
        $instruction = trim((string) ($alert['instruction'] ?? ''));
        if ($instruction === '') {
            $instruction = 'Waspadai potensi genangan air, pohon tumbang, dan jarak pandang terbatas. Unsur Trantibum/Linmas dan perangkat desa dimohon memantau titik rawan di wilayah masing-masing.';
        }

        $customDirectives = $this->getActiveWeatherDirectives();
        $directiveBlock = $customDirectives !== ''
            ? "\n\n*Arahan Khusus Wilayah:*\n{$customDirectives}"
            : '';

        $crossCheckLine = $this->buildOpenMeteoCrossCheckLine();
        $crossCheckBlock = $crossCheckLine !== '' ? "{$crossCheckLine}\n\n" : '';

        $linkLine = ! empty($alert['link']) ? "\n*Detail CAP BMKG:* {$alert['link']}\n" : '';

        return "*PERINGATAN DINI CUACA EKSTREM — KECAMATAN {$kecUpper}*\n\n"
            ."*Wilayah Terdampak:* {$area} ({$region['provinsi']})\n"
            ."*Kondisi:* {$alert['title']}\n"
            ."*Tingkat Peringatan:* {$severityLabel}\n"
            ."*Berlaku:* {$waktuLine}\n\n"
            ."*Ringkasan:*\n{$desc}\n\n"
            .$crossCheckBlock
            ."*Imbauan Kewaspadaan:*\n{$instruction}"
            .$directiveBlock."\n"
            .$linkLine
            ."\n_Sumber Resmi: ".WeatherService::SOURCE_ATTRIBUTION."_\n"
            .'_Disampaikan satu arah oleh '.$this->resolveBotName($region['kecamatan'] ?? 'Kecamatan').' — Pemerintah Kecamatan '.$region['kecamatan'].'_';
    }

    /**
     * Build an optional non-blocking Open-Meteo (ECMWF/GFS) rainfall cross-check line for WhatsApp.
     */
    protected function buildOpenMeteoCrossCheckLine(): string
    {
        try {
            $cc = $this->weatherService->getCrossCheckForecast();
            if (! ($cc['success'] ?? false)) {
                return '';
            }

            $prob = $cc['next_3h_max_prob'] ?? null;
            $currentMm = $cc['current_precipitation_mm'] ?? null;
            if ($prob === null && $currentMm === null) {
                return '';
            }

            $cond = trim((string) ($cc['current'] ?? 'Berawan'));
            $parts = [$cond];
            if ($prob !== null) {
                $parts[] = "Peluang {$prob}%";
            }

            $mm = $cc['next_3h_max_mm'] ?? $currentMm;
            $peakTime = $cc['next_3h_peak_time'] ?? null;
            if ($mm !== null) {
                $peakSuffix = $peakTime ? " ({$peakTime})" : '';
                $parts[] = "estimasi puncak ~{$mm} mm/jam{$peakSuffix}";
            }

            return '*Pembanding Curah Hujan (Open-Meteo/ECMWF):* '.implode(', ', $parts);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Ambil arahan khusus cuaca/banjir/sungai yang ditanam Admin lewat WA (#perintah) atau Dashboard Trusted Memory.
     */
    protected function getActiveWeatherDirectives(): string
    {
        try {
            $memories = AiGlobalMemory::activeNow()
                ->orderByDesc('updated_at')
                ->limit(15)
                ->get(['content', 'topic_key']);

            $lines = [];
            foreach ($memories as $m) {
                $haystack = mb_strtolower(($m->topic_key ?? '').' '.($m->content ?? ''));
                if (preg_match('/\b(hujan|cuaca|banjir|sungai|debit|ketinggian\s+air|pancarglagah|longsor|bmkg|ekstrem)\b/u', $haystack)) {
                    $clean = trim((string) $m->content);
                    if ($clean !== '') {
                        $lines[] = "• {$clean}";
                    }
                }
            }

            return implode("\n", array_slice($lines, 0, 3));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Check BMKG TEWS earthquake (autogempa.json) and broadcast one-way if felt nearby or within Haversine radius.
     */
    public function runEarthquakeCheck(bool $dryRun = false): array
    {
        $lock = Cache::lock('bmkg_earthquake_broadcast_lock', 120);
        if (! $lock->get()) {
            return [
                'success' => false,
                'status' => 'locked',
                'message' => 'Pemeriksaan gempa BMKG TEWS lain sedang berjalan.',
                'sent_alerts' => 0,
            ];
        }

        try {
            $settings = WahaN8nSetting::first();
            if (! $settings || ! $settings->is_earthquake_alert_enabled) {
                return [
                    'success' => true,
                    'status' => 'disabled',
                    'message' => 'Alert gempa bumi BMKG TEWS sedang dinonaktifkan.',
                    'sent_alerts' => 0,
                ];
            }

            $groups = WaBroadcastGroup::query()
                ->where('is_active', true)
                ->where('receive_earthquake_alert', true)
                ->orderBy('id')
                ->limit(self::MAX_GROUPS_PER_RUN)
                ->get();

            $res = $this->weatherService->checkBmkgEarthquake(
                (float) ($settings->earthquake_min_magnitude ?: 5.0),
                (int) ($settings->earthquake_max_distance_km ?: 300)
            );

            $settings->update(['last_earthquake_check' => now()]);
            WahaN8nSetting::clearCache();

            if (! ($res['success'] ?? false)) {
                return ['success' => false, 'status' => 'bmkg_error', 'message' => $res['message'] ?? 'Gagal mengambil data gempa BMKG TEWS.', 'sent_alerts' => 0];
            }

            if (! ($res['should_broadcast'] ?? false)) {
                $eq = $res['earthquake'];

                return [
                    'success' => true,
                    'status' => 'below_threshold',
                    'message' => "Gempa terakhir M {$eq['magnitude']} ({$eq['wilayah']}, jarak {$eq['distance_km']} km) tidak memenuhi ambang broadcast.",
                    'sent_alerts' => 0,
                ];
            }

            if ($groups->isEmpty()) {
                return ['success' => true, 'status' => 'no_groups', 'message' => 'Tidak ada grup aktif penerima alert gempa.', 'sent_alerts' => 0];
            }

            $eq = $res['earthquake'];
            $exists = BmkgAlertLog::query()
                ->where('source_type', 'earthquake')
                ->where('alert_guid', $eq['id'])
                ->where('content_hash', $eq['content_hash'])
                ->exists();

            if ($exists) {
                return ['success' => true, 'status' => 'duplicate', 'message' => "Gempa {$eq['id']} sudah pernah dibroadcast (dilewati).", 'sent_alerts' => 0];
            }

            if ($dryRun) {
                return ['success' => true, 'status' => 'dry_run', 'message' => "[DRY-RUN] Akan mengirim peringatan gempa M {$eq['magnitude']} ({$eq['wilayah']}) ke {$groups->count()} grup.", 'sent_alerts' => 1];
            }

            $log = BmkgAlertLog::create([
                'source_type' => 'earthquake',
                'alert_guid' => $eq['id'],
                'content_hash' => $eq['content_hash'],
                'severity' => $res['tsunami_alert'] ? 'Extreme' : ($eq['magnitude'] >= 6.0 ? 'Severe' : 'Moderate'),
                'urgency' => 'Immediate',
                'headline' => mb_substr("Gempa M {$eq['magnitude']} — {$eq['wilayah']}", 0, 255),
                'area_matched' => $eq['distance_km'] !== null ? "Jarak ~{$eq['distance_km']} km dari Kec. {$res['region']['kecamatan']}" : $eq['wilayah'],
                'effective_at' => ! empty($eq['occurred_at']) ? Carbon::parse($eq['occurred_at']) : now(),
                'raw_payload' => $eq,
                'broadcast_status' => 'pending',
            ]);

            $message = $this->formatEarthquakeMessage($eq, $res['region'], (bool) $res['tsunami_alert']);
            $whatsapp = WhatsAppManager::driver();
            $sentCount = 0;
            $failedCount = 0;
            $totalGroups = $groups->count();

            foreach ($groups as $index => $group) {
                try {
                    $sendRes = $whatsapp->sendMessage($group->group_jid, $message);
                    $ok = (bool) ($sendRes['success'] ?? false);
                    WaBroadcastDelivery::create([
                        'bmkg_alert_log_id' => $log->id,
                        'wa_broadcast_group_id' => $group->id,
                        'group_jid' => $group->group_jid,
                        'message_type' => 'earthquake',
                        'status' => $ok ? 'sent' : 'failed',
                        'provider_response' => mb_substr((string) ($sendRes['message'] ?? ''), 0, 1000),
                        'sent_at' => now(),
                    ]);
                    $ok ? $sentCount++ : $failedCount++;
                } catch (\Throwable $e) {
                    $failedCount++;
                    WaBroadcastDelivery::create([
                        'bmkg_alert_log_id' => $log->id,
                        'wa_broadcast_group_id' => $group->id,
                        'group_jid' => $group->group_jid,
                        'message_type' => 'earthquake',
                        'status' => 'failed',
                        'provider_response' => mb_substr($e->getMessage(), 0, 1000),
                        'sent_at' => now(),
                    ]);
                }
                if ($index < $totalGroups - 1) {
                    usleep(random_int(2000000, 4000000));
                }
            }

            $log->update([
                'broadcast_status' => $sentCount === 0 ? 'failed' : ($failedCount > 0 ? 'partial' : 'sent'),
                'sent_groups_count' => $sentCount,
                'failed_groups_count' => $failedCount,
            ]);
            Cache::forget('bmkg_latest_earthquake_summary');

            return [
                'success' => true,
                'status' => 'completed',
                'message' => "Alert gempa terkirim ke {$sentCount} grup ({$failedCount} gagal).",
                'sent_alerts' => 1,
            ];
        } finally {
            $lock->release();
        }
    }

    public function formatEarthquakeMessage(array $eq, array $region, bool $tsunamiAlert = false): string
    {
        $kecUpper = mb_strtoupper($region['kecamatan']);
        $header = $tsunamiAlert
            ? "🚨 *PERINGATAN GEMPA & POTENSI TSUNAMI — KEC. {$kecUpper}*"
            : "🌍 *INFO GEMPA BUMI TERKINI (BMKG) — KEC. {$kecUpper}*";
        $distLine = $eq['distance_km'] !== null ? "\n📏 *Jarak dari Kec. {$region['kecamatan']}:* ~{$eq['distance_km']} km" : '';
        $mapLine = ! empty($eq['shakemap_url']) ? "\n🗺️ *Peta Guncangan (Shakemap):* {$eq['shakemap_url']}\n" : '';

        return "{$header}\n\n"
            ."📊 *Magnitudo:* M {$eq['magnitude']} | *Kedalaman:* {$eq['kedalaman']}\n"
            ."🕒 *Waktu:* {$eq['tanggal']}, {$eq['jam']}\n"
            ."📍 *Pusat Gempa:* {$eq['wilayah']}{$distLine}\n"
            ."⚠️ *Potensi:* {$eq['potensi']}\n"
            ."📢 *Dirasakan:* {$eq['dirasakan']}\n"
            .$mapLine
            ."\n_Sumber Resmi: ".WeatherService::SOURCE_ATTRIBUTION."_\n"
            .'_Disampaikan satu arah oleh '.$this->resolveBotName($region['kecamatan'] ?? 'Kecamatan').' AI — Pemerintah Kecamatan '.$region['kecamatan'].'_';
    }

    /**
     * Resolve dynamic bot display name from AppProfile (white-label ready).
     */
    protected function resolveBotName(string $kecamatan): string
    {
        $raw = trim((string) (AppProfile::first()?->ai_bot_name ?? ''), " \t\n\r\0\x0B*");
        if ($raw !== '' && strcasecmp($raw, 'SAE-Bot') !== 0) {
            return $raw;
        }

        return 'SAPA '.mb_strtoupper(trim($kecamatan) ?: 'KECAMATAN');
    }

    /**
     * Backward-compatibility bridge: import legacy comma-separated broadcast_group_ids once.
     */
    protected function bootstrapLegacyGroupsIfEmpty(WahaN8nSetting $settings): void
    {
        if (WaBroadcastGroup::query()->exists()) {
            return;
        }

        $raw = (string) ($settings->broadcast_group_ids ?? '');
        if (trim($raw) === '') {
            return;
        }

        $parts = array_filter(array_map('trim', explode(',', $raw)), fn ($id) => str_ends_with(strtolower($id), '@g.us'));
        foreach ($parts as $jid) {
            WaBroadcastGroup::firstOrCreate(
                ['group_jid' => $jid],
                [
                    'group_name' => $jid,
                    'category' => 'trantibum',
                    'is_active' => true,
                ]
            );
        }
    }
}
