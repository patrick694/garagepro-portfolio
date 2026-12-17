#!/bin/bash
# ============================================================================
# GaragePro Server — Security Audit Script
# OS: Zorin OS 18 (Ubuntu-based)
# Gebruik: sudo bash /tmp/security-audit.sh
# ============================================================================
set -euo pipefail

RED='\033[0;31m'; YEL='\033[1;33m'; GRN='\033[0;32m'; BLU='\033[1;34m'; NC='\033[0m'; BOLD='\033[1m'
PASS=0; WARN=0; FAIL=0; INFO=0

log_pass() { ((PASS++)) || true; echo -e "  ${GRN}[OK]${NC}   $1"; }
log_warn() { ((WARN++)) || true; echo -e "  ${YEL}[WARN]${NC} $1"; }
log_fail() { ((FAIL++)) || true; echo -e "  ${RED}[FAIL]${NC} $1"; }
log_info() { ((INFO++)) || true; echo -e "  ${BLU}[INFO]${NC} $1"; }
header() { echo -e "\n${BOLD}=== $1 ===${NC}"; }

REPORT_FILE="/tmp/security-audit-$(date +%Y%m%d-%H%M%S).txt"

echo -e "${BOLD}+----------------------------------------------------------+${NC}"
echo -e "${BOLD}|   GaragePro Server - Security Audit                      |${NC}"
echo -e "${BOLD}|   $(date '+%Y-%m-%d %H:%M:%S')                                  |${NC}"
echo -e "${BOLD}+----------------------------------------------------------+${NC}"

if [[ $EUID -ne 0 ]]; then
  echo -e "${RED}Dit script moet als root draaien: sudo bash $0${NC}"; exit 1
fi

header "1. SYSTEEM & OS INFO"
log_info "Hostname: $(hostname)"
log_info "OS: $(lsb_release -ds 2>/dev/null || grep PRETTY /etc/os-release | cut -d= -f2 | tr -d '\"')"
log_info "Kernel: $(uname -r)"
log_info "Arch: $(uname -m)"
log_info "Uptime: $(uptime -p 2>/dev/null || uptime)"
KERNEL_VER=$(uname -r | cut -d. -f1-2)
if dpkg --compare-versions "$KERNEL_VER" ge "6.5" 2>/dev/null; then
  log_pass "Kernel versie $KERNEL_VER is recent"
else
  log_warn "Kernel versie $KERNEL_VER — controleer updates"
fi

header "2. SYSTEEM UPDATES"
SEC_UPDATES=$(apt list --upgradable 2>/dev/null | grep -i security | wc -l || echo 0)
ALL_UPDATES=$(apt list --upgradable 2>/dev/null | grep -v "Listing" | wc -l || echo 0)
if [[ "$SEC_UPDATES" -gt 0 ]]; then
  log_fail "$SEC_UPDATES security updates niet geinstalleerd!"
elif [[ "$ALL_UPDATES" -gt 0 ]]; then
  log_warn "$ALL_UPDATES updates beschikbaar"
else
  log_pass "Systeem is up-to-date"
fi
if dpkg -l 2>/dev/null | grep -q unattended-upgrades; then
  if systemctl is-active --quiet unattended-upgrades 2>/dev/null; then
    log_pass "Automatische security updates actief"
  else
    log_warn "unattended-upgrades geinstalleerd maar niet actief"
  fi
else
  log_fail "unattended-upgrades NIET geinstalleerd — sudo apt install unattended-upgrades"
fi
if [[ -f /var/run/reboot-required ]]; then
  log_warn "Reboot vereist na updates!"
else
  log_pass "Geen reboot nodig"
fi

header "3. GEBRUIKERS & AUTHENTICATIE"
ROOT_USERS=$(awk -F: '$3 == 0 {print $1}' /etc/passwd)
ROOT_COUNT=$(echo "$ROOT_USERS" | wc -w)
if [[ "$ROOT_COUNT" -eq 1 ]]; then
  log_pass "Slechts 1 root-level gebruiker"
else
  log_fail "Meerdere UID-0 gebruikers: $ROOT_USERS"
fi
EMPTY_PW=$(awk -F: '($2 == "" || $2 == "!") && $1 != "root" {print $1}' /etc/shadow 2>/dev/null | head -10)
if [[ -z "$EMPTY_PW" ]]; then
  log_pass "Geen gebruikers met leeg wachtwoord"
else
  log_fail "Gebruikers zonder wachtwoord: $EMPTY_PW"
fi
if [[ -f /etc/ssh/sshd_config ]]; then
  ROOT_LOGIN=$(grep -i "^PermitRootLogin" /etc/ssh/sshd_config 2>/dev/null | awk '{print $2}' || echo "not set")
  case "$ROOT_LOGIN" in
    no|prohibit-password) log_pass "SSH root login uit ($ROOT_LOGIN)" ;;
    yes) log_fail "SSH root login AAN — PermitRootLogin no" ;;
    *) log_warn "SSH PermitRootLogin niet expliciet ingesteld" ;;
  esac
  PW_AUTH=$(grep -i "^PasswordAuthentication" /etc/ssh/sshd_config 2>/dev/null | awk '{print $2}' || echo "not set")
  if [[ "$PW_AUTH" == "no" ]]; then
    log_pass "SSH password auth uit (key-only)"
  else
    log_warn "SSH password auth AAN — overweeg key-based auth"
  fi
  SSH_PORT=$(grep -i "^Port " /etc/ssh/sshd_config 2>/dev/null | awk '{print $2}' || echo "22")
  if [[ "$SSH_PORT" == "22" || -z "$SSH_PORT" ]]; then
    log_warn "SSH op standaard poort 22"
  else
    log_pass "SSH op poort $SSH_PORT"
  fi
else
  log_info "SSH server niet geinstalleerd"
fi
NOPASSWD=$(grep -r "NOPASSWD" /etc/sudoers /etc/sudoers.d/ 2>/dev/null | grep -v "^#" | grep -v "^Binary" || true)
if [[ -n "$NOPASSWD" ]]; then
  log_warn "NOPASSWD sudo regels gevonden:"
  echo "$NOPASSWD" | while read -r line; do echo "         -> $line"; done
else
  log_pass "Geen NOPASSWD sudo regels"
fi
SUDO_USERS=$(getent group sudo 2>/dev/null | cut -d: -f4 || echo "")
log_info "Sudo gebruikers: ${SUDO_USERS:-geen}"
log_info "Laatste 5 logins:"
last -5 -a 2>/dev/null | head -5 | while read -r line; do echo "         $line"; done
FAILED_LOGINS=$(journalctl -q --no-pager -u ssh -u sshd --since "7 days ago" 2>/dev/null | grep -ci "failed\|invalid" || echo "0")
if [[ "$FAILED_LOGINS" -gt 100 ]]; then
  log_fail "$FAILED_LOGINS mislukte SSH logins (7d) — brute-force!"
elif [[ "$FAILED_LOGINS" -gt 20 ]]; then
  log_warn "$FAILED_LOGINS mislukte SSH logins (7d)"
else
  log_pass "$FAILED_LOGINS mislukte SSH logins (7d)"
fi

header "4. FIREWALL"
if command -v ufw &>/dev/null; then
  UFW_STATUS=$(ufw status 2>/dev/null | head -1)
  if echo "$UFW_STATUS" | grep -qi "active"; then
    log_pass "UFW firewall actief"
    ufw status numbered 2>/dev/null | grep -E "^\[" | while read -r rule; do echo "         $rule"; done
  else
    log_fail "UFW firewall NIET actief — sudo ufw enable"
  fi
else
  log_fail "UFW niet geinstalleerd — sudo apt install ufw"
fi
if ! command -v ufw &>/dev/null || ! ufw status 2>/dev/null | grep -qi "active"; then
  IPTABLES_RULES=$(iptables -L -n 2>/dev/null | grep -cv "^Chain\|^target\|^$" || echo 0)
  if [[ "$IPTABLES_RULES" -gt 0 ]]; then
    log_info "iptables: $IPTABLES_RULES regels"
  else
    log_fail "Geen firewall regels!"
  fi
fi

header "5. OPEN POORTEN & SERVICES"
log_info "Luisterende poorten:"
ss -tlnp 2>/dev/null | grep LISTEN | while read -r line; do
  PORT=$(echo "$line" | awk '{print $4}' | rev | cut -d: -f1 | rev)
  PROC=$(echo "$line" | grep -oP 'users:\(\("\K[^"]+' || echo "?")
  ADDR=$(echo "$line" | awk '{print $4}')
  case "$PORT" in
    22)   log_info "Poort $PORT ($PROC) - SSH" ;;
    80)   log_info "Poort $PORT ($PROC) - HTTP" ;;
    443)  log_info "Poort $PORT ($PROC) - HTTPS" ;;
    3306)
      if echo "$ADDR" | grep -q "127.0.0.1\|::1"; then
        log_pass "MySQL ($PORT) alleen localhost"
      else
        log_fail "MySQL ($PORT) extern bereikbaar: $ADDR!"
      fi ;;
    8099) log_info "Poort $PORT ($PROC) - GaragePro API" ;;
    8888) log_info "Poort $PORT ($PROC) - GaragePro Web" ;;
    8889) log_warn "Poort $PORT ($PROC) - Adminer (risico!)" ;;
    *)    log_info "Poort $PORT ($PROC) - $ADDR" ;;
  esac
done

header "6. DOCKER SECURITY"
if command -v docker &>/dev/null; then
  log_pass "Docker: $(docker --version | cut -d' ' -f3 | tr -d ',')"
  DOCKER_SOCK="/var/run/docker.sock"
  if [[ -S "$DOCKER_SOCK" ]]; then
    SOCK_PERMS=$(stat -c "%a" "$DOCKER_SOCK" 2>/dev/null || echo "?")
    if [[ "$SOCK_PERMS" == "660" || "$SOCK_PERMS" == "600" ]]; then
      log_pass "Docker socket: $SOCK_PERMS"
    else
      log_warn "Docker socket: $SOCK_PERMS (aanbevolen: 660)"
    fi
  fi
  docker ps -q 2>/dev/null | while read -r cid; do
    CNAME=$(docker inspect --format '{{.Name}}' "$cid" | tr -d '/')
    CUSER=$(docker inspect --format '{{.Config.User}}' "$cid")
    if [[ -z "$CUSER" || "$CUSER" == "root" || "$CUSER" == "0" ]]; then
      log_warn "Container '$CNAME' draait als root"
    else
      log_pass "Container '$CNAME' user: $CUSER"
    fi
  done
  docker ps --format '{{.Names}}\t{{.Ports}}' 2>/dev/null | while IFS=$'\t' read -r name ports; do
    if echo "$ports" | grep -q "0.0.0.0"; then
      EXPOSED=$(echo "$ports" | grep -oP '0\.0\.0\.0:\K\d+' | tr '\n' ',' | sed 's/,$//')
      log_info "Container '$name' exposed: $EXPOSED"
    fi
  done
fi

header "7. GARAGEPRO APPLICATIE SECURITY"
GP_DIR="/var/www/garagepro"
if [[ -d "$GP_DIR" ]]; then
  if [[ -f "$GP_DIR/.env" ]]; then
    ENV_PERMS=$(stat -c "%a" "$GP_DIR/.env" 2>/dev/null || echo "?")
    if [[ "$ENV_PERMS" == "600" || "$ENV_PERMS" == "640" ]]; then
      log_pass ".env permissies: $ENV_PERMS"
    else
      log_fail ".env permissies: $ENV_PERMS — zou 600/640 moeten zijn"
    fi
    JWT_SECRET=$(grep "^JWT_SECRET=" "$GP_DIR/.env" 2>/dev/null | cut -d= -f2 | tr -d '"')
    if [[ ${#JWT_SECRET} -lt 32 ]]; then
      log_fail "JWT_SECRET te kort (${#JWT_SECRET} chars)"
    else
      log_pass "JWT_SECRET OK (${#JWT_SECRET} chars)"
    fi
    CRON_SECRET=$(grep "^CRON_SECRET=" "$GP_DIR/.env" 2>/dev/null | cut -d= -f2 | tr -d '"')
    if [[ ${#CRON_SECRET} -lt 32 ]]; then
      log_fail "CRON_SECRET te kort (${#CRON_SECRET} chars)"
    else
      log_pass "CRON_SECRET OK (${#CRON_SECRET} chars)"
    fi
  else
    log_warn ".env niet gevonden"
  fi
  if [[ -f "$GP_DIR/docker-compose.yml" ]]; then
    if grep -qE "rootpass|password123|admin123|changeme" "$GP_DIR/docker-compose.yml" 2>/dev/null; then
      log_fail "Zwakke wachtwoorden in docker-compose.yml!"
      grep -nE "rootpass|password123|admin123|changeme" "$GP_DIR/docker-compose.yml" 2>/dev/null | while read -r line; do echo "         -> $line"; done
    else
      log_pass "Geen default wachtwoorden in docker-compose.yml"
    fi
    if grep -q 'APP_DEBUG.*true' "$GP_DIR/docker-compose.yml" 2>/dev/null; then
      log_warn "APP_DEBUG staat op true in productie!"
    fi
  fi
  CORS=$(grep "CORS_ALLOWED_ORIGINS" "$GP_DIR/docker-compose.yml" 2>/dev/null | head -1 || echo "")
  if echo "$CORS" | grep -q '\*'; then
    log_fail "CORS wildcard (*) — beperk tot specifieke domeinen"
  elif [[ -n "$CORS" ]]; then
    log_pass "CORS beperkt"
  fi
  if grep -qi "https://" "$GP_DIR/docker-compose.yml" 2>/dev/null; then
    log_pass "HTTPS geconfigureerd"
  else
    log_fail "Geen HTTPS — data onversleuteld!"
    echo "         Installeer Let's Encrypt + Nginx reverse proxy"
  fi
  if docker ps 2>/dev/null | grep -q adminer; then
    log_fail "Adminer in productie — groot risico!"
    echo "         Fix: docker compose stop adminer"
  fi
fi

header "8. BESTANDSSYSTEEM SECURITY"
SUID_COUNT=$(find / -perm -4000 -type f 2>/dev/null | wc -l)
log_info "SUID bestanden: $SUID_COUNT"
UNUSUAL_SUID=$(find / -perm -4000 -type f 2>/dev/null | grep -vE "/usr/bin/|/usr/lib/|/usr/sbin/|/snap/" | head -5)
if [[ -n "$UNUSUAL_SUID" ]]; then
  log_warn "Ongebruikelijke SUID bestanden:"
  echo "$UNUSUAL_SUID" | while read -r f; do echo "         -> $f"; done
fi
WW_FILES=$(find /var/www -perm -0002 -type f 2>/dev/null | head -10)
if [[ -n "$WW_FILES" ]]; then
  WW_COUNT=$(find /var/www -perm -0002 -type f 2>/dev/null | wc -l)
  log_fail "$WW_COUNT world-writable bestanden in /var/www!"
else
  log_pass "Geen world-writable bestanden in /var/www"
fi
TMP_STICKY=$(stat -c "%a" /tmp 2>/dev/null || echo "?")
if [[ "$TMP_STICKY" == "1777" ]]; then
  log_pass "/tmp sticky bit OK"
else
  log_warn "/tmp: $TMP_STICKY (verwacht: 1777)"
fi

header "9. NETWERK SECURITY"
IP_FORWARD=$(cat /proc/sys/net/ipv4/ip_forward 2>/dev/null || echo "?")
if [[ "$IP_FORWARD" == "1" ]]; then
  if command -v docker &>/dev/null; then
    log_info "IP forwarding actief (Docker)"
  else
    log_warn "IP forwarding actief zonder Docker"
  fi
fi
SYN_COOKIES=$(cat /proc/sys/net/ipv4/tcp_syncookies 2>/dev/null || echo "?")
[[ "$SYN_COOKIES" == "1" ]] && log_pass "TCP SYN cookies actief" || log_warn "SYN cookies uit"
ICMP_REDIRECT=$(cat /proc/sys/net/ipv4/conf/all/accept_redirects 2>/dev/null || echo "?")
[[ "$ICMP_REDIRECT" == "0" ]] && log_pass "ICMP redirects geblokkeerd" || log_warn "ICMP redirects geaccepteerd"
if command -v fail2ban-client &>/dev/null; then
  if systemctl is-active --quiet fail2ban 2>/dev/null; then
    JAILS=$(fail2ban-client status 2>/dev/null | grep "Jail list" | cut -d: -f2 | tr -d '\t ')
    log_pass "Fail2ban actief: $JAILS"
  else
    log_warn "Fail2ban niet actief"
  fi
else
  log_warn "Fail2ban niet geinstalleerd — sudo apt install fail2ban"
fi

header "10. SSL/TLS CERTIFICATEN"
if [[ -d /etc/letsencrypt/live ]]; then
  for CERT_DIR in /etc/letsencrypt/live/*/; do
    DOMAIN=$(basename "$CERT_DIR")
    [[ "$DOMAIN" == "README" ]] && continue
    CERT_FILE="$CERT_DIR/cert.pem"
    if [[ -f "$CERT_FILE" ]]; then
      EXPIRY=$(openssl x509 -enddate -noout -in "$CERT_FILE" 2>/dev/null | cut -d= -f2)
      EXPIRY_EPOCH=$(date -d "$EXPIRY" +%s 2>/dev/null || echo 0)
      DAYS_LEFT=$(( (EXPIRY_EPOCH - $(date +%s)) / 86400 ))
      if [[ "$DAYS_LEFT" -lt 7 ]]; then log_fail "SSL $DOMAIN: $DAYS_LEFT dagen!"
      elif [[ "$DAYS_LEFT" -lt 30 ]]; then log_warn "SSL $DOMAIN: $DAYS_LEFT dagen"
      else log_pass "SSL $DOMAIN: $DAYS_LEFT dagen"
      fi
    fi
  done
else
  log_fail "Geen Let's Encrypt — HTTPS niet geconfigureerd"
  echo "         sudo apt install certbot && sudo certbot --nginx"
fi

header "11. MALWARE & ROOTKIT DETECTIE"
SUSPICIOUS=""
for proc in nc ncat cryptominer xmrig coin; do
  pgrep -x "$proc" &>/dev/null && SUSPICIOUS="$SUSPICIOUS $proc"
done
[[ -n "$SUSPICIOUS" ]] && log_fail "Verdachte processen:$SUSPICIOUS" || log_pass "Geen verdachte processen"
log_info "Crontabs controleren..."
CRON_SUSPICIOUS=0
for user in $(cut -f1 -d: /etc/passwd); do
  CT=$(crontab -u "$user" -l 2>/dev/null | grep -v "^#\|^$" || true)
  if [[ -n "$CT" ]] && echo "$CT" | grep -qiE "curl.*\|.*bash|wget.*\|.*sh|/dev/tcp|base64" 2>/dev/null; then
    log_fail "Verdachte crontab bij '$user'"
    ((CRON_SUSPICIOUS++)) || true
  fi
done
[[ "$CRON_SUSPICIOUS" -eq 0 ]] && log_pass "Geen verdachte crontab entries"
command -v rkhunter &>/dev/null && log_info "rkhunter: sudo rkhunter --check" || log_info "rkhunter niet geinstalleerd"

header "12. RESOURCE GEBRUIK"
DISK_USAGE=$(df / --output=pcent 2>/dev/null | tail -1 | tr -d ' %')
if [[ "$DISK_USAGE" -gt 90 ]]; then log_fail "Schijf: ${DISK_USAGE}%!"
elif [[ "$DISK_USAGE" -gt 80 ]]; then log_warn "Schijf: ${DISK_USAGE}%"
else log_pass "Schijf: ${DISK_USAGE}%"
fi
MEM_TOTAL=$(free -m | awk '/^Mem:/{print $2}')
MEM_USED=$(free -m | awk '/^Mem:/{print $3}')
MEM_PCT=$((MEM_USED * 100 / MEM_TOTAL))
[[ "$MEM_PCT" -gt 90 ]] && log_warn "Geheugen: ${MEM_PCT}%" || log_pass "Geheugen: ${MEM_PCT}% (${MEM_USED}/${MEM_TOTAL}MB)"
log_info "Top 3 CPU:"
ps aux --sort=-%cpu | head -4 | tail -3 | awk '{printf "         %-8s %s%% - %s\n", $1, $3, $11}' 2>/dev/null

header "13. DATABASE SECURITY"
if docker ps 2>/dev/null | grep -q garagepro-db; then
  ANON=$(docker exec garagepro-db mysql -u root -prootpass -e "SELECT User FROM mysql.user WHERE User='';" 2>/dev/null | tail -n +2)
  [[ -z "$ANON" ]] && log_pass "Geen anonieme DB users" || log_fail "Anonieme DB users!"
  TEST_DB=$(docker exec garagepro-db mysql -u root -prootpass -e "SHOW DATABASES LIKE 'test';" 2>/dev/null | tail -n +2)
  [[ -z "$TEST_DB" ]] && log_pass "Test DB verwijderd" || log_warn "Test DB bestaat nog"
  ROOT_PW=$(grep "MYSQL_ROOT_PASSWORD" /var/www/garagepro/docker-compose.yml 2>/dev/null | grep -oP ':\s*\K\S+' | tr -d '"')
  if [[ ${#ROOT_PW} -lt 12 ]]; then
    log_fail "MySQL root wachtwoord te kort"
  elif echo "$ROOT_PW" | grep -qE "^(root|rootpass|password|admin)" 2>/dev/null; then
    log_fail "MySQL root wachtwoord is zwak"
  else
    log_pass "MySQL root wachtwoord OK"
  fi
  REMOTE_ROOT=$(docker exec garagepro-db mysql -u root -prootpass -e "SELECT Host FROM mysql.user WHERE User='root' AND Host NOT IN ('localhost','127.0.0.1','::1');" 2>/dev/null | tail -n +2)
  [[ -z "$REMOTE_ROOT" ]] && log_pass "Geen remote root DB" || log_fail "Remote root DB: $REMOTE_ROOT"
fi

header "14. LOG MONITORING"
if [[ -f /var/log/auth.log ]]; then
  AUTH_FAILS=$(grep -ci "authentication failure\|failed password" /var/log/auth.log 2>/dev/null || echo 0)
  [[ "$AUTH_FAILS" -gt 50 ]] && log_warn "Auth fouten: $AUTH_FAILS" || log_pass "Auth fouten: $AUTH_FAILS"
fi
if [[ -f /var/www/garagepro/logs/app.log ]]; then
  APP_ERRORS=$(grep -ci "ERROR\|CRITICAL" /var/www/garagepro/logs/app.log 2>/dev/null || echo 0)
  [[ "$APP_ERRORS" -gt 0 ]] && log_warn "GaragePro: $APP_ERRORS errors" || log_pass "GaragePro: geen errors"
fi
([[ -f /etc/logrotate.d/garagepro ]] || [[ -f /etc/logrotate.d/docker ]]) && log_pass "Log rotation OK" || log_warn "Geen log rotation"

header "SAMENVATTING"
echo ""
echo -e "  ${GRN}Geslaagd:${NC}       $PASS"
echo -e "  ${YEL}Waarschuwingen:${NC} $WARN"
echo -e "  ${RED}Kritiek:${NC}        $FAIL"
echo -e "  ${BLU}Informatief:${NC}    $INFO"
echo ""
if [[ "$FAIL" -eq 0 && "$WARN" -eq 0 ]]; then
  echo -e "  ${GRN}${BOLD}Uitstekend! Geen problemen.${NC}"
elif [[ "$FAIL" -eq 0 ]]; then
  echo -e "  ${YEL}${BOLD}Goed, maar $WARN waarschuwingen.${NC}"
elif [[ "$FAIL" -lt 5 ]]; then
  echo -e "  ${YEL}${BOLD}Let op: $FAIL kritieke problemen.${NC}"
else
  echo -e "  ${RED}${BOLD}WAARSCHUWING: $FAIL kritieke problemen!${NC}"
fi
echo ""
echo "  Prioriteit:"
echo "  1. Los [FAIL] items op"
echo "  2. Bekijk [WARN] items"
echo "  3. Overweeg rkhunter + ClamAV + fail2ban"
echo ""
echo -e "${BLU}Rapport: $REPORT_FILE${NC}"
{
  echo "Security Audit - $(date)"
  echo "Host: $(hostname)"
  echo "PASS=$PASS  WARN=$WARN  FAIL=$FAIL  INFO=$INFO"
} > "$REPORT_FILE"
