#!/bin/bash
# GaragePro — Dagelijkse cron-reminders (PHP CLI versie)
#
# Roept de PHP CLI-scripts rechtstreeks aan — geen HTTP, geen token nodig.
# Betrouwbaarder dan API-calls: werkt ook als de webserver even plat gaat.
#
# ┌─────────────────────────────────────────────────────────────────────────┐
# │  CRONTAB INSTALLATIE (sudo crontab -e of crontab -e als www-data)       │
# │                                                                          │
# │  # APK/keuringsherinneringen — elke ochtend om 08:00                    │
# │  0 8 * * * www-data /var/www/garagepro/cron-reminders.sh apk            │
# │                                                                          │
# │  # Vervallen facturen — elke nacht om 02:00                              │
# │  0 2 * * * www-data /var/www/garagepro/cron-reminders.sh overdue        │
# │                                                                          │
# │  # Alle taken in één run — elke dag om 07:00                            │
# │  0 7 * * * www-data /var/www/garagepro/cron-reminders.sh all            │
# └─────────────────────────────────────────────────────────────────────────┘

set -euo pipefail

GARAGEPRO_ROOT="${GARAGEPRO_ROOT:-$(cd "$(dirname "$0")" && pwd)}"

# Docker: container-env staat in /etc/garagepro-cron.env (zie
# docker-entrypoint.sh). Zonder dit hebben de PHP-scripts geen
# DB-credentials onder cron.
if [ -r /etc/garagepro-cron.env ]; then
    set -a
    # shellcheck disable=SC1091
    . /etc/garagepro-cron.env
    set +a
fi
PHP_BIN="$(command -v php)"
LOG_DIR="${GARAGEPRO_ROOT}/logs"
LOCK_DIR="${GARAGEPRO_ROOT}/logs"
TIMESTAMP="$(date '+%Y-%m-%d %H:%M:%S')"
TASK="${1:-all}"

# ── Kleur-logging helpers ──────────────────────────────────────────────────────

log_info()  { echo "[${TIMESTAMP}] [INFO]  $*"; }
log_ok()    { echo "[${TIMESTAMP}] [OK]    $*"; }
log_warn()  { echo "[${TIMESTAMP}] [WARN]  $*"; }
log_error() { echo "[${TIMESTAMP}] [ERROR] $*" >&2; }

# ── PHP controle ───────────────────────────────────────────────────────────────

if [ -z "${PHP_BIN}" ]; then
    log_error "PHP niet gevonden op dit systeem"
    exit 1
fi

# ── Log-directory aanmaken indien nodig ───────────────────────────────────────

mkdir -p "${LOG_DIR}"

# ── Lock-file mechanisme ───────────────────────────────────────────────────────
# Voorkomt dat twee cron-instanties gelijktijdig draaien.
# Als de vorige run nog actief is, wordt de nieuwe instantie afgebroken.

LOCK_FILE="${LOCK_DIR}/cron-reminders-${TASK}.lock"

cleanup_lock() {
    rm -f "${LOCK_FILE}"
    log_info "Lock vrijgegeven: ${LOCK_FILE}"
}

if [ -f "${LOCK_FILE}" ]; then
    LOCK_PID=$(cat "${LOCK_FILE}" 2>/dev/null || echo "onbekend")
    # Controleer of het PID daadwerkelijk nog actief is
    if kill -0 "${LOCK_PID}" 2>/dev/null; then
        log_warn "Cron (${TASK}) draait al met PID ${LOCK_PID} — huidige run overgeslagen"
        exit 0
    else
        log_warn "Verlopen lock gevonden (PID ${LOCK_PID} bestaat niet meer) — lock wordt opgeruimd"
        rm -f "${LOCK_FILE}"
    fi
fi

# Schrijf eigen PID naar lock-file
echo "$$" > "${LOCK_FILE}"
trap cleanup_lock EXIT INT TERM

log_info "Lock verkregen (PID $$): ${LOCK_FILE}"

# ── Run-functies ───────────────────────────────────────────────────────────────

APK_SCRIPT="${GARAGEPRO_ROOT}/cron/cron-apk-reminders.php"
OVERDUE_SCRIPT="${GARAGEPRO_ROOT}/cron/process_overdue_invoices.php"

run_apk_reminders() {
    if [ ! -f "${APK_SCRIPT}" ]; then
        log_error "Script niet gevonden: ${APK_SCRIPT}"
        return 1
    fi
    log_info "APK/keuring reminders starten..."
    if "${PHP_BIN}" "${APK_SCRIPT}" \
            >> "${LOG_DIR}/cron_apk.log" 2>&1; then
        log_ok "APK-reminders succesvol afgerond"
        return 0
    else
        local code=$?
        log_error "APK-reminders mislukt (exit ${code}) — zie ${LOG_DIR}/cron_apk.log"
        return ${code}
    fi
}

run_overdue_invoices() {
    if [ ! -f "${OVERDUE_SCRIPT}" ]; then
        log_error "Script niet gevonden: ${OVERDUE_SCRIPT}"
        return 1
    fi
    log_info "Vervallen facturen verwerken..."
    if "${PHP_BIN}" "${OVERDUE_SCRIPT}" \
            >> "${LOG_DIR}/cron_overdue.log" 2>&1; then
        log_ok "Vervallen facturen succesvol verwerkt"
        return 0
    else
        local code=$?
        log_error "Vervallen facturen mislukt (exit ${code}) — zie ${LOG_DIR}/cron_overdue.log"
        return ${code}
    fi
}

# ── Dispatcher ─────────────────────────────────────────────────────────────────

ERRORS=0

case "${TASK}" in
    apk|keuring)
        log_info "=== GaragePro Cron: APK-reminders ==="
        run_apk_reminders || ERRORS=$((ERRORS + 1))
        ;;

    overdue|invoices)
        log_info "=== GaragePro Cron: Vervallen facturen ==="
        run_overdue_invoices || ERRORS=$((ERRORS + 1))
        ;;

    all|*)
        log_info "=== GaragePro Cron: Alle taken ==="
        run_apk_reminders    || ERRORS=$((ERRORS + 1))
        run_overdue_invoices || ERRORS=$((ERRORS + 1))
        ;;
esac

# ── Afsluiting ─────────────────────────────────────────────────────────────────

if [ "${ERRORS}" -eq 0 ]; then
    log_ok "Cron klaar — alle taken geslaagd"
    exit 0
else
    log_error "Cron klaar — ${ERRORS} taak/taken mislukt"
    exit 1
fi
