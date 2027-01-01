#!/bin/bash
# ============================================================
# BesukSAE / KecamatanSAE — Safe Weekly Docker Cleanup Script
# Usage:
#   ./scripts/maintenance/vps-docker-prune.sh [until_duration]
# Contoh:
#   ./scripts/maintenance/vps-docker-prune.sh 168h   # default (7 hari)
#
# Keamanan:
#   - HANYA membersihkan build cache lama, dangling image, dan
#     container berhenti > 24 jam.
#   - TIDAK PERNAH menjalankan `docker volume prune` atau
#     `docker image prune -a` / `docker system prune --volumes`.
# ============================================================
set -euo pipefail

LOCK_FILE="/var/lock/kecamatan-docker-prune.lock"
exec 9>"$LOCK_FILE"
if ! flock -n 9; then
    echo "[SKIP] $(date '+%Y-%m-%d %H:%M:%S %Z') Pembersihan Docker lain sedang berjalan."
    exit 0
fi

PRUNE_UNTIL="${1:-168h}"
if [[ ! "$PRUNE_UNTIL" =~ ^[0-9]+h$ ]]; then
    echo "[ERROR] Argumen durasi tidak valid: '$PRUNE_UNTIL' (harus format seperti 168h)." >&2
    exit 1
fi

echo ""
echo "=== BesukSAE Safe Docker Cleanup ==="
echo "Waktu  : $(date '+%Y-%m-%d %H:%M:%S %Z')"
echo "Filter : builder until=${PRUNE_UNTIL}, stopped container until=24h, dangling images only"
echo ""
echo "--- Docker Disk SEBELUM ---"
docker system df || true
echo ""

echo "1) Membersihkan Docker build cache (> ${PRUNE_UNTIL})..."
docker builder prune --filter "until=${PRUNE_UNTIL}" -f

echo "2) Membersihkan dangling images (tanpa -a)..."
docker image prune -f

echo "3) Membersihkan container berhenti (> 24h)..."
docker container prune --filter "until=24h" -f

echo ""
echo "--- Docker Disk SESUDAH ---"
docker system df || true
echo ""
echo "--- Kapasitas SSD Root (/) ---"
df -h /
echo "[OK] Pembersihan Docker aman selesai."
echo ""
