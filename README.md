# 🏛️ BesukSAE — Portal Layanan Publik & Bot AI Kecamatan Besuk

[![Laravel](https://img.shields.io/badge/Laravel-10-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![MariaDB](https://img.shields.io/badge/MariaDB-10.11-003545?style=for-the-badge&logo=mariadb&logoColor=white)](https://mariadb.org)
[![GOWA](https://img.shields.io/badge/GOWA-WhatsApp%20Go-25D366?style=for-the-badge&logo=whatsapp&logoColor=white)](https://github.com/aldinokemal/go-whatsapp-web-multidevice)
[![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?style=for-the-badge&logo=docker&logoColor=white)](https://www.docker.com)

> **"Mewujudkan Pelayanan Prima melalui Transformasi Digital yang Inklusif, Aman, Hemat Sumber Daya, dan Akuntabel."**

Repositori resmi **BesukSAE** (Sistem Integrasi Layanan Publik Digital) **Kecamatan Besuk, Kabupaten Probolinggo** — mencakup **17 desa**. Versi produksi terbaru telah bermigrasi penuh dari WAHA + n8n ke **GOWA (Go Native, ~30–60 MB RAM)** dengan arsitektur **satu kali deploy terpadu**, **3 mesin AI terisolasi**, verifikasi berlapis **Operator Layanan Desa (OLD)**, peringatan dini **BMKG CAP & TEWS**, serta **Media Sosial Product Blasting UMKM**.

---

## 🏗️ Arsitektur Sistem Terpadu (Single Deploy)

Dashboard Laravel bertindak sebagai **"Single Source of Truth"** untuk logika bisnis, webhook WhatsApp, scheduler, AI, dan manajemen berkas privat.

```mermaid
flowchart TD
    Warga((Warga 17 Desa)) <--> |WhatsApp| GOWA["GOWA Gateway (Go ~30-60 MB RAM)"]
    GOWA <--> |Webhook HMAC + REST| Nginx["Nginx + Traefik SSL"]
    Nginx <--> App["Laravel 10 Core (API + Web Portal)"]
    App <--> DB[("MariaDB 10.11 Low-RAM")]
    App <--> Redis[("Redis 7 Cache & Session")]
    Sched["Laravel Scheduler (schedule:work)"] --> App

    subgraph "3 Mesin AI Terisolasi (API Key Wajib Terpisah)"
        AI1["1. SAPA BESUK AI (Bot WA Warga & Memori Global)"]
        AI2["2. AI Pemeriksa Awal Dokumen (M1-M6+ Forensik)"]
        AI3["3. AI Promosi UMKM (Copywriting FB/IG/TikTok)"]
    end

    App --> AI1
    App --> AI2
    App --> AI3
    Sched --> BMKG["BMKG API (ADM4 + CAP Nowcast + TEWS Gempa)"]
```

### Stack Teknis Produksi:
- **Core Backend & Web:** Laravel 10 (PHP 8.1+), Blade + Bootstrap 5.
- **Database & Cache:** MariaDB 10.11 (`--innodb-buffer-pool-size=128M`), Redis 7.
- **WhatsApp Gateway:** GOWA (`aldinokemal2104/go-whatsapp-web-multidevice`), menggantikan WAHA + n8n (hemat ±450–750 MB RAM, tanpa Chromium/Node.js).
- **Reverse Proxy & SSL:** Traefik v2.10 + Nginx Alpine.
- **Poster Engine:** PHP GD bawaan (`1080×1080` & `1080×1920`, ~5 MB RAM, tanpa Puppeteer/Chromium).
- **Scheduler Otomatis:** `php artisan schedule:work` (cuaca, gempa, SLA OLD, expiry memori AI, sinkron berita & pejabat).

---

## ✨ Fitur Utama

| Modul | Ringkasan Kemampuan | Status |
| :--- | :--- | :--- |
| **Pelayanan & Aduan Publik** | Pengajuan layanan web/WA dengan validasi syarat wajib (*hard-gate*), status `menunggu_kelengkapan`, kode lacak **8-karakter alfanumerik aman**, serta penyimpanan berkas di **disk privat** (`local`). | ✅ Produksi |
| **Operator Layanan Desa (OLD)** | Verifikasi berlapis oleh perangkat desa (`operator_layanan_desa`): OTP WA 6-digit, URL berkas bertanda tangan 30 menit, balasan WA `VALID`/`TOLAK`/`LIHAT`/`BATAL`, eskalasi SLA (`2/24/48 jam`), aturan blokir *override* Kecamatan, dan jalur bantuan warga lansia (`/desa/layanan`). | ✅ Produksi |
| **Pemeriksa Awal Dokumen (AI)** | Penyaringan indikasi pemalsuan dokumen Adminduk (modus M1–M6+), validasi NIK deterministik, sensor PII 16-digit, *anti-prompt-injection*, dengan **API Key terpisah**. | ✅ Produksi |
| **SAPA BESUK AI & Memori Global** | Bot WA responsif (asinkron `afterResponse`), pencarian syarat/status/UMKM/jasa interaktif, info cuaca & gempa BMKG real-time, serta manajemen **Nomor Khusus Terverifikasi & Memori Global Dinamis** (`/kecamatan/settings/bot/trusted-memory`). | ✅ Produksi |
| **Peringatan Dini BMKG (Satu Arah)** | Broadcast otomatis ke grup WA pilihan (auto-picker GOWA `/user/my/groups`): **Cuaca Ekstrem** (CAP 1.2 XML 2-tahap, filter wilayah dinamis) & **Gempa Bumi TEWS** (filter jarak Haversine + Shakemap). Dilengkapi deduplikasi SHA-256, jeda acak 2–4 detik, dan **guard anti-balas di dalam grup**. | ✅ Produksi |
| **Blasting Medsos UMKM (Fase 1)** | Dashboard `/kecamatan/umkm/blasting`, giliran adil 17 desa (*cooldown*), **AI Copywriter UMKM terisolasi** (fallback template lokal), generator poster GD `1:1` (FB/IG) & `9:16` (TikTok/Story), *Smart Link* UTM + OpenGraph (`/go/umkm/{slug}`), dan Paket 1-Klik ke WA Admin Humas. | ✅ Produksi |
| **Sinkronisasi Berita & Pejabat** | Pembaruan otomatis berita kecamatan/desa serta data pejabat Kabupaten Probolinggo melalui scheduler Laravel. | ✅ Produksi |

---

## 🧠 Isolasi 3-Arah API Key AI

Untuk keamanan kuota dan pemisahan tanggung jawab, ketiga modul AI **saling memvalidasi dan menolak** penggunaan API key yang sama:
1. **Bot WhatsApp (`SAPA BESUK AI`)** — diatur di `/kecamatan/settings/bot`.
2. **Pemeriksa Awal Dokumen Adminduk** — diatur di `/kecamatan/settings/pelayanan`.
3. **AI Promosi UMKM** — diatur di `/kecamatan/umkm/blasting`.

Seluruh API key disimpan terenkripsi (`encrypted` cast Laravel) di tabel `app_profiles`.

---

## ⏰ Jadwal Otomatis (Laravel Scheduler)

| Perintah Artisan | Jadwal | Fungsi |
| :--- | :--- | :--- |
| `app:check-earthquake-alerts` | Tiap 10 menit | Cek gempa BMKG TEWS & filter radius Haversine |
| `app:check-weather-alerts` | Tiap 15 menit | Cek peringatan dini cuaca ekstrem BMKG CAP XML |
| `app:process-old-sla` | Tiap 30 menit | Pengingat SLA (2 jam), eskalasi (24 jam), & kedaluwarsa (48 jam) OLD |
| `ai:expire-memories` | Tiap 1 jam | Menonaktifkan memori global AI yang melewati masa berlaku |
| `scrape:desa-news` | Tiap 2 jam | Sinkronisasi berita 17 desa |
| `scrape:kecamatan-news` | Tiap 6 jam | Sinkronisasi berita kecamatan |
| `probolinggo:sync-pejabat` | 2× sehari (01:00 & 13:00) | Pembaruan data pejabat Kabupaten Probolinggo |
| `desa:sync-demografi` | Harian (00:00) | Sinkronisasi demografi desa |

---

## 🚀 Panduan Deployment Produksi (One-Shot Deploy)

### Prasyarat
- Server Linux (Ubuntu/Debian)
- Docker & Docker Compose v2+

### Langkah Instalasi Pertama Kali

1. **Clone Repositori:**
   ```bash
   git clone https://github.com/benchoaz/KecamatanSAEversiProduksi.git
   cd KecamatanSAEversiProduksi
   ```

2. **Siapkan `.env` Produksi:**
   ```bash
   cp app/.env.production.example app/.env
   nano app/.env
   ```
   Pastikan seluruh placeholder `CHANGE_ME_`, `APP_KEY`, `DB_PASSWORD`, `GOWA_BASIC_AUTH`, dan **`GOWA_WEBHOOK_SECRET`** sudah diisi, serta `APP_DEBUG=false`.

3. **Jalankan Skrip Deploy Terpadu:**
   ```bash
   chmod +x scripts/deploy/one-shot-deploy.sh
   ./scripts/deploy/one-shot-deploy.sh
   ```
   Skrip otomatis memvalidasi keamanan `.env`, membangun & menjalankan seluruh kontainer (`gateway`, `app`, `nginx`, `db`, `redis`, `scheduler`, `gowa`), menjalankan migrasi, menyegarkan cache, dan memeriksa *health check*.

4. **Hubungkan WhatsApp (GOWA):**
   - Buka panel GOWA (port `3099` atau lewat reverse proxy internal), tambah *device* & scan QR WhatsApp bot.
   - Atur webhook GOWA ke `http://nginx/api/whatsapp/gowa-webhook` (dengan `WHATSAPP_WEBHOOK_SECRET` yang sama).
   - Masukkan nomor bot sebagai anggota grup target (jadikan admin grup bila grup terkunci hanya admin), lalu muat grup dari `/kecamatan/settings/bot`.

---

## 🔄 Pembaruan (Update) di Server

```bash
git pull origin main
./scripts/deploy/one-shot-deploy.sh
```

---

## 🛡️ Keamanan & Kepatuhan

- **Privasi Berkas Warga:** Lampiran KTP/KK/Akta disimpan di disk privat (`storage/app/private/public_services/{id}`), disajikan hanya melalui rute terautentikasi atau *signed URL* sementara 30 menit untuk OLD.
- **Proteksi Webhook & API:** Verifikasi HMAC-SHA256 (`GOWA_WEBHOOK_SECRET`), deduplikasi ID pesan, *rate limit* (`throttle`), proteksi CSRF, dan *guard* anti-balas grup WhatsApp.
- **Anti-Catut & Audit:** Kode lacak acak 8-karakter, peringatan *risk flag* (>3 NIK/nomor/24 jam), perintah `BATAL {KODE}` bagi pemohon, serta log audit `desa_confirmations`, `ai_command_logs`, dan `wa_broadcast_deliveries`.
- **Hardening Produksi:** `APP_DEBUG=false`, `SESSION_ENCRYPT=true`, serta bebas data seed dummy berita/UMKM/Jasa.

---

**Tim Pengembang BesukSAE — Pemerintah Kecamatan Besuk**  
*Kabupaten Probolinggo, Jawa Timur.*
