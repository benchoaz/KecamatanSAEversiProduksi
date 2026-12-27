<?php

namespace App\Console\Commands;

use App\Models\WaNewsSession;
use App\Models\WhatsappLog;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RemindAndExpireWhatsappSessions extends Command
{
    protected $signature = 'app:process-wa-session-reminders';

    protected $description = 'Kirim pengingat 1x (jam ke-2) dan notifikasi kedaluwarsa (jam ke-12) untuk seluruh sesi ber-tahap Bot WA (UMKM, Jasa, Pengaduan, Berita) di luar jam tidur.';

    public function handle(): int
    {
        $nowWib = now()->timezone('Asia/Jakarta');
        $hour = (int) $nowWib->format('G');

        // Respect quiet hours (21:00 - 07:00 WIB): do not disturb citizens at night
        if ($hour < 7 || $hour >= 21) {
            $this->info("Di luar jam sopan ({$nowWib->format('H:i')} WIB), pengingat ditunda sampai 07:00 WIB.");

            return self::SUCCESS;
        }

        $now = now();
        $reminded = 0;
        $expired = 0;

        // 1. All multi-step guided WhatsappSessions (UMKM Promo, Jasa, Pengaduan)
        $sessions = WhatsappSession::whereNotNull('state')
            ->where('updated_at', '<=', $now->copy()->subHours(2))
            ->limit(25)
            ->get();

        foreach ($sessions as $session) {
            if (! $session->isGuidedFlow()) {
                continue;
            }

            $meta = $session->guidedFlowMeta();
            if (! $meta) {
                continue;
            }

            $idleHours = (int) $session->updated_at->diffInHours($now, true);
            $temp = is_array($session->temp_data) ? $session->temp_data : [];

            // Case A: >= 12 hours idle -> clear session & send 1 polite expiry notice
            if ($idleHours >= 12) {
                $msg = "⏰ *Sesi Berakhir — {$meta['flow']}*\n\n"
                    ."Sesi Anda pada *{$meta['step']}* telah berakhir karena tidak ada balasan selama 12 jam.\n\n"
                    ."Kapan saja siap, silakan mulai kembali dengan mengetik *{$meta['restart_hint']}* (atau *MENU*).";

                $session->clear();
                $this->sendSafe($session->phone, $msg, 'session_expired_notice');
                $expired++;
                continue;
            }

            // Case B: 2..11 hours idle & not yet reminded -> send 1 gentle reminder without altering updated_at
            if (empty($temp['reminded_at'])) {
                $msg = "🔔 *Pengingat — {$meta['flow']}*\n\n"
                    ."Halo Bapak/Ibu, proses Anda masih menunggu di:\n"
                    ."👉 *{$meta['step']}*\n\n"
                    ."Silakan balas pesan ini untuk melanjutkan, atau ketik *BATAL* jika tidak jadi.";

                $temp['reminded_at'] = $now->toIso8601String();
                $session->timestamps = false;
                $session->temp_data = $temp;
                $session->save();
                $session->timestamps = true;

                $this->sendSafe($session->phone, $msg, 'session_step_reminder');
                $reminded++;
            }
        }

        // 2. Active WhatsApp News Creation sessions (trusted staff interviews)
        if (class_exists(WaNewsSession::class)) {
            $newsSessions = WaNewsSession::whereIn('state', WaNewsSession::activeStates())
                ->where('updated_at', '<=', $now->copy()->subHours(2))
                ->limit(15)
                ->get();

            foreach ($newsSessions as $ns) {
                $idleHours = (int) $ns->updated_at->diffInHours($now, true);
                $meta = is_array($ns->extracted_5w1h) ? $ns->extracted_5w1h : [];

                if ($idleHours >= 12 || ($ns->expires_at && $ns->expires_at->isPast())) {
                    $ns->update(['state' => WaNewsSession::STATE_EXPIRED]);
                    $msg = "⏰ *Sesi Pembuatan Berita Berakhir*\n\n"
                        ."Sesi wawancara berita Anda telah berakhir karena tidak ada balasan selama 12 jam.\n"
                        .'Ketik *!berita* kapan saja untuk memulai draf berita baru.';
                    $this->sendSafe((string) $ns->phone, $msg, 'news_session_expired');
                    $expired++;
                    continue;
                }

                if (empty($meta['_reminded_at'])) {
                    $meta['_reminded_at'] = $now->toIso8601String();
                    $ns->timestamps = false;
                    $ns->extracted_5w1h = $meta;
                    $ns->save();
                    $ns->timestamps = true;

                    $stepLabel = match ($ns->state) {
                        WaNewsSession::STATE_COLLECTING => 'Pengumpulan Bahan / Foto',
                        WaNewsSession::STATE_CLARIFYING, WaNewsSession::STATE_INTERVIEW => 'Wawancara 5W+1H',
                        WaNewsSession::STATE_CONFIRM_DATA => 'Konfirmasi Data Berita',
                        WaNewsSession::STATE_PREVIEW => 'Pratinjau & Persetujuan Tayang',
                        default => (string) $ns->state,
                    };
                    $msg = "🔔 *Pengingat Sesi Berita*\n\n"
                        ."Draf berita Anda masih menunggu di tahap *{$stepLabel}*.\n"
                        .'Silakan balas untuk melanjutkan, atau ketik *BATAL* untuk membatalkan.';
                    $this->sendSafe((string) $ns->phone, $msg, 'news_session_reminder');
                    $reminded++;
                }
            }
        }

        $this->info("Pengingat sesi WA selesai: {$reminded} pengingat dikirim, {$expired} sesi kedaluwarsa diberitahukan.");

        return self::SUCCESS;
    }

    protected function sendSafe(string $phone, string $message, string $intent): void
    {
        try {
            WhatsAppManager::send($phone, $message);
            WhatsappLog::logInteraction($phone, '[SYSTEM_REMINDER]', $intent, $message, true);
            usleep(400000); // 0.4s gentle pacing for GOWA safety
        } catch (\Throwable $e) {
            Log::warning('[WaSessionReminder] Send failed', ['phone' => $phone, 'error' => $e->getMessage()]);
        }
    }
}
