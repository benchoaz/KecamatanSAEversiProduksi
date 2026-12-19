# 🚀 Arsitektur Deployment: BesukSAE (One-Shot Unified Stack)

Mulai versi terbaru (`GOWA`), seluruh layanan berjalan dalam **satu file `docker-compose.yml` terpadu** (tanpa WAHA dan tanpa n8n) sehingga jauh lebih ringan RAM, lebih stabil, dan bebas *deploy parsial*.

---

## 🏗️ Arsitektur Container

```mermaid
flowchart TD
    Internet((Internet HTTPS)) --> T["gateway (Traefik v2.10)\nmem_limit: 96m"]
    T --> N["nginx (Nginx Alpine)\nmem_limit: 64m"]
    N --> A["app (Laravel 10 PHP-FPM)\nmem_limit: 384m"]
    A --> DB[("db (MariaDB 10.11 Low-RAM)\nmem_limit: 256m")]
    A --> R[("redis (Redis 7 Alpine)\nmem_limit: 96m")]
    S["scheduler (schedule:work)\nmem_limit: 128m"] --> A
    G["gowa (Go WhatsApp Native)\nmem_limit: 128m"] <--> |Internal Network| N
```

> **Catatan Efisiensi Memori:** Penggantian WAHA + n8n ke **GOWA (Go Native)** menghemat ±450–750 MB RAM sekaligus menghapus ketergantungan pada file legacy `.env.bot` / `docker-compose.bot.yml`.

---

## 🛠️ Cara Deploy Produksi (Satu Perintah)

1. Salin dan lengkapi konfigurasi lingkungan:
   ```bash
   cp app/.env.production.example app/.env
   nano app/.env
   ```
   Wajib pastikan:
   - `APP_ENV=production` dan `APP_DEBUG=false`
   - `SESSION_ENCRYPT=true`
   - `DB_CONNECTION=mysql` (menghubungkan ke `mariadb:10.11` container `db`)
   - `WHATSAPP_ACTIVE_PROVIDER=gowa`
   - `GOWA_API_URL=http://gowa:3000`
   - `GOWA_BASIC_AUTH` dan **`GOWA_WEBHOOK_SECRET`** terisi kuat (tidak ada nilai `CHANGE_ME_`).

2. Jalankan skrip deployment:
   ```bash
   chmod +x scripts/deploy/one-shot-deploy.sh
   ./scripts/deploy/one-shot-deploy.sh
   ```

---

## 🔌 Konektivitas Internal (Jaringan `kecamatan-network`)

| Arah Komunikasi | Protokol | Endpoint |
| :--- | :--- | :--- |
| **GOWA → Laravel (Pesan Masuk)** | HTTP POST + HMAC-SHA256 | `http://nginx/api/whatsapp/gowa-webhook` |
| **Laravel → GOWA (Kirim Pesan / Grup)** | HTTP REST + Basic Auth | `http://gowa:3000` |
| **Health Check Bot Brain** | HTTP GET | `http://127.0.0.1:8000/api/whatsapp/health` |

---

## 🩺 Pemeriksaan Status & Log

```bash
# Status seluruh layanan
docker compose ps

# Cek daftar jadwal otomatis
docker compose exec app php artisan schedule:list

# Log webhook & bot Laravel
docker compose logs -f --tail=100 app scheduler gowa
```

### Catatan Lingkungan Lokal (WSL)
Untuk pengembangan lokal di luar Docker, scheduler dapat diaktifkan melalui cron WSL (`/etc/cron.d/besuksae-scheduler`):
```cron
* * * * * root cd /mnt/c/BesukSAE/app && php artisan schedule:run >> /var/log/besuksae-scheduler.log 2>&1
```
