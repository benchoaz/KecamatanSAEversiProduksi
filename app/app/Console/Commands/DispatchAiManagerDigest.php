<?php

namespace App\Console\Commands;

use App\Models\AiTrustedNumber;
use App\Services\WhatsApp\AiManagerAnalyticsService;
use App\Services\WhatsApp\AiManagerBriefingService;
use App\Services\WhatsApp\AiManagerDispatcher;
use App\Services\WhatsApp\WhatsAppManager;
use App\Services\WhatsApp\WorkingHoursGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class DispatchAiManagerDigest extends Command
{
    protected $signature = 'app:dispatch-ai-manager-digest {--mode=morning : Mode digest (morning, closing, atau weekly_executive)}';

    protected $description = 'Kirim ringkasan pagi/sore/mingguan AI Asisten Manager dan flush antrean jam tenang';

    public function handle(
        WorkingHoursGuard $hoursGuard,
        AiManagerDispatcher $dispatcher,
        AiManagerBriefingService $briefing,
        AiManagerAnalyticsService $analytics
    ): int {
        $mode = strtolower((string) $this->option('mode'));
        if (! in_array($mode, ['morning', 'closing', 'weekly_executive'], true)) {
            $this->error("Mode tidak valid: {$mode}. Gunakan morning, closing, atau weekly_executive.");

            return self::INVALID;
        }

        $profile = appProfile();
        if ($profile && isset($profile->wa_manager_enabled) && ! $profile->wa_manager_enabled) {
            $this->info('AI Asisten Manager dinonaktifkan di profil.');

            return self::SUCCESS;
        }

        if ($mode === 'closing' && $profile && isset($profile->wa_closing_digest_enabled) && ! $profile->wa_closing_digest_enabled) {
            $this->info('Rekap sore dinonaktifkan di profil.');

            return self::SUCCESS;
        }

        $recipients = AiTrustedNumber::with('user')
            ->where('is_active', true)
            ->get()
            ->filter(fn (AiTrustedNumber $t) => $t->isEffectivelyActive() && (bool) ($t->on_duty ?? true))
            ->filter(function (AiTrustedNumber $t) use ($mode) {
                $isLeader = $t->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $t->hasScope(AiTrustedNumber::SCOPE_CAMAT);
                if ($mode === 'weekly_executive') {
                    return $isLeader;
                }

                return $isLeader
                    || $t->hasScope(AiTrustedNumber::SCOPE_PELAYANAN_CAPIL)
                    || $t->hasScope(AiTrustedNumber::SCOPE_KESRA)
                    || $t->hasScope(AiTrustedNumber::SCOPE_PENGADUAN);
            });

        if ($recipients->isEmpty()) {
            $this->info('Tidak ada penerima aktif untuk digest.');

            return self::SUCCESS;
        }

        $driver = WhatsAppManager::driver();
        $dispatchedIds = [];
        $sent = 0;

        foreach ($recipients as $recipient) {
            try {
                if ($mode === 'morning') {
                    $scopes = ($recipient->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $recipient->hasScope(AiTrustedNumber::SCOPE_CAMAT))
                        ? null
                        : ($recipient->scopes ?? []);
                    $items = $hoursGuard->pendingSilentItems($scopes);
                    $msg = $briefing->buildMorningDigest($recipient, $items);
                    $res = $driver->sendMessage($recipient->phone_number, $msg);
                    if ($res['success'] ?? false) {
                        $sent++;
                        $dispatchedIds = array_merge($dispatchedIds, $items->pluck('id')->all());
                    }
                } elseif ($mode === 'weekly_executive') {
                    $msg = $analytics->buildExecutiveReportText('minggu');
                    $res = $driver->sendMessage($recipient->phone_number, $msg);
                    if ($res['success'] ?? false) {
                        $sent++;
                    }
                } else {
                    $isLeader = $recipient->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $recipient->hasScope(AiTrustedNumber::SCOPE_CAMAT);
                    $msg = $isLeader
                        ? $analytics->buildCamatExecutiveDigest()
                        : $briefing->buildClosingDigest($recipient);
                    $res = $driver->sendMessage($recipient->phone_number, $msg);
                    if ($res['success'] ?? false) {
                        $sent++;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('[DispatchAiManagerDigest] Gagal kirim: '.$e->getMessage());
            }
        }

        if ($mode === 'morning' && ! empty($dispatchedIds)) {
            $hoursGuard->markSilentItemsDispatched(array_values(array_unique($dispatchedIds)));
        }

        if ($mode === 'morning') {
            $dispatcher->dispatchSocialTokenExpiryAlerts();
        }

        $this->info("Digest {$mode} selesai terkirim ke {$sent} penerima.");

        return self::SUCCESS;
    }
}
