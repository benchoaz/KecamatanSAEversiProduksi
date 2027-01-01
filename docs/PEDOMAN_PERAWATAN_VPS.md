# Pedoman Perawatan Harian VPS Produksi (BesukSAE / KecamatanSAE)

Dokumen ini adalah SOP terpusat perawatan otomatis dan manual untuk server produksi BesukSAE / KecamatanSAE.

## 1. Ringkasan Arsitektur Produksi

| Komponen | Nilai |
| :--- | :--- |
| **Host / IP Publik** | `43.173.6.29` |
| **User SSH** | `ubuntu` (autentikasi SSH key `~/.ssh/besuksae_ed25519`) |
| **Direktori Aplikasi** | `/home/ubuntu/kecamatanSAE` |
| **Compose File** | `docker-compose.yml` (unified stack) |
| **Domain Produksi** | `https://kecamatanbesuk.web.id` |
| **Jumlah Container Wajib (12)** | `traefik-gateway`, `kecamatan-nginx`, `kecamatan-app`, `kecamatan-scheduler`, `kecamatan-queue`, `kecamatan-worker-default`, `kecamatan-video-worker`, `kecamatan-forensic`, `gowa-kecamatan`, `kecamatan-redis`, `kecamatan-redis-queue`, `kecamatan-db` |
| **Dual Redis** | `kecamatan-redis` (`allkeys-lru`, cache/session) dan `kecamatan-redis-queue` (`noeviction`, queue `whatsapp`, `default`, `video_render`) |

### Catatan Zona Waktu (Penting)
- **Host OS VPS** berjalan pada zona waktu **`Asia/Shanghai` (CST, UTC+08:00)**.
- **Aplikasi Laravel** menjadwalkan tugas bisnis pada **`Asia/Jakarta` (WIB, UTC+07:00)**.
- Seluruh jadwal di `/etc/cron.d/*` disesuaikan 1 jam lebih awal dari CST agar tepat sesuai jam WIB sepi trafik.

| Jadwal Cron Host (CST +08:00) | Padanan Waktu WIB (+07:00) | Tugas |
| :--- | :--- | :--- |
| `0 2 * * *` | `01:00 WIB` | Backup Database Harian (`backup-db.sh`) |
| `30 3 * * *` | `02:30 WIB` | Backup Media Terenkripsi Restic (`backup-files.sh`) |
| `0 5 * * 0` | `Minggu 04:00 WIB` | Pembersihan Docker Aman Mingguan (`vps-docker-prune.sh 168h`) |
| `0 8,20 * * *` | `07:00 & 19:00 WIB` | Watchdog Kesehatan VPS (`vps-health-watchdog.sh`) |

---

## 2. Matriks Perawatan Otomatis Lengkap

### A. Lapisan Aplikasi — Laravel Scheduler (`kecamatan-scheduler`)
| Frekuensi | Command | Fungsi |
| :--- | :--- | :--- |
| Tiap 5 menit | `app:publish-umkm-blasts` | Publikasi terjadwal promosi UMKM |
| Tiap 10 menit | `app:check-earthquake-alerts` | Monitoring gempa BMKG TEWS |
| Tiap 15 menit | `app:check-weather-alerts`, `app:process-complaint-sla`, `app:process-wa-session-reminders`, `app:cleanup-social-videos --orphan-days=7` | Cuaca BMKG, SLA pengaduan, pengingat sesi WA, hapus video promosi sementara |
| Tiap 30 menit | `app:process-old-sla` | SLA & eskalasi Operator Layanan Desa |
| Tiap 1 jam | `ai:expire-memories`, `app:cleanup-document-audits --days=7` | Kedaluwarsa memori AI & purge berkas audit PII |
| Tiap 2–6 jam | `scrape:desa-news`, `scrape:kecamatan-news`, `probolinggo:sync-pejabat` | Sinkronisasi berita & pejabat |
| 3× sehari (WIB) | `sembako:sync-prices` (`08:45`, `11:30`, `15:15`) | Sinkronisasi harga bahan pokok |
| Harian | `desa:sync-demografi` (`00:00`), `app:prune-whatsapp-data` (`01:30 WIB`), `backup:check-health` (`06:00`), `model:prune` | Demografi desa, retensi UU PDP (90h log WA / 180h AI), dead-man switch backup DB, prune log API/webhook |
| Hari kerja / Mingguan | `app:dispatch-ai-manager-digest` (`morning`, `closing`, `weekly_executive`) | Ringkasan eksekutif AI Asisten Manager |

> **Catatan Backup Spatie Legacy:** Jadwal `backup:run` dan `backup:clean` milik Spatie dinonaktifkan secara default (`SPATIE_BACKUP_SCHEDULE_ENABLED=false`) karena backup utama dikelola penuh oleh skrip host terenkripsi (`backup-db.sh` & `backup-files.sh`). Hal ini mencegah duplikasi dump dan error izin folder `root:root` pada container `www-data`.

### B. Lapisan Host Cron (`/etc/cron.d/`)
1. **`/etc/cron.d/kecamatan-db-backup`**
   - `0 2 * * * root /home/ubuntu/kecamatanSAE/scripts/backup/backup-db.sh >> /var/log/kecamatan-backup.log 2>&1`
   - Fitur: `flock`, user DB read-only (`db.cnf`), `nice/ionice` rendah, uji integritas 3 lapis (`exit code`, `gzip -t`, footer SQL), SHA-256, deteksi anomali susut >50%, upload off-site Restic terenkripsi (GFS), Healthchecks.io dead-man switch, dan pencatatan ke `backup_logs` (+ alert WA bila gagal/peringatan).
2. **`/etc/cron.d/kecamatan-maintenance`**
   - `30 3 * * * root /home/ubuntu/kecamatanSAE/scripts/backup/backup-files.sh >> /var/log/kecamatan-backup.log 2>&1`
     - Backup read-only folder `app/storage/app/public`, `app/storage/app/public_services`, dan `app/storage/app/private/pengaduan` ke Restic terenkripsi dengan **`--tag media --group-by host,tags`** (retensi `7d/4w/6m`, terpisah dari snapshot DB).
   - `0 8,20 * * * root /home/ubuntu/kecamatanSAE/scripts/maintenance/vps-health-watchdog.sh >> /var/log/kecamatan-maintenance.log 2>&1`
     - Memantau SSD, RAM, 12 container wajib, HTTP health (`:8000` & `:8001`), `failed_jobs`, umur backup DB, sertifikat SSL, dan `/var/run/reboot-required`.
     - Mengirim WhatsApp alert ke admin (dengan cooldown 12 jam) **hanya bila ada masalah** via `php artisan system:vps-alert`.
   - `0 5 * * 0 root /home/ubuntu/kecamatanSAE/scripts/maintenance/vps-docker-prune.sh 168h >> /var/log/kecamatan-maintenance.log 2>&1`
     - Membersihkan hanya build cache > 7 hari, dangling images (tanpa `-a`), dan container berhenti > 24 jam.

### C. Lapisan Sistem Operasi, Log & Keamanan
- **Laravel Logs**: `LOG_STACK` default ke `daily` (`app/config/logging.php`) — rotasi harian `laravel-YYYY-MM-DD.log` dengan retensi 14 hari.
- **Host Cron Logs**: `/etc/logrotate.d/kecamatan-maintenance` merotasi `/var/log/kecamatan-backup.log` dan `/var/log/kecamatan-maintenance.log` mingguan (`rotate 8`, `compress`, `copytruncate`).
- **Systemd Journal**: `/etc/systemd/journald.conf.d/limit.conf` membatasi `SystemMaxUse=200M` dan `MaxRetentionSec=30day`.
- **Docker Container Logs**: setiap service di `docker-compose.yml` dibatasi `json-file` (`10m × 3` atau `5m × 3`).
- **OS Timers**: `unattended-upgrades`, `logrotate.timer`, `fstrim.timer`, `e2scrub_all.timer`, `systemd-tmpfiles-clean.timer`, `sysstat`.
- **Pertahanan Jaringan**: `UFW` (22, 80, 443), `Fail2ban` (`sshd`), dan aturan `DOCKER-USER`.

---

## 3. Ambang Batas Peringatan Watchdog

| Indikator | WARNING | CRITICAL |
| :--- | :--- | :--- |
| SSD Root (`/`) | ≥ 80% | ≥ 90% |
| RAM Terpakai | ≥ 85% | ≥ 92% |
| 12 Container Wajib | — | Tidak `running` atau `unhealthy` |
| Web Health (`:8000/api/whatsapp/health`) | — | Bukan HTTP `200` |
| Forensic Health (`:8001/health`) | Bukan HTTP `200` | — |
| `failed_jobs` | `> 0` | — |
| Umur Backup DB Sehat | `> 26` jam / kosong | — |
| Sertifikat SSL | `< 14` hari / `TRAEFIK DEFAULT CERT` | `< 7` hari |
| `/var/run/reboot-required` | Ada (perlu jadwal reboot) | — |

---

## 4. Inventaris Konfigurasi Sensitif Host (Tanpa Nilai Rahasia)

| Path Host VPS | Pemilik & Izin | Kegunaan |
| :--- | :--- | :--- |
| `/home/ubuntu/kecamatanSAE/app/.env` | `ubuntu`, `600` | Environment produksi Laravel |
| `/home/ubuntu/kecamatanSAE/gateway/acme.json` | `ubuntu`, `600` | Sertifikat Let's Encrypt Traefik |
| `/etc/kecamatan-backup/db.cnf` | `root:root`, `600` | Kredensial read-only `backup_ro` MariaDB |
| `/etc/kecamatan-backup/restic-gdrive.env` | `root:root`, `600` | Repository & password enkripsi Restic off-site |
| `/etc/kecamatan-backup/healthcheck.url` | `root:root`, `600` | Endpoint dead-man switch Healthchecks.io |
| `/etc/cron.d/kecamatan-db-backup` | `root:root`, `644` | Jadwal cron backup DB |
| `/etc/cron.d/kecamatan-maintenance` | `root:root`, `644` | Jadwal cron backup media, watchdog, prune |
| `/etc/logrotate.d/kecamatan-maintenance` | `root:root`, `644` | Rotasi log backup & maintenance |
| `/etc/systemd/journald.conf.d/limit.conf` | `root:root`, `644` | Batas ukuran systemd-journald |

---

## 5. Checklist Operasional Manual

### Mingguan (±5 menit)
- [ ] Jalankan pemeriksaan status & keamanan dari mesin admin:
  ```powershell
  python .agents/skills/vps-deploy/scripts/deploy_vps.py --check
  python .agents/skills/vps-deploy/scripts/deploy_vps.py --sec-check
  ```
- [ ] Pastikan `RAM`, `Swap`, dan `SSD` berstatus `AMAN` (< 75%).
- [ ] Periksa tidak ada notifikasi gagal di `/var/log/kecamatan-backup.log` dan `/var/log/kecamatan-maintenance.log`.
- [ ] Tinjau bila ada `failed_jobs > 0` di dashboard atau via `php artisan queue:failed`.

### Bulanan (±15 menit)
- [ ] Lakukan **Uji Restore Drill** (lihat Bagian 6).
- [ ] Cek jumlah & usia snapshot Restic (`restic snapshots --group-by host,tags`).
- [ ] Jika `/var/run/reboot-required` aktif, jadwalkan *maintenance window* singkat (dini hari WIB), jalankan `sudo reboot`, lalu verifikasi `--check` pasca reboot.
- [ ] Audit pengguna admin, hak akses SSH (`authorized_keys`), dan log `Fail2ban` (`sudo fail2ban-client status sshd`).

---

## 6. SOP Uji Restore (Restore Drill) Bulanan

### A. Uji Restore Database (Lokal `.sql.gz`)
Jangan pernah menguji restore langsung di database produksi! Gunakan container sementara atau database uji terpisah:

```bash
# 1. Pilih file terbaru & verifikasi checksum
cd /opt/backups/kecamatan-db
LATEST=$(ls -1t *.sql.gz | head -n 1)
sha256sum -c "${LATEST}.sha256"
gzip -t "$LATEST"

# 2. Uji isi header/footer dan daftar tabel (aman read-only)
zcat "$LATEST" | grep -c '^CREATE TABLE'
zcat "$LATEST" | tail -n 10
```

### B. Uji Restore Media (Restic Off-site)
```bash
sudo bash -c '
  set -a; source /etc/kecamatan-backup/restic-gdrive.env; set +a
  restic snapshots --tag media
  mkdir -p /tmp/restore-media-test
  restic restore latest --tag media --target /tmp/restore-media-test
  ls -lah /tmp/restore-media-test
  rm -rf /tmp/restore-media-test
'
```

---

## 7. Daftar Larangan Keras Operasional

1. **DILARANG** menjalankan `docker volume prune`, `docker system prune -a --volumes`, atau menghapus volume `mariadb_data` / `gowa_data`.
2. **DILARANG** menjalankan `git reset --hard` atau `git clean -fd` di VPS (berisiko menghapus aset/upload warga).
3. **DILARANG** mengubah symlink relatif `app/public/storage` (`../storage/app/public`) menjadi absolute path.
4. **DILARANG** mengubah ownership folder `app/storage/app/public_services/` dari `www-data` (`82:82`).
5. **DILARANG** meng-commit file `.env*`, `*.sql`, `*.sqlite`, `backups/`, `acme.json`, kunci SSH, atau `app/storage/app/pejabat_probolinggokab.json`.
6. **DILARANG** mencetak atau mengirim isi `/etc/kecamatan-backup/*` maupun `app/.env` ke log atau chat.
