---
name: whatsapp-gowa-debugger
description: >-
  Runbook untuk men-debug, mensimulasikan, dan memelihara integrasi Bot WhatsApp GOWA
  (go-whatsapp-web-multidevice), webhook HMAC /api/whatsapp/gowa-webhook, antrean
  ProcessIncomingWhatsappMessage, WaBotRouter, IntentHandler, StateHandler, dan AiHandler
  (SAPA BESUK). Gunakan skill ini ketika pengguna melapor bot WA tidak membalas, salah intent,
  sesi nyangkut, duplikat balasan, atau meminta penambahan/pengujian fitur bot WhatsApp.
---

# WhatsApp GOWA & SAPA BESUK Bot Debugger

Gunakan prosedur ini untuk mengembangkan atau men-debug alur pesan WhatsApp pada BesukSAE (stack produksi menggunakan **GOWA** secara langsung ke Laravel tanpa n8n).

## Arsitektur Jalur Pesan Masuk (GOWA → Laravel)

1. **GOWA Container (`gowa-kecamatan`, port internal `3000`, host `127.0.0.1:3099`)** mengirim HTTP POST ke `http://nginx/api/whatsapp/gowa-webhook` dengan header `X-Hub-Signature-256`.
2. **`WhatsappController::handleGowaWebhook`** ([WhatsappController.php](../../../../app/app/Http/Controllers/Api/WhatsappController.php)):
   - Memvalidasi HMAC-SHA256 menggunakan `config('services.gowa.webhook_secret')`.
   - Mengabaikan non-message events, grup (`@g.us`), channel (`@newsletter`), `status@broadcast`, `from_me`, dan nomor bot sendiri.
   - Melakukan deduplikasi idempoten (`Cache::add("gowa_msgid_{$msgId}", 1, 3600)`).
   - Melempar job `ProcessIncomingWhatsappMessage` ke queue `whatsapp` (`kecamatan-redis-queue`) dan membalas HTTP 200 dalam < 15 ms.
3. **`ProcessIncomingWhatsappMessage`** ([ProcessIncomingWhatsappMessage.php](../../../../app/app/Jobs/ProcessIncomingWhatsappMessage.php)):
   - Mengunci per nomor (`WithoutOverlapping` + `Cache::lock("gowa_user_lock_{$phone}")`).
   - Memanggil `WhatsappController::handle()` secara internal:
     1. `OperatorComplaintReplyHandler` (balasan pengaduan via native WA Reply petugas).
     2. `PartnerComplaintReplyHandler` (balasan mitra Kades/Polsek/Bidan/KUA).
     3. `WaBotRouter::dispatchPriorityFlows()` (alur khusus Berita & Promosi UMKM Dual-Mode).
     4. `StateHandler` (jika `WhatsappSession` aktif dan belum stale) atau `IntentHandler` → fallback ke `AiHandler` (Gemini `SAPA BESUK`).
   - Mengirim balasan keluar melalui `WhatsAppManager::send($replyTarget, $finalReply)`.

## Langkah 1: Simulasi Payload & HMAC GOWA Lokal

Gunakan skrip helper [simulate_gowa_webhook.py](./scripts/simulate_gowa_webhook.py) untuk membuat atau mengirim request GOWA ber-signature HMAC valid:

```powershell
# Hanya cetak header HMAC & body JSON (dry-run)
python .agents/plugins/besuksae-devkit/skills/whatsapp-gowa-debugger/scripts/simulate_gowa_webhook.py --phone 6281234567890 --text "MENU" --secret "test-secret" --dry-run

# Kirim langsung ke server lokal (mis. http://127.0.0.1:8000/api/whatsapp/gowa-webhook)
python .agents/plugins/besuksae-devkit/skills/whatsapp-gowa-debugger/scripts/simulate_gowa_webhook.py --url http://127.0.0.1:8000/api/whatsapp/gowa-webhook --phone 6281234567890 --text "syarat kk baru" --secret "ISI_SECRET"
```

## Langkah 2: Checklist Audit Bug Bot WhatsApp

- **Sesi Tidak Pernah Reset (`state_update => null`)**: Pastikan handler mengembalikan key `'state_update' => null` dan pengecekan menggunakan `array_key_exists('state_update', $response)` (BUKAN `isset()`).
- **Pesan Kosong dengan Foto**: Jika warga mengirim foto tanpa caption di luar state `STATE_FOTO` (UMKM/Jasa/Pengaduan/Berita), `ProcessIncomingWhatsappMessage` memang dirancang memberi panduan menu 1/2, bukan meneruskannya ke AI teks.
- **Format Teks Rusak di HP Warga**: Pastikan string balasan TIDAK mengandung `**bold**`, `### Heading`, atau `[link](https://...)`. Gunakan `*bold*`, poin `•`, dan URL telanjang.
- **Perubahan di `app/Jobs/` atau `app/Services/WhatsApp/` Tidak Aktif di Produksi**: Worker `kecamatan-queue` adalah proses long-running; setelah deploy `--quick`, pastikan `php artisan queue:restart` dijalankan di container `app`.

## Langkah 3: Jalankan Pengujian Otomatis Bot WA

Jalankan seluruh unit & feature test WhatsApp melalui WSL PHP 8.3 sebelum commit:

```powershell
wsl -e bash -lc "cd /mnt/c/BesukSAE/app && php vendor/bin/phpunit tests/Unit/WaBotRouterTest.php tests/Unit/WhatsAppFormatterTest.php tests/Unit/PhoneNormalizerTest.php tests/Unit/CancelIntentDetectorTest.php tests/Unit/ConversationalFormAssistantTest.php tests/Feature/GowaWebhookFeatureTest.php"
```
