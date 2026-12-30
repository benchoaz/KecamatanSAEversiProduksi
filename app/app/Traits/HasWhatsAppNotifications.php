<?php

namespace App\Traits;

use App\Jobs\ScreenPublicServiceForManagerJob;
use App\Models\AiTrustedNumber;
use App\Models\PublicService;
use App\Models\WaComplaintMessageLink;
use App\Models\WahaN8nSetting;
use App\Models\WorkDirectory;
use App\Services\WhatsApp\AiManagerDispatcher;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

trait HasWhatsAppNotifications
{
    /**
     * Send WhatsApp notification via active WA provider (primary) or n8n webhook (fallback).
     *
     * Provider priority:
     *   1. WhatsAppManager::driver()    — uses whichever provider admin set in dashboard
     *                                     (WAHA / Fonnte / UltraMsg / Generic HTTP)
     *   2. n8n webhook (if configured)  — fallback jika provider utama gagal
     *
     * Dengan urutan ini, admin bisa ganti provider kapan saja dari dashboard
     * tanpa perlu mengubah workflow n8n.
     */
    protected function sendWaNotification($model, $type = 'status_update'): bool
    {
        try {
            $phone = $this->normalizePhone($model->whatsapp ?? $model->contact_wa ?? $model->no_wa);
            if (! $phone) {
                Log::warning('WhatsApp Notification skipped: no phone number', [
                    'model_id' => $model->id ?? 'unknown',
                    'type' => $type,
                ]);

                return false;
            }

            $message = $this->buildWaMessage($model, $type);

            // 1. PRIMARY: Active WhatsApp Provider (WAHA / Fonnte / UltraMsg / Generic HTTP)
            //    Langsung kirim ke provider yang dipilih admin di dashboard
            try {
                $provider = WhatsAppManager::driver();
                $providerType = $provider->getProviderType();
                $result = $provider->sendMessage($phone, $message);

                if ($result['success'] ?? false) {
                    Log::info('WhatsApp Notification sent via active provider', [
                        'provider' => $providerType,
                        'phone' => $phone,
                        'type' => $type,
                    ]);

                    return true;
                }

                Log::warning("WhatsApp provider [{$providerType}] failed, trying n8n fallback", [
                    'error' => $result['message'] ?? 'Unknown error',
                    'phone' => $phone,
                ]);
            } catch (\Exception $providerErr) {
                Log::warning('WhatsApp provider threw exception, trying n8n fallback', [
                    'error' => $providerErr->getMessage(),
                ]);
            }

            // 2. FALLBACK: n8n Webhook (jika provider utama gagal)
            $n8nWebhook = config('services.n8n.reply_webhook_url');

            if ($n8nWebhook) {
                $payload = [
                    'phone' => $phone,
                    'chatId' => str_replace('+', '', $phone).'@c.us',
                    'message' => $message,
                    'replyText' => $message,
                    'reply' => $message,
                    'type' => $type,
                    'category' => $model->category ?? 'service',
                    'service_id' => $model->id,
                    'uuid' => $model->uuid ?? $model->manage_token ?? $model->id,
                    'tracking_code' => $model->tracking_code ?? null,
                ];

                $response = Http::timeout(10)->post($n8nWebhook, $payload);

                if ($response->successful()) {
                    Log::info('WhatsApp Notification sent via n8n fallback', [
                        'phone' => $phone,
                        'type' => $type,
                    ]);

                    return true;
                }

                Log::warning('n8n Webhook fallback also failed', ['status' => $response->status()]);
            }

            Log::error('WhatsApp Notification FAILED: all methods exhausted', [
                'phone' => $phone,
                'type' => $type,
            ]);

            return false;

        } catch (\Exception $e) {
            Log::error('Failed to send WhatsApp notification', [
                'error' => $e->getMessage(),
                'model_id' => $model->id ?? 'unknown',
            ]);

            return false;
        } finally {
            // 3. OPERATOR NOTIFICATION (Extra)
            // Jika ini pengajuan baru ('submission'), kirim juga ke Operator/Admin agar cepat respon
            if ($type === 'submission') {
                $this->sendToOperator($model);
            }
        }
    }

    /**
     * Resolve recipient WhatsApp numbers for complaint operators (primary + backups) or Pimpinan (if sensitive).
     *
     * @return array<int, string>
     */
    protected function resolveOperatorPhones($model): array
    {
        $profile = appProfile();
        $phones = [];

        // Aduan sensitif (korupsi/pungli/dana desa/pidana): HANYA ke Pimpinan (Super Admin Trusted Numbers)
        if (($model->category ?? '') === PublicService::CATEGORY_PENGADUAN && ! empty($model->is_sensitive)) {
            $pimpinan = AiTrustedNumber::where('is_active', true)
                ->where('role', AiTrustedNumber::ROLE_SUPER_ADMIN)
                ->pluck('phone_number');

            foreach ($pimpinan as $p) {
                $norm = $this->normalizePhone($p);
                if ($norm) {
                    $phones[] = $norm;
                }
            }

            return array_values(array_unique($phones));
        }

        if ($profile) {
            if (($model->category ?? '') === PublicService::CATEGORY_PENGADUAN) {
                $primary = $this->normalizePhone($profile->whatsapp_complaint);
                if ($primary) {
                    $phones[] = $primary;
                }
                if (! empty($profile->whatsapp_complaint_backup)) {
                    foreach (preg_split('/[,;\s]+/', (string) $profile->whatsapp_complaint_backup) ?: [] as $bp) {
                        $norm = $this->normalizePhone($bp);
                        if ($norm) {
                            $phones[] = $norm;
                        }
                    }
                }
            } else {
                $svc = $this->normalizePhone($profile->whatsapp_service);
                if ($svc) {
                    $phones[] = $svc;
                } elseif ($cmp = $this->normalizePhone($profile->whatsapp_complaint)) {
                    $phones[] = $cmp;
                }
            }
        }

        if (empty($phones)) {
            $settings = WahaN8nSetting::getSettings();
            $fallback = $settings ? $this->normalizePhone($settings->operator_number) : null;
            if ($fallback) {
                $phones[] = $fallback;
            }
        }

        return array_values(array_unique($phones));
    }

    /**
     * Send summary notification to Operator/Admin (multi-operator & sensitive-safe)
     */
    protected function sendToOperator($model): void
    {
        try {
            // Fase 2 AI Asisten Manager: gunakan kartu keputusan terpadu bila ada nomor trusted aktif
            if ($model instanceof PublicService) {
                $dispatcher = app(AiManagerDispatcher::class);
                if ($dispatcher->isEnabled()) {
                    if ($model->category === PublicService::CATEGORY_PELAYANAN) {
                        if ($model->desa_confirmation_status === PublicService::DESA_CONFIRM_MENUNGGU) {
                            return;
                        }
                        ScreenPublicServiceForManagerJob::dispatch($model->id)->onQueue('default');

                        return;
                    }
                    if ($model->category === PublicService::CATEGORY_PENGADUAN) {
                        $dispatcher->dispatchComplaintCard($model);

                        return;
                    }
                }
            }

            $profile = appProfile();

            if ($profile && ! $profile->is_operator_notification_enabled && empty($model->is_sensitive)) {
                Log::info('Operator notification skipped: disabled in profile settings');

                return;
            }

            $operatorPhones = $this->resolveOperatorPhones($model);

            if (empty($operatorPhones)) {
                Log::warning('Operator notification skipped: nomor WA operator belum dikonfigurasi di Profil', [
                    'model_id' => $model->id ?? null,
                    'category' => $model->category ?? null,
                    'is_sensitive' => (bool) ($model->is_sensitive ?? false),
                ]);

                return;
            }

            $regionName = strtoupper(appProfile()->region_name ?? 'KECAMATAN');
            $isComplaint = ($model->category === PublicService::CATEGORY_PENGADUAN);
            $isSensitive = $isComplaint && ! empty($model->is_sensitive);

            $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://localhost')), '/');
            $adminUrl = $isComplaint
                ? "{$baseUrl}/kecamatan/pelayanan/pengaduan/{$model->id}"
                : "{$baseUrl}/kecamatan/pelayanan/{$model->id}";

            $reportId = $isComplaint ? "LAPOR-{$model->tracking_code}" : $model->tracking_code;
            $urgency = strtoupper((string) ($model->urgency ?? 'normal'));
            $desaLabel = $model->desa?->nama_desa ? "Desa {$model->desa->nama_desa}" : 'Umum / Kecamatan';

            if ($isSensitive) {
                $msg = "*ADUAN RAHASIA PIMPINAN (SENSITIF)*\n";
                $msg .= "ID: `{$reportId}` | Urgensi: *{$urgency}*\n";
                $msg .= "──────────────────\n";
                $msg .= "• *Status Privasi:* RAHASIA (akses terbatas Pimpinan)\n";
                $msg .= "• *Lokasi:* {$desaLabel}\n";
                $msg .= "• *Ringkasan:* Aduan mengandung indikasi sensitif. Silakan buka dashboard dengan akun Pimpinan/Super Admin untuk membaca detail lengkap.\n";
                $msg .= "──────────────────\n\n";
                $msg .= "*Buka Detail (Pimpinan):*\n{$adminUrl}\n\n";
                $msg .= "Layanan Digital Kecamatan {$regionName}";
            } else {
                $header = $isComplaint
                    ? ($urgency === 'DARURAT' ? '*PENGADUAN DARURAT BARU*' : '*PENGADUAN MASYARAKAT BARU*')
                    : '*NOTIFIKASI OPERATOR BARU*';

                $msg = "{$header}\n";
                $msg .= "ID: `{$reportId}`".($isComplaint ? " | Urgensi: *{$urgency}*" : '')."\n";
                $msg .= "──────────────────\n";
                $msg .= "• *Nama:* {$model->nama_pemohon}\n";
                $msg .= "• *Lokasi:* {$desaLabel}\n";
                $msg .= "• *WhatsApp:* {$model->whatsapp}\n";
                $msg .= '• *Kategori:* '.($model->getCategoryLabelAttribute() ?? '-')."\n";
                $msg .= '• *Isi:* '.(trim(str_replace('['.($model->jenis_pengaduan ?? '').']', '', (string) ($model->uraian ?? ''))) ?: '-')."\n";
                $msg .= "──────────────────\n\n";
                $msg .= "*Klik untuk Proses:*\n{$adminUrl}\n\n";
                if ($isComplaint) {
                    $msg .= "_Tip: Cukup klik *Reply* pada pesan ini dengan bahasa biasa (mis. 'bilang ke warga sedang dicek' atau 'sudah selesai') untuk memproses langsung tanpa buka web._\n\n";
                }
                $msg .= "Layanan Digital Kecamatan {$regionName}";
            }

            $provider = WhatsAppManager::driver();
            foreach ($operatorPhones as $operatorPhone) {
                $res = $provider->sendMessage($operatorPhone, $msg);
                $waMsgId = data_get($res, 'data.results.message_id')
                    ?? data_get($res, 'data.message_id')
                    ?? data_get($res, 'message_id');

                if ($isComplaint && is_string($waMsgId) && trim($waMsgId) !== '' && ! empty($model->id)) {
                    try {
                        WaComplaintMessageLink::create([
                            'wa_message_id' => trim($waMsgId),
                            'phone' => $operatorPhone,
                            'actor_type' => 'operator',
                            'public_service_id' => $model->id,
                            'created_at' => now(),
                        ]);
                    } catch (\Throwable $linkErr) {
                        Log::warning('Gagal simpan WaComplaintMessageLink: '.$linkErr->getMessage());
                    }
                }

                Log::info('Operator notification dispatched', [
                    'phone' => $operatorPhone,
                    'success' => (bool) ($res['success'] ?? false),
                    'wa_message_id' => $waMsgId,
                    'sensitive' => $isSensitive,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Failed to send operator notification', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Normalize phone number to 62 prefix
     */
    protected function normalizePhone($phone): ?string
    {
        $normalized = PhoneNormalizer::toIndonesian($phone ? (string) $phone : null, true);

        return $normalized !== '' ? $normalized : null;
    }

    /**
     * Build standard messages based on type
     */
    protected function buildWaMessage($model, $type): string
    {
        $regionName = strtoupper(appProfile()->region_name ?? 'KECAMATAN');

        // WA Reply: send petugas's custom text directly
        if ($type === 'wa_reply') {
            $msg = "💬 *Jawaban Resmi Kecamatan {$regionName}*\n\n";
            $msg .= $model->public_response ?? '(Tidak ada pesan)';
            $msg .= "\n\n";
            $msg .= '🆔 ID Permohonan: `'.($model->tracking_code ?? $model->uuid)."`\n";
            $msg .= '📅 '.now()->format('d M Y, H:i')." WIB\n\n";
            $msg .= "Ketik *STATUS* untuk melihat progres terkini.\n";
            $msg .= "_Pesan otomatis dari Layanan Digital {$regionName}_";

            return $msg;
        }

        if ($type === 'submission') {
            $msg = "📝 *Konfirmasi Pendaftaran*\n\n";
            $msg .= "Terima kasih, permohonan Anda telah kami terima.\n\n";
            $msg .= "📌 *ID Lacak:* `{$model->tracking_code}`\n";
            $msg .= '📂 Layanan: '.($model->jenis_layanan ?? 'Pelayanan Berkas')."\n";
            $msg .= "👤 Pemohon: {$model->nama_pemohon}\n";
            $msg .= '📅 Tanggal: '.now()->format('d M Y, H:i')."\n\n";
            $msg .= "Gunakan ID Lacak di atas untuk mengecek status permohonan Anda di website kami atau ketik *STATUS* di chat ini.\n\n";
            $msg .= "_Pesan otomatis dari Layanan Digital {$regionName}_";

            return $msg;
        }

        // Default: Status Update (Copied & Refined from PelayananController)
        $statusLabel = $model->status_label ?? $model->status;
        $statusEmoji = match ($model->status) {
            PublicService::STATUS_MENUNGGU => '⏳',
            PublicService::STATUS_MENUNGGU_KELENGKAPAN => '📎',
            PublicService::STATUS_DIPROSES => '🔄',
            PublicService::STATUS_SELESAI => '✅',
            PublicService::STATUS_DITOLAK => '❌',
            default => '📋'
        };

        $idDisplay = $model->uuid ?? $model->tracking_code ?? $model->id;
        $trackingToken = $model->tracking_code ?? $model->uuid;

        $msg = "{$statusEmoji} *Update Status Layanan*\n\n";
        $msg .= "🆔 ID: `{$idDisplay}`\n";
        $msg .= '📂 Layanan: '.($model->jenis_layanan ?? 'Pelayanan')."\n";
        $msg .= "📊 Status: *{$statusLabel}*\n";
        $msg .= '📅 Update: '.now()->format('d M Y, H:i')."\n\n";

        if (! empty($model->public_response)) {
            $msg .= "📝 *Respon Petugas:*\n{$model->public_response}\n\n";
        }

        if ($model->status === PublicService::STATUS_MENUNGGU_KELENGKAPAN) {
            $msg .= "⚠️ *Tindakan Diperlukan:*\nPermohonan Anda belum dapat diproses karena dokumen persyaratan wajib belum lengkap. Mohon segera melengkapi dokumen sesuai catatan petugas di atas, atau datang ke Kantor Kecamatan / Operator Desa dengan membawa berkas asli.\n\n";
        }

        if ($model->status === PublicService::STATUS_SELESAI) {
            if (in_array($model->category ?? '', [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN])) {
                $workDir = WorkDirectory::where('contact_phone', $model->whatsapp)
                    ->where('display_name', $model->nama_pemohon)
                    ->latest()
                    ->first();

                $jenisLapakan = ($model->category == PublicService::CATEGORY_UMKM) ? 'Lapak UMKM' : 'Profil Jasa';
                $msg .= "🌟 *Selamat! {$jenisLapakan} Anda diverifikasi.*\n\n";

                if ($workDir) {
                    $msg .= "✅ Usaha/Jasa Anda kini sudah *otomatis tampil* dan dapat dicari di halaman Direktori Ekonomi website Kecamatan.\n\n";
                    $msg .= "🌐 *Lihat tampilan lapak publik Anda disini:*\n";
                    $msg .= route('economy.show', $workDir->id)."\n\n";
                }
            } elseif ($model->completion_type === 'digital' && $model->result_file_path) {
                $expiresAt = ($model->result_expires_at && $model->result_expires_at->isFuture())
                    ? $model->result_expires_at
                    : now()->addDays(7);
                $signedDownloadUrl = URL::temporarySignedRoute(
                    'public.service.download-result',
                    $expiresAt,
                    ['service' => $model->id]
                );
                $msg .= '📎 *Dokumen PDF Anda sudah siap (berlaku s/d '.$expiresAt->timezone('Asia/Jakarta')->format('d M Y, H:i')." WIB):*\n";
                $msg .= $signedDownloadUrl."\n\n";
            } elseif ($model->completion_type === 'physical') {
                $msg .= "📍 *Dokumen Siap Diambil di Kantor:*\n";
                if ($model->ready_at) {
                    $msg .= '⏰ Waktu: '.$model->ready_at->format('d M Y, H:i')."\n";
                }
                if ($model->pickup_person) {
                    $msg .= "👤 Petugas: {$model->pickup_person}\n";
                }
                $msg .= "\n";
            }
        }

        if (! in_array($model->category ?? '', [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN])) {
            $trackingUrl = url('/layanan?q='.$trackingToken);
            $msg .= "🌐 *Cek Detail Online:*\n{$trackingUrl}\n\n";
            $msg .= '💡 Ketik *STATUS* untuk cek progres via WhatsApp.';
        }

        return $msg;
    }
}
