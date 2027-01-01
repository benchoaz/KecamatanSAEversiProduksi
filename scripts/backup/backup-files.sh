#!/bin/bash
# ============================================================
# BesukSAE / KecamatanSAE — Hardened Media/Files Backup Script
# Mode Utama   : Restic terenkripsi off-site (--tag media)
# Mode Fallback: rclone sync (hanya bila Restic tidak tersedia)
#
# Usage:
#   ./scripts/backup/backup-files.sh
#
# Catatan keamanan:
#   - Tidak pernah mengubah ownership/izin folder storage/app/public*,
#     private/, ataupun symlink relatif public/storage.
#   - Menggunakan --tag media --group-by host,tags agar forget/prune
#     media tidak pernah menghapus snapshot database.
# ============================================================
set -euo pipefail
umask 077

LOCK_FILE="/var/lock/kecamatan-backup-files.lock"
exec 9>"$LOCK_FILE"
if ! flock -n 9; then
    echo "Backup media lain sedang berjalan (lock aktif: $LOCK_FILE). Lewati."
    exit 0
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
APP_CONTAINER="${APP_CONTAINER:-kecamatan-app}"

RESTIC_ENV="/etc/kecamatan-backup/restic-gdrive.env"
if [ ! -f "$RESTIC_ENV" ] && [ -f "/etc/kecamatan-backup/restic-r2.env" ]; then
    RESTIC_ENV="/etc/kecamatan-backup/restic-r2.env"
fi

NOTES=""

alert_failure() {
    local msg="$1"
    if docker inspect "$APP_CONTAINER" >/dev/null 2>&1; then
        docker exec "$APP_CONTAINER" php artisan system:vps-alert \
            --severity=warning \
            --key=media-backup \
            --title="Backup Media Off-site Gagal" \
            --message="$msg" >/dev/null 2>&1 || true
    fi
}

on_error() {
    local exit_code=$?
    local msg="${NOTES:-Backup media berhenti dengan exit code $exit_code.}"
    echo "[ERROR] $(date '+%Y-%m-%d %H:%M:%S %Z') $msg" >&2
    alert_failure "$msg"
    exit "$exit_code"
}
trap on_error ERR

echo ""
echo "=== BesukSAE Media Files Backup ==="
echo "Waktu  : $(date '+%Y-%m-%d %H:%M:%S %Z')"

# Kumpulkan hanya direktori sumber yang benar-benar ada (read-only traversal)
SOURCES=()
for candidate in \
    "$ROOT_DIR/app/storage/app/public" \
    "$ROOT_DIR/app/storage/app/public_services" \
    "$ROOT_DIR/app/storage/app/private/pengaduan"
do
    if [ -d "$candidate" ]; then
        SOURCES+=("$candidate")
    fi
done

if [ "${#SOURCES[@]}" -eq 0 ]; then
    NOTES="Tidak ada direktori sumber media yang ditemukan di $ROOT_DIR/app/storage/app."
    false
fi

echo "Sumber : ${SOURCES[*]}"

# ── Mode Utama: Restic Terenkripsi ─────────────────────────
if [ -f "$RESTIC_ENV" ] && command -v restic >/dev/null 2>&1; then
    echo "Mode   : Restic terenkripsi off-site (--tag media)"
    if ! (
        set -a
        # shellcheck disable=SC1090
        source "$RESTIC_ENV"
        set +a
        nice -n 19 ionice -c 3 restic backup \
            --quiet \
            --tag media \
            --exclude '*.tmp' \
            --exclude 'livewire-tmp' \
            --exclude 'video_renders' \
            "${SOURCES[@]}"
        nice -n 19 ionice -c 3 restic forget \
            --quiet \
            --tag media \
            --group-by host,tags \
            --keep-daily 7 \
            --keep-weekly 4 \
            --keep-monthly 6 \
            --prune
    ); then
        NOTES="Eksekusi restic backup/forget untuk tag media gagal."
        false
    fi
    echo "[OK] Backup & retensi GFS media terenkripsi Restic berhasil."
    echo ""
    exit 0
fi

# ── Mode Fallback: Rclone (hanya jika Restic tidak tersedia) ─
echo "Mode   : Fallback rclone (Restic env/binary tidak ditemukan)"
if ! command -v rclone >/dev/null 2>&1; then
    NOTES="Restic maupun rclone tidak tersedia di host VPS."
    false
fi

RAW_PATH="gdrive:besuksae-backup/db/"
if docker inspect "$APP_CONTAINER" >/dev/null 2>&1; then
    RAW_PATH=$(docker exec "$APP_CONTAINER" php artisan setting:get backup gdrive_path --default="gdrive:besuksae-backup/db/" 2>/dev/null | tail -n 1 | tr -d '\r' | xargs || echo "gdrive:besuksae-backup/db/")
fi

# Validasi regex ketat agar tidak ada option injection atau path traversal
if [[ ! "$RAW_PATH" =~ ^[a-zA-Z0-9_-]+:[a-zA-Z0-9_./-]*$ ]] || [[ "$RAW_PATH" == -* ]] || [[ "$RAW_PATH" == *".."* ]]; then
    NOTES="Path rclone ditolak oleh validasi keamanan: $RAW_PATH"
    false
fi

REMOTE_PREFIX="${RAW_PATH%%:*}"
BASE_SUBPATH="${RAW_PATH#*:}"
BASE_SUBPATH="${BASE_SUBPATH%/}"
# Pisahkan subdirektori media di sebelah folder DB bila berakhiran /db
if [[ "$BASE_SUBPATH" == */db ]]; then
    MEDIA_BASE="${REMOTE_PREFIX}:${BASE_SUBPATH%/db}/media"
else
    MEDIA_BASE="${REMOTE_PREFIX}:${BASE_SUBPATH:+${BASE_SUBPATH}/}media"
fi

echo "Target : $MEDIA_BASE"

for src in "${SOURCES[@]}"; do
    sub_name="$(basename "$src")"
    if [ "$src" = "$ROOT_DIR/app/storage/app/private/pengaduan" ]; then
        sub_name="pengaduan-private"
    fi
    if ! nice -n 19 ionice -c 3 rclone sync \
        --transfers 2 \
        --checkers 4 \
        --retries 3 \
        --exclude '*.tmp' \
        --exclude 'livewire-tmp/**' \
        --exclude 'video_renders/**' \
        -- "$src" "${MEDIA_BASE}/${sub_name}/"; then
        NOTES="Sinkronisasi rclone gagal untuk folder $sub_name."
        false
    fi
done

echo "[OK] Sinkronisasi fallback rclone media selesai."
echo ""
