#!/bin/bash
# ============================================================
# BesukSAE / SILAP — Hardened Database Backup Script (Fase 1)
# Features:
#   - flock anti-overlap lock
#   - Least-privilege /etc/kecamatan-backup/db.cnf (backup_ro) support
#   - nice -n 19 ionice -c 3 (low impact on live traffic)
#   - 3-layer integrity verification (exit code, gzip -t, SQL footer marker)
#   - SHA-256 checksum & >50% size shrink anomaly detection
#   - Strict rclone path regex validation + `--` separator
#   - External dead-man's switch ping (Healthchecks.io via /etc/kecamatan-backup/healthcheck.url)
#   - Automatic reporting to Laravel `backup:record` (+ WA Admin alert on fail/warning)
#
# Usage:
#   ./scripts/backup/backup-db.sh                 → backup harian
#   ./scripts/backup/backup-db.sh --offsite       → backup + upload off-site
#   ./scripts/backup/backup-db.sh --pre-deploy    → snapshot sebelum migrasi
#   ./scripts/backup/backup-db.sh --manual        → backup manual
#   ./scripts/backup/backup-db.sh --allow-shrink  → izinkan penyusutan >50% tanpa warning
# ============================================================
set -euo pipefail
umask 077

# ── Lock Anti-Overlap ──────────────────────────────────────
LOCK_FILE="/var/lock/kecamatan-backup-db.lock"
exec 9>"$LOCK_FILE"
if ! flock -n 9; then
    echo "Backup DB lain sedang berjalan (lock aktif: $LOCK_FILE). Lewati."
    exit 0
fi

# ── Konfigurasi & Timer ────────────────────────────────────
START_MS=$(date +%s%3N 2>/dev/null || echo $(( $(date +%s) * 1000 )))
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"

read_env_var() {
    local file="$1"
    local key="$2"
    [ -f "$file" ] || return 0
    local line
    line="$(grep -E "^${key}=" "$file" | tail -n 1 || true)"
    [ -n "$line" ] || return 0
    local val="${line#*=}"
    val="${val%$'\r'}"
    if [[ "$val" == \"*\" && "$val" == *\" ]]; then
        val="${val:1:${#val}-2}"
    elif [[ "$val" == \'*\' && "$val" == *\' ]]; then
        val="${val:1:${#val}-2}"
    fi
    printf '%s' "$val"
}

BACKUP_CNF="/etc/kecamatan-backup/db.cnf"
RESTIC_ENV="/etc/kecamatan-backup/restic-gdrive.env"
if [ ! -f "$RESTIC_ENV" ] && [ -f "/etc/kecamatan-backup/restic-r2.env" ]; then
    RESTIC_ENV="/etc/kecamatan-backup/restic-r2.env"
fi
HEALTHCHECK_FILE="/etc/kecamatan-backup/healthcheck.url"
HEALTHCHECK_URL="${HEALTHCHECK_PING_URL:-}"
if [ -z "$HEALTHCHECK_URL" ] && [ -f "$HEALTHCHECK_FILE" ]; then
    HEALTHCHECK_URL="$(tr -d '\r\n[:space:]' < "$HEALTHCHECK_FILE" || true)"
fi
if [ -n "$HEALTHCHECK_URL" ] && [[ "$HEALTHCHECK_URL" != https://* ]]; then
    HEALTHCHECK_URL=""
fi

ping_healthcheck() {
    local suffix="${1:-}"
    local body="${2:-}"
    [ -n "$HEALTHCHECK_URL" ] || return 0
    if [ -n "$body" ]; then
        curl -fsS -m 10 --retry 3 --data-raw "$body" "${HEALTHCHECK_URL%/}${suffix}" >/dev/null 2>&1 || true
    else
        curl -fsS -m 10 --retry 3 "${HEALTHCHECK_URL%/}${suffix}" >/dev/null 2>&1 || true
    fi
}

ENV_FILE=""
if [ -f "$ROOT_DIR/app/.env" ]; then
    ENV_FILE="$ROOT_DIR/app/.env"
elif [ -f "$ROOT_DIR/.env" ]; then
    ENV_FILE="$ROOT_DIR/.env"
fi

DB_CONTAINER="${DB_CONTAINER:-kecamatan-db}"
APP_CONTAINER="${APP_CONTAINER:-kecamatan-app}"
BACKUP_DIR="${BACKUP_DIR:-/opt/backups/kecamatan-db}"
TIMESTAMP=$(date +%Y%m%d_%H%M%S)

# Prioritaskan kredensial read-only /etc/kecamatan-backup/db.cnf jika tersedia
if [ -f "$BACKUP_CNF" ]; then
    DB_NAME="${DB_DATABASE:-$(read_env_var "$BACKUP_CNF" database)}"
    DB_USER="${DB_USERNAME:-$(read_env_var "$BACKUP_CNF" user)}"
    DB_PASS="${DB_PASSWORD:-$(read_env_var "$BACKUP_CNF" password)}"
else
    DB_NAME="${DB_DATABASE:-$(read_env_var "$ENV_FILE" DB_DATABASE)}"
    DB_USER="${DB_USERNAME:-$(read_env_var "$ENV_FILE" DB_USERNAME)}"
    DB_PASS="${DB_PASSWORD:-$(read_env_var "$ENV_FILE" DB_PASSWORD)}"
fi

DB_NAME="${DB_NAME:-dashboard_kecamatan}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-}"

# Argumen CLI
TAG="daily"
TRIGGER_TYPE="daily"
OFFSITE=false
ALLOW_SHRINK=false
for arg in "$@"; do
    case $arg in
        --pre-deploy)   TAG="pre-deploy"; TRIGGER_TYPE="pre_deploy" ;;
        --offsite)      OFFSITE=true ;;
        --manual)       TAG="manual"; TRIGGER_TYPE="manual" ;;
        --allow-shrink) ALLOW_SHRINK=true ;;
    esac
done

BACKUP_FILE="$BACKUP_DIR/${TIMESTAMP}_${TAG}_kecamatan.sql.gz"
SHA_FILE="${BACKUP_FILE}.sha256"
LOCAL_STATUS="skipped"
OFFSITE_STATUS="skipped"
ENCRYPTION_TYPE="none"
FINAL_STATUS="failed"
SIZE_BYTES=0
SHA256_HASH=""
NOTES=""
RECORDED=false

calc_duration_ms() {
    local end_ms
    end_ms=$(date +%s%3N 2>/dev/null || echo $(( $(date +%s) * 1000 )))
    if [[ "$end_ms" =~ ^[0-9]+$ && "$START_MS" =~ ^[0-9]+$ && "$end_ms" -ge "$START_MS" ]]; then
        echo $(( end_ms - START_MS ))
    else
        echo 0
    fi
}

report_to_laravel() {
    if [ "$RECORDED" = true ]; then
        return 0
    fi
    RECORDED=true
    local duration_ms
    duration_ms=$(calc_duration_ms)
    if docker inspect "$APP_CONTAINER" > /dev/null 2>&1; then
        docker exec "$APP_CONTAINER" php artisan backup:record \
            --trigger="$TRIGGER_TYPE" \
            --status="$FINAL_STATUS" \
            --filename="$(basename "$BACKUP_FILE")" \
            --size="$SIZE_BYTES" \
            --sha256="$SHA256_HASH" \
            --duration="$duration_ms" \
            --local-status="$LOCAL_STATUS" \
            --offsite-status="$OFFSITE_STATUS" \
            --encryption="$ENCRYPTION_TYPE" \
            --error="$NOTES" >/dev/null 2>&1 || true
    fi
}

on_error() {
    local exit_code=$?
    if [ -f "$BACKUP_FILE" ] && [ "$LOCAL_STATUS" != "success" ]; then
        rm -f "$BACKUP_FILE" "$SHA_FILE"
    fi
    FINAL_STATUS="failed"
    if [ -z "$NOTES" ]; then
        NOTES="Backup berhenti dengan exit code $exit_code pada proses dump/verifikasi."
    fi
    report_to_laravel
    ping_healthcheck "/fail" "status=failed trigger=$TRIGGER_TYPE error=$NOTES"
    echo "❌ $NOTES" >&2
    exit "$exit_code"
}
trap on_error ERR

ping_healthcheck "/start"

# Baca setting retensi & off-site dari Laravel bila container app hidup
if docker inspect "$APP_CONTAINER" > /dev/null 2>&1; then
    RAW_RETENTION=$(docker exec "$APP_CONTAINER" php artisan setting:get backup retention_local_days --default="14" 2>/dev/null | tail -n 1 | tr -dc '0-9' || true)
    MAX_LOCAL_DAYS="${RAW_RETENTION:-14}"
    if [ "$MAX_LOCAL_DAYS" -lt 3 ] || [ "$MAX_LOCAL_DAYS" -gt 90 ]; then
        MAX_LOCAL_DAYS=14
    fi
    if [ "$OFFSITE" = false ]; then
        RAW_OFFSITE=$(docker exec "$APP_CONTAINER" php artisan setting:get backup offsite_enabled --default="0" 2>/dev/null | tail -n 1 | tr -d '[:space:]' | tr '[:upper:]' '[:lower:]' || true)
        if [ "$RAW_OFFSITE" = "1" ] || [ "$RAW_OFFSITE" = "true" ]; then
            OFFSITE=true
        fi
    fi
else
    MAX_LOCAL_DAYS="${MAX_LOCAL_DAYS:-14}"
fi

echo ""
echo "💾 BesukSAE Database Backup"
echo "==========================="
echo "📅 Waktu  : $(date '+%Y-%m-%d %H:%M:%S %Z')"
echo "📂 Target : $BACKUP_FILE"
echo "🏷️  Tag    : $TAG (retensi: ${MAX_LOCAL_DAYS}h)"
echo "👤 User   : $DB_USER"
echo ""

# ── Step 1: Validasi Container ─────────────────────────────
if ! docker inspect "$DB_CONTAINER" > /dev/null 2>&1; then
    NOTES="Container '$DB_CONTAINER' tidak ditemukan."
    false
fi

DB_STATUS=$(docker inspect "$DB_CONTAINER" --format='{{.State.Status}}')
if [ "$DB_STATUS" != "running" ]; then
    NOTES="Container '$DB_CONTAINER' tidak running (status: $DB_STATUS)."
    false
fi

# ── Step 2: Direktori Privat ───────────────────────────────
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

# Ambil ukuran backup sukses sebelumnya untuk deteksi anomali penyusutan >50%
PREV_SIZE=0
PREV_FILE=$(find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.sql.gz' -printf '%T@ %p\n' 2>/dev/null | sort -nr | head -n 1 | cut -d' ' -f2- || true)
if [ -n "$PREV_FILE" ] && [ -f "$PREV_FILE" ]; then
    PREV_SIZE=$(stat -c '%s' "$PREV_FILE" 2>/dev/null || echo 0)
fi

# ── Step 3: Dump & Compress (Prioritas CPU/IO Rendah) ──────
echo "⏳ Dumping database '$DB_NAME' (MariaDB)..."
DUMP_BIN="mariadb-dump"
if ! docker exec "$DB_CONTAINER" sh -c "command -v mariadb-dump >/dev/null 2>&1"; then
    DUMP_BIN="mysqldump"
fi

if ! nice -n 19 ionice -c 3 docker exec -e MYSQL_PWD="$DB_PASS" "$DB_CONTAINER" \
    "$DUMP_BIN" -u "$DB_USER" \
    --single-transaction \
    --quick \
    --routines \
    --triggers \
    --events \
    --no-tablespaces \
    "$DB_NAME" \
    | nice -n 19 gzip -9 > "$BACKUP_FILE"; then
    NOTES="Eksekusi $DUMP_BIN gagal untuk database '$DB_NAME'."
    false
fi
chmod 600 "$BACKUP_FILE"

# ── Step 4: Verifikasi Integritas 3 Lapis ──────────────────
SIZE_BYTES=$(stat -c '%s' "$BACKUP_FILE" 2>/dev/null || echo 0)
if [ "$SIZE_BYTES" -le 0 ]; then
    NOTES="File backup kosong (0 byte)."
    false
fi

if ! gzip -t "$BACKUP_FILE" 2>/dev/null; then
    NOTES="Uji integritas gzip gagal (arsip korup)."
    false
fi

if ! zcat "$BACKUP_FILE" | tail -n 15 | grep -q -- '-- Dump completed'; then
    NOTES="Dump SQL tidak lengkap (marker '-- Dump completed' tidak ditemukan)."
    false
fi

SHA256_HASH=$(sha256sum "$BACKUP_FILE" | awk '{print $1}')
echo "$SHA256_HASH  $(basename "$BACKUP_FILE")" > "$SHA_FILE"
chmod 600 "$SHA_FILE"
LOCAL_STATUS="success"
FINAL_STATUS="success"

# Deteksi anomali penyusutan >50%
if [ "$ALLOW_SHRINK" = false ] && [ "$PREV_SIZE" -gt 1024 ] && [ $(( SIZE_BYTES * 2 )) -lt "$PREV_SIZE" ]; then
    FINAL_STATUS="warning"
    NOTES="Anomali ukuran backup menyusut >50% (sebelumnya ${PREV_SIZE} B, sekarang ${SIZE_BYTES} B)."
    echo "⚠️  $NOTES"
fi

SIZE_HUMAN=$(du -sh "$BACKUP_FILE" | cut -f1)
echo "✅ Backup & verifikasi 3 lapis lulus: $BACKUP_FILE ($SIZE_HUMAN)"
echo "   SHA-256: $SHA256_HASH"

# ── Step 5: Upload Off-site (Restic terenkripsi otomatis -> fallback rclone) ──
if [ -f "$RESTIC_ENV" ] && command -v restic >/dev/null 2>&1; then
    echo ""
    echo "☁️  Upload off-site terenkripsi via Restic..."
    if (
        set -a
        # shellcheck disable=SC1090
        source "$RESTIC_ENV"
        set +a
        nice -n 19 ionice -c 3 restic backup --quiet --tag "$TAG" "$BACKUP_FILE" "$SHA_FILE"
        nice -n 19 ionice -c 3 restic forget --quiet --keep-daily 14 --keep-weekly 8 --keep-monthly 12 --prune
    ); then
        OFFSITE_STATUS="success"
        ENCRYPTION_TYPE="restic"
        echo "✅ Upload & retensi GFS Restic off-site berhasil."
    else
        OFFSITE_STATUS="failed"
        FINAL_STATUS="warning"
        NOTES="${NOTES:+$NOTES | }Upload Restic off-site gagal."
        echo "⚠️  Upload Restic off-site gagal."
    fi
elif [ "$OFFSITE" = true ]; then
    echo ""
    echo "☁️  Upload off-site via rclone..."
    if ! command -v rclone >/dev/null 2>&1; then
        OFFSITE_STATUS="failed"
        FINAL_STATUS="warning"
        NOTES="${NOTES:+$NOTES | }rclone belum terpasang di VPS."
        echo "⚠️  rclone belum terpasang di VPS."
    else
        RAW_PATH=$(docker exec "$APP_CONTAINER" php artisan setting:get backup gdrive_path --default="gdrive:besuksae-backup/db/" 2>/dev/null | tail -n 1 | tr -d '\r' | xargs || echo "gdrive:besuksae-backup/db/")
        if [[ "$RAW_PATH" =~ ^[a-zA-Z0-9_-]+:[a-zA-Z0-9_./-]*$ ]] && [[ "$RAW_PATH" != -* ]] && [[ "$RAW_PATH" != *".."* ]]; then
            TARGET_CLOUD="${RAW_PATH%/}/"
            if rclone copy --transfers 1 --retries 3 -- "$BACKUP_FILE" "$TARGET_CLOUD" \
               && rclone copy --transfers 1 --retries 3 -- "$SHA_FILE" "$TARGET_CLOUD"; then
                OFFSITE_STATUS="success"
                echo "✅ Upload off-site berhasil: $TARGET_CLOUD"
            else
                OFFSITE_STATUS="failed"
                FINAL_STATUS="warning"
                NOTES="${NOTES:+$NOTES | }Upload rclone ke $TARGET_CLOUD gagal."
                echo "⚠️  Upload rclone gagal."
            fi
        else
            OFFSITE_STATUS="failed"
            FINAL_STATUS="warning"
            NOTES="${NOTES:+$NOTES | }Path rclone ditolak oleh validasi keamanan."
            echo "⚠️  Path rclone tidak valid / ditolak: $RAW_PATH"
        fi
    fi
fi

# ── Step 6: Rotasi Aman (Minimal 3 Backup Terbaru Selalu Dijaga) ──
echo ""
echo "🧹 Rotasi backup lokal (> ${MAX_LOCAL_DAYS} hari; minimal 3 terbaru & 5 pre-deploy selalu disimpan)..."
mapfile -t ALL_DAILY < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.sql.gz' ! -name '*_pre-deploy_*' -printf '%T@ %p\n' 2>/dev/null | sort -nr | cut -d' ' -f2-)
DELETED=0
for i in "${!ALL_DAILY[@]}"; do
    [ "$i" -lt 3 ] && continue
    f="${ALL_DAILY[$i]}"
    if [ -n "$(find "$f" -mtime +"$MAX_LOCAL_DAYS" 2>/dev/null)" ]; then
        rm -f "$f" "${f}.sha256"
        DELETED=$((DELETED + 1))
    fi
done

mapfile -t ALL_PRE < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name '*_pre-deploy_*.sql.gz' -printf '%T@ %p\n' 2>/dev/null | sort -nr | cut -d' ' -f2-)
for i in "${!ALL_PRE[@]}"; do
    [ "$i" -lt 5 ] && continue
    f="${ALL_PRE[$i]}"
    rm -f "$f" "${f}.sha256"
    DELETED=$((DELETED + 1))
done
echo "   Dihapus: $DELETED backup lama"

# ── Step 7: Catat ke Laravel `backup_logs` & Ping Eksternal ──
report_to_laravel
if [ "$FINAL_STATUS" = "failed" ]; then
    ping_healthcheck "/fail" "status=failed trigger=$TRIGGER_TYPE error=$NOTES"
else
    ping_healthcheck "" "status=$FINAL_STATUS trigger=$TRIGGER_TYPE size=$SIZE_HUMAN sha256=${SHA256_HASH:0:12} local=$LOCAL_STATUS offsite=$OFFSITE_STATUS${NOTES:+ notes=$NOTES}"
fi

TOTAL_FILES=$(find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.sql.gz' 2>/dev/null | wc -l)
TOTAL_SIZE=$(du -sh "$BACKUP_DIR" 2>/dev/null | cut -f1)
echo ""
echo "📊 Ringkasan: status=$FINAL_STATUS | ukuran=$SIZE_HUMAN | total=$TOTAL_FILES file ($TOTAL_SIZE)"
echo ""
