# Panduan Deployment BesukSAE / KecamatanSAE (GitHub → VPS)

Dokumen ini berisi prosedur standar deployment dari repositori GitHub ke server VPS produksi terpadu. Untuk perawatan harian otomatis, monitoring, log rotation, dan SOP restore, lihat [docs/PEDOMAN_PERAWATAN_VPS.md](docs/PEDOMAN_PERAWATAN_VPS.md).

## Informasi Server Produksi

| Item | Nilai |
| :--- | :--- |
| **Host / IP Publik** | `43.173.6.29` |
| **User SSH** | `ubuntu` (SSH key `~/.ssh/besuksae_ed25519`) |
| **Direktori Proyek** | `/home/ubuntu/kecamatanSAE` |
| **Branch** | `main` |
| **Compose File** | `docker-compose.yml` (unified stack, 12 container) |
| **Domain Produksi** | `https://kecamatanbesuk.web.id` |

## 1. Pre-Flight, Commit & Push (Local → GitHub)

Periksa perubahan lokal dan **stage hanya file yang relevan** (hindari `git add .` membabi buta):

```powershell
git status
git diff --stat
git add <path-file-yang-relevan>
git commit -m "<type>(<scope>): <pesan singkat yang jelas>"
git push origin main
```

**DILARANG meng-commit:** `.env*`, `backups/`, `*.sql`, `*.sqlite`, `acme.json`, kunci privat (`*.key`), atau perubahan runtime `app/storage/app/pejabat_probolinggokab.json`.

## 2. Deploy ke VPS Menggunakan Helper Script

Gunakan skrip terotomatisasi `deploy_vps.py` (kredensial dibaca dari SSH key atau `.env.vps.local` yang di-gitignore):

```powershell
# Mode cepat (PHP, Blade, Routes, Public, Migrations, Config yang di-bind-mount)
python .agents/skills/vps-deploy/scripts/deploy_vps.py --quick

# Mode update docker-compose.yml / Nginx / Traefik tanpa rebuild
python .agents/skills/vps-deploy/scripts/deploy_vps.py --up

# Mode rebuild image (perubahan Dockerfile, composer.*, atau services/forensic)
python .agents/skills/vps-deploy/scripts/deploy_vps.py --build --services app scheduler queue
```

> Bila perubahan menyentuh kode yang dijalankan queue worker (`app/Jobs`, `app/Services`, `app/Models`, `app/config`), jalankan juga:
> ```bash
> docker compose exec -T app php artisan queue:restart
> ```

## 3. Verifikasi Pasca Deploy

```powershell
# Cek penuh: 12 container, git, endpoint health, RAM, Swap, SSD, Docker disk
python .agents/skills/vps-deploy/scripts/deploy_vps.py --check

# Cek postur keamanan: SSH, Fail2ban, DOCKER-USER, izin .env, backup terbaru
python .agents/skills/vps-deploy/scripts/deploy_vps.py --sec-check

# Cek log terbaru
python .agents/skills/vps-deploy/scripts/deploy_vps.py --logs
```

Pastikan:
- Semua 12 container berstatus `Up` dan tidak `unhealthy`.
- Endpoint `http://127.0.0.1:8000/api/whatsapp/health` dan `http://127.0.0.1:8001/health` mengembalikan HTTP `200`.
- Kapasitas RAM & SSD berstatus `AMAN` (< 75%).

## 4. Catatan Keamanan Produksi

- Jangan pernah menjalankan `git reset --hard` atau `git clean -fd` di VPS.
- Jangan pernah mengubah symlink relatif `app/public/storage` (`../storage/app/public`) atau ownership `app/storage/app/public_services/` (`82:82`).
- Sebelum menjalankan migrasi besar yang berisiko, ambil snapshot DB terlebih dahulu dengan `/home/ubuntu/kecamatanSAE/scripts/backup/backup-db.sh --pre-deploy`.
- Lihat [docs/PEDOMAN_PERAWATAN_VPS.md](docs/PEDOMAN_PERAWATAN_VPS.md) untuk jadwal backup DB/media, watchdog kesehatan, rotasi log, dan uji restore.
