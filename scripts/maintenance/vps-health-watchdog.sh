#!/bin/bash
# ============================================================
# BesukSAE / KecamatanSAE — Automated VPS Health Watchdog
# Usage:
#   ./scripts/maintenance/vps-health-watchdog.sh
#   ./scripts/maintenance/vps-health-watchdog.sh --dry-run
#
# Pemeriksaan read-only:
#   1. Pemakaian SSD (/)      : WARN >= 80%, CRIT >= 90%
#   2. Pemakaian RAM          : WARN >= 85%, CRIT >= 92%
#   3. 12 Container Wajib     : running & tidak unhealthy
#   4. Endpoint Kesehatan     : :8000/api/whatsapp/health & :8001/health
#   5. Metrik Aplikasi        : failed_jobs & umur backup DB (system:vps-metrics)
#   6. Masa Berlaku SSL       : WARN < 14 hari, CRIT < 7 hari / default cert
#   7. Status Reboot Kernel   : /var/run/reboot-required
#
# Notifikasi WA dikirim HANYA bila ada WARNING/CRITICAL (via cooldown).
# ============================================================
set -euo pipefail

LOCK_FILE="/var/lock/kecamatan-health-watchdog.lock"
exec 9>"$LOCK_FILE"
if ! flock -n 9; then
    echo "[SKIP] $(date '+%Y-%m-%d %H:%M:%S %Z') Health watchdog lain sedang berjalan."
    exit 0
fi

DRY_RUN=false
for arg in "$@"; do
    case "$arg" in
        --dry-run) DRY_RUN=true ;;
    esac
done

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
APP_CONTAINER="${APP_CONTAINER:-kecamatan-app}"

REQUIRED_CONTAINERS=(
    traefik-gateway
    kecamatan-nginx
    kecamatan-app
    kecamatan-scheduler
    kecamatan-queue
    kecamatan-worker-default
    kecamatan-video-worker
    kecamatan-forensic
    gowa-kecamatan
    kecamatan-redis
    kecamatan-redis-queue
    kecamatan-db
)

CRITICAL_ISSUES=()
WARNING_ISSUES=()
INFO_NOTES=()

add_critical() { CRITICAL_ISSUES+=("$1"); }
add_warning()  { WARNING_ISSUES+=("$1"); }
add_info()     { INFO_NOTES+=("$1"); }

echo ""
echo "=== BesukSAE VPS Health Watchdog ==="
echo "Waktu  : $(date '+%Y-%m-%d %H:%M:%S %Z')"
echo "Mode   : $([ "$DRY_RUN" = true ] && echo 'dry-run' || echo 'live')"

# ── 1. SSD Root (/) ────────────────────────────────────────
SSD_PCT=$(df -P / | awk 'NR==2 {gsub("%",""); print $5}')
SSD_AVAIL=$(df -h / | awk 'NR==2 {print $4}')
echo "[CHECK] SSD /        : ${SSD_PCT}% terpakai (sisa ${SSD_AVAIL})"
if [ "$SSD_PCT" -ge 90 ]; then
    add_critical "SSD root kritis: ${SSD_PCT}% terpakai (sisa ${SSD_AVAIL})"
elif [ "$SSD_PCT" -ge 80 ]; then
    add_warning "SSD root tinggi: ${SSD_PCT}% terpakai (sisa ${SSD_AVAIL})"
fi

# ── 2. RAM ─────────────────────────────────────────────────
RAM_PCT=$(free -m | awk '/^Mem:/ {if ($2>0) printf "%d", (($2 - $7) * 100) / $2; else print 0}')
RAM_AVAIL=$(free -m | awk '/^Mem:/ {print $7}')
RAM_TOTAL=$(free -m | awk '/^Mem:/ {print $2}')
echo "[CHECK] RAM          : ${RAM_PCT}% terpakai (tersedia ${RAM_AVAIL}M / ${RAM_TOTAL}M)"
if [ "$RAM_PCT" -ge 92 ]; then
    add_critical "RAM kritis: ${RAM_PCT}% terpakai (tersedia ${RAM_AVAIL}M)"
elif [ "$RAM_PCT" -ge 85 ]; then
    add_warning "RAM tinggi: ${RAM_PCT}% terpakai (tersedia ${RAM_AVAIL}M)"
fi

# ── 3. 12 Container Wajib ──────────────────────────────────
BAD_CONTAINERS=0
for c in "${REQUIRED_CONTAINERS[@]}"; do
    if ! docker inspect "$c" >/dev/null 2>&1; then
        add_critical "Container hilang: $c"
        BAD_CONTAINERS=$((BAD_CONTAINERS + 1))
        continue
    fi
    STATE=$(docker inspect -f '{{.State.Status}}|{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$c" 2>/dev/null || echo "unknown|unknown")
    STATUS="${STATE%%|*}"
    HEALTH="${STATE#*|}"
    if [ "$STATUS" != "running" ]; then
        add_critical "Container tidak running: $c (status=$STATUS)"
        BAD_CONTAINERS=$((BAD_CONTAINERS + 1))
    elif [ "$HEALTH" = "unhealthy" ]; then
        add_critical "Container unhealthy: $c"
        BAD_CONTAINERS=$((BAD_CONTAINERS + 1))
    fi
done
echo "[CHECK] Containers   : $(( ${#REQUIRED_CONTAINERS[@]} - BAD_CONTAINERS ))/${#REQUIRED_CONTAINERS[@]} sehat"

# ── 4. Endpoint Kesehatan Lokal ────────────────────────────
HTTP_WEB=$(curl -sS -o /dev/null -w '%{http_code}' --max-time 8 http://127.0.0.1:8000/api/whatsapp/health 2>/dev/null || echo "000")
echo "[CHECK] Web Health   : HTTP $HTTP_WEB"
if [ "$HTTP_WEB" != "200" ]; then
    add_critical "Endpoint web health gagal (HTTP $HTTP_WEB)"
fi

HTTP_FORENSIC=$(curl -sS -o /dev/null -w '%{http_code}' --max-time 8 http://127.0.0.1:8001/health 2>/dev/null || echo "000")
echo "[CHECK] Forensic     : HTTP $HTTP_FORENSIC"
if [ "$HTTP_FORENSIC" != "200" ]; then
    add_warning "Service forensic tidak sehat (HTTP $HTTP_FORENSIC)"
fi

# ── 5. Metrik Aplikasi Laravel ─────────────────────────────
APP_HOST=""
FAILED_JOBS="-1"
BACKUP_AGE=""

if docker inspect "$APP_CONTAINER" >/dev/null 2>&1; then
    METRICS_JSON=$(docker exec "$APP_CONTAINER" php artisan system:vps-metrics 2>/dev/null | tail -n 1 || true)
    if [ -n "$METRICS_JSON" ] && command -v python3 >/dev/null 2>&1; then
        PARSED=$(METRICS_JSON="$METRICS_JSON" python3 -c '
import json, os
try:
    d = json.loads(os.environ["METRICS_JSON"])
    fj = d.get("failed_jobs", -1)
    age = d.get("latest_backup_age_hours")
    age_s = "none" if age is None else str(age)
    host = (d.get("app_host") or "").strip()
    print(f"{fj}|{age_s}|{host}")
except Exception:
    print("-1|error|")
' 2>/dev/null || echo "-1|error|")
        IFS='|' read -r FAILED_JOBS BACKUP_AGE APP_HOST <<< "$PARSED"
    else
        add_warning "Gagal membaca JSON metrik dari system:vps-metrics"
    fi
else
    add_critical "Container aplikasi $APP_CONTAINER tidak tersedia untuk cek metrik"
fi

echo "[CHECK] Failed Jobs  : $FAILED_JOBS"
if [[ "$FAILED_JOBS" =~ ^[0-9]+$ ]]; then
    if [ "$FAILED_JOBS" -gt 0 ]; then
        add_warning "Terdapat $FAILED_JOBS job gagal pada antrean (failed_jobs)"
    fi
else
    add_warning "Status failed_jobs tidak dapat dibaca ($FAILED_JOBS)"
fi

echo "[CHECK] Backup Age   : ${BACKUP_AGE:-unknown} jam"
if [ "$BACKUP_AGE" = "none" ] || [ "$BACKUP_AGE" = "error" ] || [ -z "$BACKUP_AGE" ]; then
    add_warning "Riwayat backup DB sehat tidak ditemukan atau gagal dibaca"
elif [[ "$BACKUP_AGE" =~ ^[0-9]+$ ]] && [ "$BACKUP_AGE" -gt 26 ]; then
    add_warning "Backup DB sehat terakhir sudah berumur ${BACKUP_AGE} jam (> 26 jam)"
fi

# ── 6. Masa Berlaku Sertifikat SSL ─────────────────────────
if [ -n "$APP_HOST" ] && command -v openssl >/dev/null 2>&1; then
    CERT_INFO=$(timeout 10 openssl s_client -servername "$APP_HOST" -connect "${APP_HOST}:443" </dev/null 2>/dev/null | openssl x509 -noout -enddate -subject 2>/dev/null || true)
    if [ -n "$CERT_INFO" ]; then
        if echo "$CERT_INFO" | grep -qi "TRAEFIK DEFAULT CERT"; then
            echo "[CHECK] SSL ($APP_HOST) : TRAEFIK DEFAULT CERT"
            add_warning "Sertifikat SSL untuk $APP_HOST mengembalikan TRAEFIK DEFAULT CERT"
        else
            END_DATE=$(echo "$CERT_INFO" | awk -F= '/^notAfter=/{print $2}')
            if [ -n "$END_DATE" ]; then
                END_TS=$(date -d "$END_DATE" +%s 2>/dev/null || echo 0)
                NOW_TS=$(date +%s)
                if [ "$END_TS" -gt 0 ]; then
                    DAYS_LEFT=$(( (END_TS - NOW_TS) / 86400 ))
                    echo "[CHECK] SSL ($APP_HOST) : sisa ${DAYS_LEFT} hari (berakhir ${END_DATE})"
                    if [ "$DAYS_LEFT" -lt 7 ]; then
                        add_critical "Sertifikat SSL $APP_HOST kritis: sisa ${DAYS_LEFT} hari"
                    elif [ "$DAYS_LEFT" -lt 14 ]; then
                        add_warning "Sertifikat SSL $APP_HOST akan berakhir dalam ${DAYS_LEFT} hari"
                    fi
                fi
            fi
        fi
    else
        # Fallback baca informasi cert di gateway/acme.json tanpa mencetak private key
        ACME_FILE="$ROOT_DIR/gateway/acme.json"
        if [ -f "$ACME_FILE" ] && command -v python3 >/dev/null 2>&1; then
            ACME_CHECK=$(ACME_FILE="$ACME_FILE" APP_HOST="$APP_HOST" python3 -c '
import base64, json, os, subprocess
try:
    data = json.load(open(os.environ["ACME_FILE"]))
    host = os.environ["APP_HOST"]
    found = False
    for resolver in data.values():
        if not isinstance(resolver, dict):
            continue
        for c in (resolver.get("Certificates") or []):
            dom = c.get("domain", {})
            names = [dom.get("main", "")] + (dom.get("sans") or [])
            if host in names and c.get("certificate"):
                pem = base64.b64decode(c["certificate"])
                out = subprocess.check_output(["openssl", "x509", "-noout", "-enddate"], input=pem).decode().strip()
                print(out.replace("notAfter=", ""))
                found = True
                break
        if found:
            break
    if not found:
        print("NOT_FOUND")
except Exception as e:
    print(f"ERR:{e}")
' 2>/dev/null || echo "ERR")
            if [ "$ACME_CHECK" != "NOT_FOUND" ] && [[ "$ACME_CHECK" != ERR* ]] && [ -n "$ACME_CHECK" ]; then
                END_TS=$(date -d "$ACME_CHECK" +%s 2>/dev/null || echo 0)
                NOW_TS=$(date +%s)
                if [ "$END_TS" -gt 0 ]; then
                    DAYS_LEFT=$(( (END_TS - NOW_TS) / 86400 ))
                    echo "[CHECK] SSL acme.json : sisa ${DAYS_LEFT} hari ($ACME_CHECK)"
                    if [ "$DAYS_LEFT" -lt 7 ]; then
                        add_critical "Sertifikat SSL acme.json ($APP_HOST) kritis: sisa ${DAYS_LEFT} hari"
                    elif [ "$DAYS_LEFT" -lt 14 ]; then
                        add_warning "Sertifikat SSL acme.json ($APP_HOST) akan berakhir dalam ${DAYS_LEFT} hari"
                    fi
                fi
            else
                echo "[CHECK] SSL ($APP_HOST) : tidak dapat diakses dari host (catatan: acme.json=$ACME_CHECK)"
                add_info "Cek SSL publik $APP_HOST dilewati (koneksi langsung/acme.json: $ACME_CHECK)"
            fi
        else
            echo "[CHECK] SSL ($APP_HOST) : koneksi HTTPS tidak dapat dijangkau dari host"
            add_info "Cek SSL publik $APP_HOST tidak dapat dijangkau dari host"
        fi
    fi
else
    echo "[CHECK] SSL          : dilewati (APP_HOST kosong atau openssl tidak tersedia)"
fi

# ── 7. Status Reboot Kernel ────────────────────────────────
if [ -f /var/run/reboot-required ]; then
    echo "[CHECK] Kernel       : reboot-required"
    add_warning "Host VPS memerlukan reboot untuk menerapkan pembaruan kernel/keamanan (/var/run/reboot-required)"
else
    echo "[CHECK] Kernel       : tidak perlu reboot"
fi

# ── Ringkasan & Dispatch Alert ─────────────────────────────
send_alert() {
    local severity="$1"
    local key="$2"
    local title="$3"
    local body="$4"
    local args=(--severity="$severity" --key="$key" --title="$title" --message="$body")
    if [ "$DRY_RUN" = true ]; then
        args+=(--dry-run)
    fi
    if docker inspect "$APP_CONTAINER" >/dev/null 2>&1; then
        docker exec "$APP_CONTAINER" php artisan system:vps-alert "${args[@]}" || true
    fi
}

if [ "${#INFO_NOTES[@]}" -gt 0 ]; then
    for note in "${INFO_NOTES[@]}"; do
        echo "[INFO] $note"
    done
fi

if [ "${#CRITICAL_ISSUES[@]}" -gt 0 ]; then
    echo "[CRITICAL] Ditemukan ${#CRITICAL_ISSUES[@]} masalah kritis!"
    MSG=$(printf '%s|' "${CRITICAL_ISSUES[@]}")
    if [ "${#WARNING_ISSUES[@]}" -gt 0 ]; then
        MSG+=$(printf '%s|' "${WARNING_ISSUES[@]}")
    fi
    send_alert "critical" "watchdog-critical" "Status Kritis VPS Terdeteksi" "${MSG%|}"
fi

if [ "${#WARNING_ISSUES[@]}" -gt 0 ] && [ "${#CRITICAL_ISSUES[@]}" -eq 0 ]; then
    echo "[WARNING] Ditemukan ${#WARNING_ISSUES[@]} peringatan!"
    MSG=$(printf '%s|' "${WARNING_ISSUES[@]}")
    send_alert "warning" "watchdog-warning" "Peringatan Kesehatan VPS" "${MSG%|}"
fi

if [ "${#CRITICAL_ISSUES[@]}" -eq 0 ] && [ "${#WARNING_ISSUES[@]}" -eq 0 ]; then
    echo "[OK] Semua indikator VPS sehat."
fi
echo ""
