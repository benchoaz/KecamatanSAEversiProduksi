#!/usr/bin/env bash
set -euo pipefail

# One-Shot Production Deploy for BesukSAE (Laravel + Nginx + MariaDB + Redis + Scheduler + GOWA)
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
ENV_FILE="$ROOT_DIR/app/.env"

echo "[1/5] Validating production environment..."
if [[ ! -f "$ENV_FILE" ]]; then
  echo "ERROR: $ENV_FILE not found. Copy app/.env.production.example to app/.env first." >&2
  exit 1
fi
if grep -qE '^APP_DEBUG=true' "$ENV_FILE"; then
  echo "ERROR: APP_DEBUG=true detected in $ENV_FILE. Set APP_DEBUG=false for production." >&2
  exit 1
fi
if grep -qE 'CHANGE_ME_' "$ENV_FILE"; then
  echo "ERROR: Placeholder CHANGE_ME_ secrets remain in $ENV_FILE." >&2
  exit 1
fi
if ! grep -qE '^GOWA_WEBHOOK_SECRET=.+' "$ENV_FILE"; then
  echo "ERROR: GOWA_WEBHOOK_SECRET must be set (non-empty) for webhook HMAC verification." >&2
  exit 1
fi

echo "[2/5] Building & starting unified stack..."
cd "$ROOT_DIR"
docker compose up -d --build

echo "[3/5] Running database migrations..."
docker compose exec -T app php artisan migrate --force

echo "[4/5] Refreshing production caches..."
docker compose exec -T app php artisan config:cache
docker compose exec -T app php artisan route:cache
docker compose exec -T app php artisan view:cache
docker compose restart scheduler

echo "[5/5] Health check..."
docker compose ps
docker compose exec -T app php artisan schedule:list
curl -fsS http://127.0.0.1:8000/api/whatsapp/health || echo "WARN: local health check failed"
echo "Deploy complete."
