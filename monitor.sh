#!/bin/bash
# ============================================================
# KecamatanSAE - Production Host Health & Security Monitor (12 Containers)
# Lokasi: /home/ubuntu/kecamatanSAE/monitor.sh
# Jalankan via cron: */5 * * * * /home/ubuntu/kecamatanSAE/monitor.sh
# ============================================================

set -u

BASE_DIR="/home/ubuntu/kecamatanSAE"
COMPOSE_FILE="${BASE_DIR}/docker-compose.yml"
ENV_FILE="${BASE_DIR}/app/.env"
LOG_FILE="${BASE_DIR}/monitor.log"
SNAPSHOT_FILE="${BASE_DIR}/app/storage/app/system_health_snapshot.json"
LOCK_FILE="/tmp/besuksae_oob_alert.lock"
MAX_LOG_LINES=500
COOLDOWN_SECONDS=1800

CONTAINERS=(
    "traefik-gateway"
    "kecamatan-nginx"
    "kecamatan-app"
    "kecamatan-scheduler"
    "kecamatan-queue"
    "kecamatan-worker-default"
    "kecamatan-video-worker"
    "kecamatan-forensic"
    "gowa-kecamatan"
    "kecamatan-redis"
    "kecamatan-redis-queue"
    "kecamatan-db"
)

TIMESTAMP="$(date '+%Y-%m-%d %H:%M:%S')"
ISO_TS="$(date -Iseconds)"

log_msg() {
    echo "[$TIMESTAMP] $1" >> "$LOG_FILE"
}

read_env_var() {
    local key="$1"
    if [ ! -f "$ENV_FILE" ]; then
        echo ""
        return
    fi
    grep -E "^${key}=" "$ENV_FILE" | tail -n 1 | cut -d '=' -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

map_service_name() {
    case "$1" in
        traefik-gateway) echo "traefik" ;;
        kecamatan-nginx) echo "nginx" ;;
        kecamatan-app) echo "app" ;;
        kecamatan-scheduler) echo "scheduler" ;;
        kecamatan-queue) echo "queue" ;;
        kecamatan-worker-default) echo "worker-default" ;;
        kecamatan-video-worker) echo "video-worker" ;;
        kecamatan-forensic) echo "forensic" ;;
        gowa-kecamatan) echo "gowa" ;;
        kecamatan-redis) echo "redis" ;;
        kecamatan-redis-queue) echo "redis-queue" ;;
        kecamatan-db) echo "db" ;;
        *) echo "$1" ;;
    esac
}

send_telegram_alert() {
    local text="$1"
    local bot_token chat_ids
    bot_token="$(read_env_var TELEGRAM_SECURITY_BOT_TOKEN)"
    chat_ids="$(read_env_var TELEGRAM_SECURITY_CHAT_ID)"

    if [ -z "$bot_token" ] || [ -z "$chat_ids" ]; then
        return 1
    fi

    local sent=1
    IFS=',' read -ra ID_ARR <<< "$chat_ids"
    for cid in "${ID_ARR[@]}"; do
        cid="$(echo "$cid" | xargs)"
        [ -z "$cid" ] && continue
        if curl -4 -sS --max-time 10 \
            -X POST "https://api.telegram.org/bot${bot_token}/sendMessage" \
            --data-urlencode "chat_id=${cid}" \
            --data-urlencode "text=${text}" >/dev/null 2>&1; then
            sent=0
        fi
    done
    return $sent
}

send_gowa_oob_alert() {
    local text="$1"
    local device_id="$2"
    local gowa_auth admin_wa
    gowa_auth="$(read_env_var GOWA_BASIC_AUTH)"
    admin_wa="$(read_env_var SECURITY_ALERT_WA_NUMBER)"

    if [ -z "$admin_wa" ]; then
        return 1
    fi

    local digits
    digits="$(echo "$admin_wa" | tr -cd '0-9')"
    if [[ "$digits" == 0* ]]; then
        digits="62${digits:1}"
    fi
    [ -z "$digits" ] && return 1
    local jid="${digits}@s.whatsapp.net"

    local args=(-4 -sS --max-time 10 -H "Content-Type: application/json")
    if [ -n "$gowa_auth" ]; then
        args+=(-u "$gowa_auth")
    fi
    if [ -n "$device_id" ]; then
        args+=(-H "X-Device-Id: ${device_id}")
    fi

    local payload
    payload="$(printf '{"phone":"%s","message":"%s"}' "$jid" "$(echo "$text" | sed 's/"/\\"/g' | awk '{printf "%s\\n", $0}')")"
    curl "${args[@]}" -X POST "http://127.0.0.1:3099/send/message" -d "$payload" >/dev/null 2>&1
}

trigger_oob_alert() {
    local message="$1"
    local force_telegram="$2"

    # 30-minute cooldown lockfile to prevent alert storms
    if [ -f "$LOCK_FILE" ]; then
        local now_ts file_ts diff
        now_ts="$(date +%s)"
        file_ts="$(stat -c %Y "$LOCK_FILE" 2>/dev/null || echo 0)"
        diff=$((now_ts - file_ts))
        if [ "$diff" -lt "$COOLDOWN_SECONDS" ]; then
            return 0
        fi
    fi

    local delivered=1
    if [ "$force_telegram" = "false" ]; then
        if send_gowa_oob_alert "$message" "$GOWA_DEVICE_ID"; then
            delivered=0
        fi
    fi

    if [ "$delivered" -ne 0 ]; then
        if send_telegram_alert "$message"; then
            delivered=0
        fi
    fi

    if [ "$delivered" -eq 0 ]; then
        touch "$LOCK_FILE"
    fi
}

# 1. Check all 12 containers + auto-heal
HEALTHY_COUNT=0
TOTAL_COUNT=${#CONTAINERS[@]}
FAILED_CONTAINERS=()
GOWA_DOWN=false

for CONTAINER in "${CONTAINERS[@]}"; do
    STATUS="$(docker inspect --format='{{.State.Status}}' "$CONTAINER" 2>/dev/null || echo "missing")"
    HEALTH="$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$CONTAINER" 2>/dev/null || echo "none")"

    if [ "$STATUS" != "running" ] || [ "$HEALTH" = "unhealthy" ]; then
        SVC="$(map_service_name "$CONTAINER")"
        log_msg "ALERT: Container '$CONTAINER' bermasalah (status=$STATUS, health=$HEALTH). Auto-restart service '$SVC'..."
        docker compose -f "$COMPOSE_FILE" restart "$SVC" >> "$LOG_FILE" 2>&1 || true
        sleep 5

        STATUS="$(docker inspect --format='{{.State.Status}}' "$CONTAINER" 2>/dev/null || echo "missing")"
        HEALTH="$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$CONTAINER" 2>/dev/null || echo "none")"

        if [ "$STATUS" != "running" ] || [ "$HEALTH" = "unhealthy" ]; then
            FAILED_CONTAINERS+=("$CONTAINER")
            log_msg "KRITIS: Container '$CONTAINER' gagal pulih (status=$STATUS, health=$HEALTH)."
            if [ "$CONTAINER" = "gowa-kecamatan" ]; then
                GOWA_DOWN=true
            fi
        else
            HEALTHY_COUNT=$((HEALTHY_COUNT + 1))
            log_msg "PULIH: Container '$CONTAINER' kembali sehat."
        fi
    else
        HEALTHY_COUNT=$((HEALTHY_COUNT + 1))
    fi
done

# 2. GOWA deep check (OOM, active device session, gowa_data size)
GOWA_OOM=false
GOWA_SESSION_STATUS="unknown"
GOWA_DEVICES_COUNT=0
GOWA_DEVICE_ID=""
GOWA_VOLUME_SIZE="N/A"
GOWA_BASIC_AUTH="$(read_env_var GOWA_BASIC_AUTH)"
GOWA_WEBHOOK_SECRET="$(read_env_var GOWA_WEBHOOK_SECRET)"

OOM_FLAG="$(docker inspect --format='{{.State.OOMKilled}}' gowa-kecamatan 2>/dev/null || echo "false")"
if [ "$OOM_FLAG" = "true" ]; then
    GOWA_OOM=true
fi

GOWA_VOL_PATH="$(docker volume inspect --format='{{.Mountpoint}}' kecamatansae_gowa_data 2>/dev/null || docker volume inspect --format='{{.Mountpoint}}' gowa_data 2>/dev/null || echo "")"
if [ -n "$GOWA_VOL_PATH" ] && [ -d "$GOWA_VOL_PATH" ]; then
    GOWA_VOLUME_SIZE="$(du -sh "$GOWA_VOL_PATH" 2>/dev/null | awk '{print $1}' || echo "N/A")"
fi

if [ "$GOWA_DOWN" = "false" ]; then
    CURL_AUTH=()
    if [ -n "$GOWA_BASIC_AUTH" ]; then
        CURL_AUTH=(-u "$GOWA_BASIC_AUTH")
    fi

    DEV_RESP="$(curl -4 -sS --max-time 5 "${CURL_AUTH[@]}" "http://127.0.0.1:3099/devices" 2>/dev/null || echo "")"
    if [ -z "$DEV_RESP" ]; then
        DEV_RESP="$(curl -4 -sS --max-time 5 "${CURL_AUTH[@]}" "http://127.0.0.1:3099/app/devices" 2>/dev/null || echo "")"
    fi

    if [ -n "$DEV_RESP" ]; then
        GOWA_PARSED="$(echo "$DEV_RESP" | python3 -c '
import json, sys
try:
    d = json.load(sys.stdin)
    res = d.get("results", [])
    if isinstance(res, dict):
        res = res.get("data", [])
    if not isinstance(res, list):
        res = []
    cnt = len(res)
    dev_id = str(res[0].get("id", "")) if cnt > 0 and isinstance(res[0], dict) else ""
    print(f"{cnt}|{dev_id}")
except Exception:
    print("0|")
' 2>/dev/null || echo "0|")"
        GOWA_DEVICES_COUNT="$(echo "$GOWA_PARSED" | cut -d '|' -f1)"
        GOWA_DEVICE_ID="$(echo "$GOWA_PARSED" | cut -d '|' -f2)"
        if [ "${GOWA_DEVICES_COUNT:-0}" -gt 0 ]; then
            GOWA_SESSION_STATUS="WORKING"
        else
            GOWA_SESSION_STATUS="SCAN_QR_CODE"
        fi
    else
        GOWA_SESSION_STATUS="error"
    fi
else
    GOWA_SESSION_STATUS="down"
fi

# 3. Host capacity (RAM, Swap, SSD)
RAM_PERCENT="$(free | awk '/Mem:/ {printf "%.0f", ($3/$2)*100}' 2>/dev/null || echo 0)"
RAM_FREE="$(free -h | awk '/Mem:/ {print $7}' 2>/dev/null || echo "N/A")"
SWAP_PERCENT="$(free | awk '/Swap:/ {if ($2>0) printf "%.0f", ($3/$2)*100; else print 0}' 2>/dev/null || echo 0)"
DISK_PERCENT="$(df -P / | awk 'NR==2 {gsub(/%/,"",$5); print $5}' 2>/dev/null || echo 0)"
DISK_FREE="$(df -h / | awk 'NR==2 {print $4}' 2>/dev/null || echo "N/A")"

# 4. SSL days left & Fail2ban banned IP count (best-effort)
SSL_DAYS_LEFT="null"
CERT_END="$(echo | openssl s_client -servername kecamatanbesuk.web.id -connect 127.0.0.1:443 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | cut -d '=' -f2 || echo "")"
if [ -n "$CERT_END" ]; then
    END_EPOCH="$(date -d "$CERT_END" +%s 2>/dev/null || echo 0)"
    NOW_EPOCH="$(date +%s)"
    if [ "$END_EPOCH" -gt "$NOW_EPOCH" ]; then
        SSL_DAYS_LEFT=$(( (END_EPOCH - NOW_EPOCH) / 86400 ))
    else
        SSL_DAYS_LEFT=0
    fi
fi

FAIL2BAN_BANNED="null"
if command -v fail2ban-client >/dev/null 2>&1; then
    F2B_VAL="$(fail2ban-client status sshd 2>/dev/null | awk -F':' '/Currently banned/ {gsub(/[^0-9]/,"",$2); print $2}' || echo "")"
    [ -n "$F2B_VAL" ] && FAIL2BAN_BANNED="$F2B_VAL"
fi

# 5. Host .env security audit (boolean flags only, zero secrets written to snapshot)
APP_DEBUG_VAL="$(read_env_var APP_DEBUG | tr '[:upper:]' '[:lower:]')"
ENV_APP_DEBUG=false
[ "$APP_DEBUG_VAL" = "true" ] && ENV_APP_DEBUG=true

ENV_GOWA_AUTH_WEAK=false
if [ -z "$GOWA_BASIC_AUTH" ] || [ "$GOWA_BASIC_AUTH" = "admin:admin123" ]; then
    ENV_GOWA_AUTH_WEAK=true
fi

ENV_GOWA_SECRET_MISSING=false
[ -z "$GOWA_WEBHOOK_SECRET" ] && ENV_GOWA_SECRET_MISSING=true

ENV_PERM_OK=true
if [ -f "$ENV_FILE" ]; then
    ENV_PERM="$(stat -c %a "$ENV_FILE" 2>/dev/null || echo "")"
    [ "$ENV_PERM" != "600" ] && ENV_PERM_OK=false
fi

# 6. Atomic write snapshot JSON (chmod 644 so www-data 82:82 can always read safely)
SNAP_DIR="$(dirname "$SNAPSHOT_FILE")"
mkdir -p "$SNAP_DIR"
TMP_SNAP="$(mktemp "${SNAP_DIR}/.health_snap.XXXXXX")"
cat > "$TMP_SNAP" <<EOF
{
  "generated_at": "${ISO_TS}",
  "containers_healthy": ${HEALTHY_COUNT},
  "containers_total": ${TOTAL_COUNT},
  "failed_containers": [$(printf '"%s",' "${FAILED_CONTAINERS[@]:-}" | sed 's/,$//' | sed 's/""//g')],
  "ram_percent": ${RAM_PERCENT},
  "ram_free": "${RAM_FREE}",
  "swap_percent": ${SWAP_PERCENT},
  "disk_percent": ${DISK_PERCENT},
  "disk_free": "${DISK_FREE}",
  "ssl_days_left": ${SSL_DAYS_LEFT},
  "fail2ban_banned": ${FAIL2BAN_BANNED},
  "gowa": {
    "session_status": "${GOWA_SESSION_STATUS}",
    "devices_count": ${GOWA_DEVICES_COUNT},
    "volume_size": "${GOWA_VOLUME_SIZE}",
    "oom_killed": ${GOWA_OOM}
  },
  "env_audit": {
    "app_debug": ${ENV_APP_DEBUG},
    "gowa_basic_auth_weak": ${ENV_GOWA_AUTH_WEAK},
    "gowa_webhook_secret_missing": ${ENV_GOWA_SECRET_MISSING},
    "env_perm_ok": ${ENV_PERM_OK}
  }
}
EOF
chmod 644 "$TMP_SNAP"
mv "$TMP_SNAP" "$SNAPSHOT_FILE"

# 7. Trigger Out-of-Band Emergency Alert (WA via local GOWA, failover to Telegram native)
ALERT_LINES=()
FORCE_TG=false

if [ "${#FAILED_CONTAINERS[@]}" -gt 0 ]; then
    ALERT_LINES+=("Container gagal pulih: ${FAILED_CONTAINERS[*]}")
fi
if [ "$GOWA_DOWN" = "true" ] || [ "$GOWA_OOM" = "true" ] || [ "$GOWA_SESSION_STATUS" = "SCAN_QR_CODE" ] || [ "$GOWA_SESSION_STATUS" = "error" ]; then
    FORCE_TG=true
    ALERT_LINES+=("GOWA bermasalah (status=${GOWA_SESSION_STATUS}, oom=${GOWA_OOM}, devices=${GOWA_DEVICES_COUNT})")
fi
if [ "$RAM_PERCENT" -ge 92 ]; then
    ALERT_LINES+=("RAM kritis: ${RAM_PERCENT}% (sisa ${RAM_FREE})")
fi
if [ "$DISK_PERCENT" -ge 92 ]; then
    ALERT_LINES+=("SSD kritis: ${DISK_PERCENT}% (sisa ${DISK_FREE})")
fi
if [ "$ENV_APP_DEBUG" = "true" ]; then
    ALERT_LINES+=("BAHAYA: APP_DEBUG=true terdeteksi di produksi")
fi

if [ "${#ALERT_LINES[@]}" -gt 0 ]; then
    ALERT_BODY="[PERINGATAN KRITIS VPS BESUKSAE - ${TIMESTAMP}]"
    for line in "${ALERT_LINES[@]}"; do
        ALERT_BODY="${ALERT_BODY}"$'\n'"- ${line}"
    done
    trigger_oob_alert "$ALERT_BODY" "$FORCE_TG"
fi

# 8. Trim monitor log
LINES="$(wc -l < "$LOG_FILE" 2>/dev/null || echo 0)"
if [ "$LINES" -gt "$MAX_LOG_LINES" ]; then
    tail -n "$MAX_LOG_LINES" "$LOG_FILE" > "${LOG_FILE}.tmp" && mv "${LOG_FILE}.tmp" "$LOG_FILE"
fi
