# PRD — Pusat Berbagi Data & Integrasi Eksternal (BesukSAE)

| | |
|---|---|
| **Versi** | 1.0 |
| **Tanggal** | 2026-12-27 |
| **Proyek** | BesukSAE / KecamatanSAE (Laravel 13, PHP 8.3, Sanctum 4, Bootstrap 5, MariaDB, Redis) |
| **Status** | Siap Review & Implementasi |
| **Referensi Analisa** | Audit Kode BesukSAE, SPBE (Perpres 95/2018), Satu Data Indonesia (Perpres 39/2019), Permenkominfo 1/2023, UU PDP (UU 27/2022), Stripe/GitHub API Key UX, OpenAPI 3.1 (Scramble + Scalar) |

---

## 1. Ringkasan Produk & Tujuan

### 1.1 Latar Belakang Masalah
Saat ini, fitur berbagi data BesukSAE berada di halaman `kecamatan/settings/api-tokens` dengan beberapa keterbatasan utama:
1. **Keamanan & Konsistensi**: Kolom `plain_token` disimpan dalam bentuk *plaintext* di database (`ApiTokenController.php`), bertentangan dengan keterangan di UI bahwa token di-hash SHA-256. Selain itu, pengecekan `abilities` belum diterapkan di route `routes/api.php`, dan token tanpa pilihan izin otomatis menjadi **Full Access**.
2. **Cakupan Data Terbatas**: Endpoint eksternal yang tersedia baru melayani kebutuhan sempit Bot WhatsApp (`umkm/search`, `jasa/search`, `faq/search`, `config`), belum membuka akses terstruktur untuk Berita, Pengumuman, Daftar Layanan/SOP, Loker, Profil Desa, maupun Statistik Agregat Kecamatan.
3. **Sulit Dipahami Pengguna Non-Teknis**: Istilah teknis (*Abilities*, *Bearer Token*, *Environment Variable `DASHBOARD_API_TOKEN`*) menyulitkan admin kecamatan dan pengelola website desa. Belum ada katalog data yang jelas, dokumentasi interaktif, ataupun cara berbagi *no-code* (seperti Embed Widget).
4. **Hanya Mendukung *Pull* (Belum Ada *Push*)**: Aplikasi eksternal belum bisa menerima notifikasi otomatis (Webhook) saat ada berita baru, pengumuman, atau UMKM terverifikasi.

### 1.2 Solusi yang Dibangun
Mengubah halaman **Manajemen API Token** menjadi **Pusat Berbagi Data & Integrasi** yang:
- Menyediakan **3 kanal berbagi data** sesuai profil penerima: (1) **Open Data Publik & Embed Widget** untuk Website Desa/Publik, (2) **Partner REST API v1** berstandar SPBE/SDI untuk Portal Kabupaten/Bot/Aplikasi Mitra, dan (3) **Outbound Webhook** bertanda tangan HMAC-SHA256 untuk sinkronisasi *real-time*.
- Menerapkan standar keamanan token modern (**Prefixed Key `bsk_live_...`**, *show-once*, hanya simpan hash SHA-256, *preset* peran, dan *one-click rotation*).
- Menyajikan dokumentasi API interaktif otomatis (**Dedoc Scramble + Scalar**) serta antarmuka **anti-slop** yang selaras dengan tema putih-slate Kecamatan Besuk.

### 1.3 Tujuan Terukur (KPI)
- **0 token *plaintext*** tersimpan di database (100% hash SHA-256 + prefix identifikasi).
- **100% endpoint partner** menegakkan pemeriksaan `ability`/scope di middleware dan *rate limit*.
- **Waktu integrasi mitra < 15 menit** menggunakan dokumentasi interaktif (`/docs/api`) atau **< 2 menit** untuk Website Desa menggunakan Embed Widget.
- **0 kebocoran PII** (NIK, nomor HP utuh, alamat detail warga) pada seluruh endpoint publik dan statistik agregat.
- **0 *breaking change*** pada integrasi Bot WhatsApp GOWA / n8n yang sudah aktif di produksi.
- **0 container baru** di VPS (seluruh fitur berjalan ringan di dalam stack Laravel + Redis + MariaDB yang sudah ada).

### 1.4 Non-Goals (Di Luar Ruang Lingkup v1)
- OAuth 2.0 Authorization Server penuh (PKCE/Authorization Code Flow) — cukup menggunakan Scoped Prefixed API Key untuk integrasi *server-to-server*.
- GraphQL API — standar SPBE/SDI mewajibkan RESTful JSON.
- Sinkronisasi dua arah penuh ke database internal aplikasi pihak ketiga yang tidak memiliki API terbuka.

---

## 2. Persona Pengguna & Kebutuhan

| Persona | Tingkat Teknis | Kebutuhan Utama | Kanal yang Dipakai |
| :--- | :--- | :--- | :--- |
| **Super Admin / Operator Kecamatan** | Non-Teknis / Menengah | Mengontrol data apa yang dibagikan, membuat/mencabut akses aplikasi mitra dengan bahasa mudah, dan memantau siapa yang mengakses data. | UI **Pusat Berbagi Data & Integrasi** (4 tab). |
| **Admin Website Desa / Media Lokal** | Non-Teknis | Menampilkan berita kecamatan, daftar layanan, atau katalog UMKM di website desa tanpa perlu coding API. | **Open Feed (JSON/RSS)** & **Widget Embed (`<iframe>`)**. |
| **Developer Portal Kabupaten / SPLP / Satu Data** | Teknis | Menarik data statistik agregat, berita, dan katalog layanan dengan skema JSON konsisten + dokumentasi OpenAPI 3.1. | **Partner REST API v1** + **Dokumentasi Scalar (`/docs/api`)**. |
| **Integrator Bot WA / n8n / Aplikasi Mitra** | Teknis | Menerima notifikasi *real-time* saat ada data baru atau perubahan status tanpa melakukan *polling* berulang. | **Outbound Webhook (HMAC-SHA256)** + **Partner REST API v1**. |

---

## 3. Arsitektur Sistem

```mermaid
flowchart LR
    Data["Data BesukSAE\n(Berita, Layanan, UMKM, Loker, Desa, Statistik)"] --> Resource["Laravel API Resources\n& Filter Privasi (UU PDP)"]

    Resource --> Ch1["Kanal 1: Open Data Publik\n/api/v1/open/* + /embed/*\n(Tanpa Token, Cache Redis)"]
    Resource --> Ch2["Kanal 2: Partner REST API\n/api/v1/partner/*\n(Prefixed Bearer Token + Scope)"]
    Data --> Event["Domain Events\n(BeritaPublished, UmkmVerified, dll.)"] --> Ch3["Kanal 3: Outbound Webhook\n(Queue + HMAC-SHA256 + Retry)"]

    Ch1 --> Desa["Website Desa / Publik"]
    Ch2 --> Kab["Portal Kabupaten / SPLP / Bot"]
    Ch3 --> Mitra["Aplikasi Eksternal (Realtime)"]

    Ch2 --> Log["Audit Log Ringan\n(api_access_logs, retensi 30 hari)"]
```

### Kompatibilitas Backward (Wajib)
- Seluruh route eksisting di `routes/api.php` (`/api/v1/external/*`, `/api/whatsapp/*`, `/api/inbox/whatsapp`, `/api/reply/*`) **tetap dipertahankan** agar Bot WA/GOWA/n8n tidak terganggu.
- Token eksisting di database tetap valid melalui kolom `token` (hash SHA-256). Kolom `plain_token` akan dikosongkan dan dihapus lewat migrasi yang aman.

---

## 4. Spesifikasi Fungsional

### 4.1 Modul A — Katalog Data Publik & Embed Widget
Menyediakan akses *read-only* tanpa autentikasi untuk informasi yang memang bersifat publik, dilengkapi cache Redis (TTL 5 menit) dan rate limit IP (`60 req/menit`).

**Endpoint Open Data (`/api/v1/open/*`):**
1. `GET /api/v1/open/berita` — Berita & pengumuman terpublikasi (paginasi, filter `?category=`, `?q=`, `?limit=`).
2. `GET /api/v1/open/berita/{slug}` — Detail berita publik.
3. `GET /api/v1/open/layanan` — Katalog `MasterLayanan` aktif beserta persyaratan (`ServiceRequirement`), estimasi waktu, dan biaya.
4. `GET /api/v1/open/umkm` — Direktori UMKM & Jasa terverifikasi (`is_active=true`, `is_verified=true`, `is_flagged=false`), kontak WA ter-masking + tautan resmi.
5. `GET /api/v1/open/loker` — Lowongan kerja aktif & terverifikasi.
6. `GET /api/v1/open/desa` — Daftar profil desa di wilayah kecamatan (nama, kode wilayah, alamat kantor — tanpa data pribadi perangkat).
7. `GET /api/v1/open/faq` — Daftar FAQ pelayanan aktif.
8. `GET /api/v1/open/rss/berita` — Feed RSS/Atom standar untuk agregator berita & website desa.

**Widget Embed Tanpa Coding (`/embed/*`):**
- `GET /embed/berita?limit=5&theme=light`
- `GET /embed/layanan?limit=8&theme=light`
- `GET /embed/umkm?limit=6&theme=light`
- Mengirim header `X-Frame-Options` yang dihapus khusus untuk route `/embed/*` (diganti `Content-Security-Policy: frame-ancestors *`) agar bisa disematkan di Website Desa dengan 1 baris `<iframe>`.

### 4.2 Modul B — Partner REST API v1 (`/api/v1/partner/*`)
Memerlukan autentikasi `Authorization: Bearer bsk_live_...` (atau fallback `X-API-TOKEN`) dan pengecekan `ability` wajib di setiap route.

**Standar Format Respons JSON (SPBE / SDI Ready):**
```json
{
  "success": true,
  "meta": {
    "source": "BesukSAE - Kecamatan Besuk",
    "version": "1.0",
    "timestamp": "2026-12-27T15:40:00+07:00",
    "pagination": {
      "current_page": 1,
      "per_page": 15,
      "total": 42,
      "last_page": 3
    }
  },
  "data": [ ... ]
}
```
Format error seragam (RFC 7807 ringan):
```json
{
  "success": false,
  "error": {
    "code": "FORBIDDEN_SCOPE",
    "message": "Kunci akses ini tidak memiliki izin 'stats:read'."
  }
}
```

**Endpoint Partner & Scope Wajib:**
| Endpoint | Method | Scope Wajib | Deskripsi & Aturan Privasi |
| :--- | :--- | :--- | :--- |
| `/api/v1/partner/statistik/pelayanan` | `GET` | `stats:read` | Rekap jumlah pelayanan per jenis layanan, per desa, dan per bulan. **Hanya angka agregat (nol PII).** |
| `/api/v1/partner/statistik/pengaduan` | `GET` | `stats:read` | Rekap pengaduan (masuk, diproses, selesai, rata-rata waktu respons). **Nol PII.** |
| `/api/v1/partner/statistik/umkm` | `GET` | `stats:read` | Rekap jumlah UMKM/Jasa/Loker terverifikasi per desa & kategori. |
| `/api/v1/partner/pengaduan` | `GET` | `complaint:read` | Daftar tiket pengaduan ter-anonimisasi (kode tiket, kategori, status, tanggal, desa — tanpa NIK/HP mentah kecuali scope khusus). |
| `/api/v1/partner/pengaduan` | `POST` | `complaint:write` | Pembuatan tiket pengaduan dari kanal mitra resmi (mis. Bot WA / Portal Kabupaten). |
| `/api/v1/partner/umkm` | `GET` / `POST` | `umkm:read` / `umkm:write` | Sinkronisasi data UMKM untuk aplikasi mitra resmi. |

### 4.3 Modul C — Manajemen Kunci Akses (API Key) & Preset Peran
1. **Format Kunci Prefixed**: `bsk_live_` + 48 karakter acak kriptografis (`bin2hex(random_bytes(24))`).
2. **Penyimpanan Aman**:
   - Simpan `token` = `hash('sha256', $plainToken)`.
   - Simpan `token_prefix` (contoh: `bsk_live_a4f9`) dan `token_last4` (contoh: `9c2e`) untuk identifikasi di UI (`bsk_live_a4f9••••9c2e`).
   - **Hapus kolom `plain_token`** sepenuhnya.
3. **Tampil Sekali (*Show-Once*)**:
   - Saat token dibuat atau dirotasi, tampilkan token utuh **satu kali saja** di dalam modal dengan tombol **Salin** dan checkbox konfirmasi *"Saya sudah menyalin dan menyimpan kunci ini"* sebelum modal ditutup.
4. **Preset Peran Ramah Pengguna** (saat membuat kunci baru):
   - **Portal Kabupaten / Satu Data**: `stats:read`, `berita:read`, `layanan:read`, `umkm:read`
   - **Website Desa**: `berita:read`, `layanan:read`, `umkm:read`, `loker:read`
   - **Bot WhatsApp / Automasi n8n**: `faq:read`, `umkm:read`, `loker:read`, `complaint:read`, `complaint:write`, `owner:verify`, `owner:toggle`
   - **Kustom**: Pilih izin satu per satu (wajib minimal 1 izin; opsi *Full Access* kosong dihapus).
5. **Rotasi Kunci Tanpa Downtime (*One-Click Rotate*)**:
   - Admin dapat klik **Putar Kunci (Rotate)** pada token aktif. Sistem membuat token baru dengan izin yang sama dan memberi masa tenggang (*grace period*) 24 jam pada token lama sebelum otomatis kedaluwarsa.
6. **Batas Rate Limit per Token**: Field opsional `rate_limit_per_minute` (default `60`).

### 4.4 Modul D — Outbound Webhook (Kirim Otomatis)
Memungkinkan BesukSAE mengirim notifikasi HTTP `POST` ke URL aplikasi eksternal saat terjadi event penting, menggunakan `spatie/laravel-webhook-server` (berjalan di Redis queue).

**Daftar Event yang Didukung (v1):**
- `berita.published` — Berita atau pengumuman baru dipublikasikan.
- `umkm.verified` — Data UMKM/Jasa baru diverifikasi admin.
- `loker.published` — Lowongan kerja baru terverifikasi.
- `pengaduan.created` — Pengaduan masyarakat baru masuk *(thin payload: hanya `ticket_code`, `category`, `desa_id`, `status`, `created_at` — tanpa PII)*.
- `pengaduan.status_changed` — Status tiket pengaduan diperbarui.

**Standar Keamanan & Keandalan Webhook:**
- **Signature Header**: `X-BesukSAE-Signature` berisi `hash_hmac('sha256', $rawBody, $endpointSecret)`.
- **Event & Idempotency Headers**: `X-BesukSAE-Event` dan `X-BesukSAE-Delivery-ID` (UUID unik).
- **Proteksi SSRF (Wajib)**: Tolak URL tujuan yang mengarah ke IP privat/loopback (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.0.0/16`, `localhost`) dan wajib `https://` di lingkungan produksi.
- **Retry & Timeout**: Timeout 5 detik, maksimal 3 kali percobaan ulang dengan *exponential backoff* (10 dtk, 60 dtk, 300 dtk).
- **Tombol "Kirim Tes"**: Admin dapat mengirim payload contoh (`event: webhook.ping`) langsung dari UI untuk memastikan endpoint mitra merespons `200 OK`.

### 4.5 Modul E — Dokumentasi Interaktif & Audit Log
1. **Dokumentasi OpenAPI 3.1 Otomatis**:
   - Pasang `dedoc/scramble` (auto-generate spec OpenAPI dari kode Laravel 13) + `scalar/laravel` (antarmuka modern di `/docs/api`).
   - Dikelompokkan rapi per tag: *Open Data (Publik)*, *Partner API (Statistik & Layanan)*, *Bot & Integrasi*, *Webhook*.
   - Dilengkapi fitur *"Try It"* langsung di browser dan generator kode otomatis (cURL, PHP, JavaScript, Python).
2. **Riwayat Akses API (`api_access_logs`)**:
   - Mencatat setiap permintaan ke `/api/v1/partner/*`: `api_token_id`, `method`, `endpoint`, `status_code`, `ip_address`, `duration_ms`, `created_at`.
   - Pembersihan otomatis (*pruning*) data lebih dari 30 hari via Laravel Scheduler (`model:prune`) agar ukuran database tetap kecil.

---

## 5. Rancangan Skema Database

### 5.1 Perubahan Tabel `api_tokens` (Migrasi Alter)
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `token_prefix` | `string(20)`, nullable | Menyimpan prefix untuk tampilan UI (mis. `bsk_live_a4f9`). |
| `token_last4` | `string(4)`, nullable | 4 karakter terakhir kunci untuk verifikasi visual. |
| `description` | `string(255)`, nullable | Catatan peruntukan (mis. *"Untuk sinkronisasi Portal Probolinggo"*). |
| `rate_limit_per_minute` | `unsignedSmallInteger`, default `60` | Batas request per menit khusus token ini. |
| `rotated_from_id` | `foreignId`, nullable | Referensi ke ID token lama jika hasil rotasi. |
| `plain_token` | **DROP COLUMN** | Dihapus permanen demi keamanan. |

### 5.2 Tabel Baru `webhook_endpoints`
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `bigIncrements` | Primary key. |
| `user_id` | `foreignId` | Pembuat konfigurasi. |
| `name` | `string(120)` | Nama aplikasi penerima (mis. *"Website Desa Besuk Kidul"*). |
| `url` | `string(500)` | URL tujuan (`https://...`). |
| `secret` | `text` (encrypted cast) | Signing secret HMAC-SHA256 (`whsec_...`). |
| `events` | `json` | Daftar event yang disubscribe (mis. `["berita.published"]`). |
| `is_active` | `boolean`, default `true` | Status aktif/nonaktif. |
| `last_triggered_at` | `timestamp`, nullable | Waktu pengiriman terakhir. |
| `last_status_code` | `unsignedSmallInteger`, nullable | HTTP status terakhir (`200`, `500`, dll.). |
| `failure_count` | `unsignedSmallInteger`, default `0` | Penghitung gagal beruntun (auto-pause jika ≥ 10). |
| `timestamps` | `timestamps` | `created_at`, `updated_at`. |

### 5.3 Tabel Baru `webhook_deliveries`
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `uuid` (primary) | Sekaligus menjadi `X-BesukSAE-Delivery-ID`. |
| `webhook_endpoint_id` | `foreignId` (cascade) | Relasi ke endpoint. |
| `event` | `string(80)` | Nama event (mis. `berita.published`). |
| `status_code` | `unsignedSmallInteger`, nullable | HTTP status respons mitra. |
| `duration_ms` | `unsignedInteger`, nullable | Latensi pengiriman. |
| `response_excerpt` | `string(500)`, nullable | Potongan respons error/sukses (maks 500 char). |
| `attempt` | `unsignedTinyInteger`, default `1` | Percobaan ke-n. |
| `created_at` | `timestamp` | Di-prune otomatis setelah 14 hari. |

### 5.4 Tabel Baru `api_access_logs`
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `bigIncrements` | Primary key. |
| `api_token_id` | `foreignId`, nullable | Relasi ke `api_tokens`. |
| `method` | `string(10)` | `GET`, `POST`, dst. |
| `endpoint` | `string(255)` | Path endpoint yang diakses. |
| `status_code` | `unsignedSmallInteger` | `200`, `401`, `403`, `429`, `500`. |
| `ip_address` | `string(45)` | IP pemanggil. |
| `duration_ms` | `unsignedInteger` | Waktu eksekusi (ms). |
| `created_at` | `timestamp` | Indeks `(api_token_id, created_at)`; auto-prune 30 hari. |

---

## 6. Spesifikasi UI/UX (Anti-Slop & Ramah Pengguna)

### 6.1 Design Brief (Selaras `layouts/kecamatan.blade.php`)
- **Arah Estetika**: *Warm Civic Minimal / Utilitarian Crisp* — bersih, formal-modern, mudah dipindai, tanpa dekorasi berlebihan.
- **Palet Token CSS**:
  - Background utama: `#ffffff` | Surface sekunder: `#f8fafc`
  - Teks utama: `#0f172a` | Teks sekunder: `#475569` | Border: `1px solid #e2e8f0`
  - Aksen tunggal: `#1d4ed8` (hover `#1e40af`, soft tint `#eff6ff`)
  - Status badge (border tipis + latar pastel, tanpa blok warna pekat): Aktif (`#15803d` / `#f0fdf4`), Peringatan (`#b45309` / `#fffbeb`), Dicabut/Gagal (`#b91c1c` / `#fef2f2`).
- **Larangan Keras (Anti-Slop)**:
  - Tidak ada emoji (`⚠️`, `🔑`, `🚀`) sebagai ikon UI — gunakan ikon FontAwesome konsisten dengan ukuran seragam.
  - Tidak ada gradien latar pada banner/kartu/tombol.
  - Tidak ada header tabel hitam pekat (`table-dark`) — gunakan latar `#f8fafc` dengan teks uppercase `11px` `#475569` dan border bawah `1px solid #e2e8f0`.
  - Wajib `font-variant-numeric: tabular-nums` pada angka kuota, latensi, kode status, dan tanggal.
  - Wajib font monospace untuk prefix kunci, URL endpoint, dan potongan kode.

### 6.2 Struktur Halaman: `Pusat Berbagi Data & Integrasi`
URL tetap kompatibel (`/kecamatan/settings/api-tokens` + alias `/kecamatan/settings/integrations`), terdiri dari:
- **Header Ringkas**: Judul *"Pusat Berbagi Data & Integrasi"*, deskripsi 1 kalimat yang lugas, dan 1 tombol sekunder **Buka Dokumentasi API (`/docs/api`)**.
- **Strip Metrik Ringkas (3 angka sejajar, border 1px)**: Kunci Aktif | Webhook Aktif | Permintaan 24 Jam Terakhir.
- **Navigasi 4 Tab Garis Bawah**:
  1. **Katalog Data**: Daftar 6–7 modul data dalam format baris bersih. Tiap baris menampilkan: Nama Modul, Label Akses (*Publik* / *Butuh Kunci*), Deskripsi singkat, tombol **Preview JSON**, dan tombol **Salin Tautan / Kode Embed**.
  2. **Kunci Akses (API Key)**: Tabel daftar aplikasi mitra (Nama & Peruntukan, Kunci Terpotong `bsk_live_a4f9••••9c2e`, Izin Akses, Terakhir Dipakai, Status, Aksi: *Rotate*, *Cabut*, *Hapus*). Form pembuatan menggunakan **pilihan kartu Preset Peran** sehingga admin tidak perlu menghafal nama scope.
  3. **Kirim Otomatis (Webhook)**: Daftar URL mitra, daftar event yang diikuti, status pengiriman terakhir (`200 OK` / `Gagal`), tombol **Kirim Tes**, **Lihat Riwayat**, **Edit**, dan toggle **Aktif/Jeda**.
  4. **Riwayat Akses**: Filter berdasarkan aplikasi & status HTTP, menampilkan tabel log permintaan 30 hari terakhir beserta panduan ringkas 3 langkah untuk tim IT mitra.
- **Kelengkapan State**: Setiap tab memiliki *empty state* yang informatif (tanpa ilustrasi generik) dan *error/loading state* yang jelas saat tes webhook atau preview JSON dijalankan.

---

## 7. Keamanan, Privasi & Dampak Infrastruktur

| Aspek | Kebijakan Wajib |
| :--- | :--- |
| **Perlindungan Data Pribadi (UU PDP)** | Seluruh endpoint publik dan statistik melewati Laravel API Resource yang secara eksplisit *allow-list* kolom aman. Kolom `nik`, `no_kk`, `phone` mentah, `email` pribadi, dan lampiran KTP tidak pernah keluar tanpa otorisasi khusus. |
| **Keamanan Kunci API** | Hash SHA-256 + `hash_equals` (*timing-attack safe*). Token baru wajib punya minimal 1 scope. |
| **Keamanan Webhook** | Validasi DNS & blokir IP privat (anti-SSRF), wajib HTTPS di production, tanda tangan HMAC-SHA256, dan *auto-pause* jika endpoint gagal 10 kali berturut-turut agar tidak membebani antrean VPS. |
| **Kinerja & RAM VPS (3.6 GiB)** | Tidak ada container baru. Endpoint Open Data di-cache di Redis (5 menit). Log akses & webhook di-prune otomatis via Scheduler. Dokumentasi Scalar dimuat sebagai aset statis ringan tanpa proses Node.js berjalan di latar belakang. |

---

## 8. Rencana Implementasi Bertahap & Kriteria Penerimaan

### Fase 1 — Pengamanan Token & Perombakan UI (Estimasi: 1–2 hari kerja)
- Migrasi `api_tokens` (tambah `token_prefix`, `token_last4`, `description`, `rate_limit_per_minute`, `rotated_from_id`; hapus `plain_token`).
- Perbarui `ApiToken`, `ApiTokenController`, dan `ApiTokenMiddleware` (format `bsk_live_...`, wajib minimal 1 scope, fitur *Rotate*, penegakan `api.token:<ability>` pada route).
- Bangun ulang UI halaman `kecamatan/settings/api-tokens` menjadi **Pusat Berbagi Data & Integrasi** (desain anti-slop, tab Katalog Data + Kunci Akses + modal *show-once* + Preset Peran).

**Kriteria Penerimaan Fase 1:**
- [ ] Membuat token baru menghasilkan kunci berawalan `bsk_live_`, tampil penuh sekali di modal, dan tidak tersimpan sebagai *plaintext* di tabel `api_tokens`.
- [ ] Request ke endpoint dengan token yang tidak memiliki scope terkait mengembalikan `403 Forbidden`.
- [ ] Fitur *Rotate* menghasilkan kunci baru dan kunci lama tetap aktif selama 24 jam.
- [ ] Bot WhatsApp GOWA / n8n eksisting tetap berjalan normal tanpa error.
- [ ] Tampilan responsif di desktop (`1280px+`) dan mobile (`375px`) tanpa gradien klise, emoji, atau *horizontal overflow*.

### Fase 2 — Endpoint Open Data, Partner API v1, Embed Widget & Dokumentasi Interaktif (Estimasi: 2–3 hari kerja)
- Implementasi Controller & Laravel API Resources untuk `/api/v1/open/*` (Berita, Layanan, UMKM, Loker, Desa, FAQ, RSS) dan `/api/v1/partner/*` (Statistik Agregat & Pengaduan).
- Implementasi route `/embed/berita`, `/embed/layanan`, `/embed/umkm` + generator kode `<iframe>` di Tab Katalog Data.
- Pasang & konfigurasi `dedoc/scramble` + `scalar/laravel` di `/docs/api`.

**Kriteria Penerimaan Fase 2:**
- [ ] Seluruh endpoint `/api/v1/open/*` dapat diakses tanpa token, berformat JSON seragam, dan ter-cache di Redis.
- [ ] Tidak ada field PII (NIK/nomor HP mentah) dalam respons endpoint publik maupun statistik.
- [ ] Kode `<iframe>` dari tab Katalog Data berhasil menampilkan daftar berita/layanan/UMKM saat disematkan di halaman HTML eksternal.
- [ ] Halaman `/docs/api` menampilkan spesifikasi OpenAPI 3.1 lengkap dan tombol *"Try It"* berfungsi.

### Fase 3 — Outbound Webhook & Audit Log Akses (Estimasi: 2 hari kerja)
- Pasang `spatie/laravel-webhook-server`, migrasi `webhook_endpoints`, `webhook_deliveries`, dan `api_access_logs`.
- Hubungkan event model (`Berita`, `UmkmLocal`, `Loker`, `PublicService`) ke dispatcher webhook asinkron dengan proteksi anti-SSRF.
- Aktifkan tab **Kirim Otomatis (Webhook)** (termasuk tombol *Kirim Tes*) dan tab **Riwayat Akses** beserta jadwal *auto-pruning* harian.

**Kriteria Penerimaan Fase 3:**
- [ ] Mempublikasikan berita baru memicu pengiriman HTTP POST ber-header `X-BesukSAE-Signature` valid dalam < 10 detik melalui queue.
- [ ] URL lokal/privat (`http://127.0.0.1`, `http://192.168.1.1`) ditolak oleh validasi form & dispatcher.
- [ ] Tombol *Kirim Tes* mencatat hasil di `webhook_deliveries` dan menampilkan kode status aktual di UI.
- [ ] Permintaan ke `/api/v1/partner/*` tercatat di tab **Riwayat Akses** dan data > 30 hari otomatis terhapus oleh scheduler.
