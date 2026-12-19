#!/bin/bash
# =============================================================
# AUTO-DEPLOY SCRIPT - BesukSAE (Production VPS)
# Menjalankan: pre-flight -> backup DB -> pull -> build/up
#              -> migrate -> cache -> smoke test
#
# Cara pakai:
#   bash scripts/app/update-vps.sh            (update normal)
#   bash scripts/app/update-vps.sh --rebuild  (rebuild tanpa cache, mis. upgrade PHP 8.3)
#   bash scripts/app/update-vps.sh --no-pull  (skip git pull)
# =============================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
cd "$ROOT_DIR"

REBUILD=false
DO_PULL=true
for arg in "$@"; do
    case "$arg" in
        --rebuild) REBUILD=true ;;
        --no-pull) DO_PULL=false ;;
    esac
done

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
RED='\033[0;31m'
NC='\033[0m'

APP_WAS_DOWN=false
cleanup() {
    if [ "$APP_WAS_DOWN" = true ]; then
        echo -e "${YELLOW}-> Mengaktifkan kembali aplikasi (php artisan up)...${NC}"
        docker compose exec -T app php artisan up >/dev/null 2>&1 || true
    fi
}
trap cleanup EXIT

echo -e "${BLUE}=============================================${NC}"
echo -e "${BLUE}   BesukSAE - Auto Deploy VPS${NC}"
echo -e "${BLUE}   $(date '+%Y-%m-%d %H:%M:%S')${NC}"
echo -e "${BLUE}=============================================${NC}"

# 1. Validasi file .env & Docker
echo -e "${YELLOW}[1/7] Validasi environment...${NC}"
[ -f ".env" ] || { echo -e "${RED}ERROR: .env root belum ada.${NC}"; exit 1; }
[ -f "app/.env" ] || { echo -e "${RED}ERROR: app/.env belum ada.${NC}"; exit 1; }
command -v docker >/dev/null 2>&1 || { echo -e "${RED}ERROR: Docker belum terpasang.${NC}"; exit 1; }

# 2. Backup DB wajib sebelum deploy (MariaDB)
echo -e "${YELLOW}[2/7] Backup database sebelum deploy...${NC}"
if docker inspect kecamatan-db >/dev/null 2>&1 && [ "$(docker inspect -f '{{.State.Status}}' kecamatan-db)" = "running" ]; then
    bash "$ROOT_DIR/scripts/backup/backup-db.sh" --pre-deploy
else
    echo -e "${YELLOW}  (Container kecamatan-db belum berjalan, backup pre-deploy dilewati)${NC}"
fi

# 3. Tarik kode terbaru dari Git
if [ "$DO_PULL" = true ]; then
    echo -e "${YELLOW}[3/7] Menarik kode terbaru dari origin/main...${NC}"
    git pull origin main
else
    echo -e "${YELLOW}[3/7] Skip git pull (--no-pull).${NC}"
fi

# 4. Maintenance mode sementara
if docker inspect kecamatan-app >/dev/null 2>&1 && [ "$(docker inspect -f '{{.State.Status}}' kecamatan-app)" = "running" ]; then
    echo -e "${YELLOW}[4/7] Mengaktifkan maintenance mode sementara...${NC}"
    docker compose exec -T app php artisan down --retry=60 >/dev/null 2>&1 || true
    APP_WAS_DOWN=true
else
    echo -e "${YELLOW}[4/7] Container app belum berjalan, lanjut build...${NC}"
fi

# 5. Build & restart container
echo -e "${YELLOW}[5/7] Build & menjalankan container...${NC}"
if [ "$REBUILD" = true ]; then
    docker compose build --no-cache app
else
    docker compose build app
fi
docker compose up -d --remove-orphans

# 6. Migrasi database & refresh cache Laravel
echo -e "${YELLOW}[6/7] Migrasi database & optimasi cache Laravel...${NC}"
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan optimize:clear
docker compose exec -T app php artisan config:cache
docker compose exec -T app php artisan route:cache
docker compose exec -T app php artisan view:cache
docker compose exec -T app php artisan up
APP_WAS_DOWN=false

# 7. Smoke test & info versi PHP
echo -e "${YELLOW}[7/7] Smoke test pasca-deploy...${NC}"
PHP_VER=$(docker compose exec -T app php -r 'echo PHP_VERSION;' 2>/dev/null || echo "unknown")
echo -e "  PHP Container : ${GREEN}${PHP_VER}${NC}"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8000 || echo "000")
HEALTH=$(curl -s http://127.0.0.1:8000/api/whatsapp/health || echo "unavailable")
echo -e "  Web HTTP Code : ${GREEN}${HTTP_CODE}${NC}"
echo -e "  Bot Health    : ${HEALTH}"

echo -e "${GREEN}=============================================${NC}"
echo -e "${GREEN}   Deploy Selesai!${NC}"
echo -e "${GREEN}=============================================${NC}"
echo -e "${BLUE}Cek container: docker compose ps${NC}"
