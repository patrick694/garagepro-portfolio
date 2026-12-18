#!/bin/bash

# ═══════════════════════════════════════════════════════════════════
# GaragePro Secrets Rotation Script
# ═══════════════════════════════════════════════════════════════════
# 
# Dit script genereert nieuwe cryptografisch veilige secrets.
# 
# GEBRUIK:
#   ./rotate-secrets.sh                    # Genereert nieuwe secrets
#   ./rotate-secrets.sh --update-env       # Update .env bestand (backup eerst!)
#
# WAARSCHUWING: Na uitvoeren MOET je:
#   1. Database password update in MariaDB
#   2. Google OAuth credentials verversen
#   3. Alle actieve JWT tokens worden invalid
#   4. Nieuwe deployment naar productie
# ═══════════════════════════════════════════════════════════════════

set -euo pipefail

COLOR_GREEN='\033[0;32m'
COLOR_YELLOW='\033[1;33m'
COLOR_RED='\033[0;31m'
COLOR_BLUE='\033[0;34m'
COLOR_RESET='\033[0m'

echo -e "${COLOR_BLUE}═══════════════════════════════════════════════════════════════════${COLOR_RESET}"
echo -e "${COLOR_BLUE}   GARAGEPRO SECRETS GENERATOR${COLOR_RESET}"
echo -e "${COLOR_BLUE}═══════════════════════════════════════════════════════════════════${COLOR_RESET}"
echo ""
echo -e "${COLOR_YELLOW}⚠️  WAARSCHUWING: Nieuwe secrets maken alle huidige tokens invalid!${COLOR_RESET}"
echo ""

# Genereer secrets
DB_PASSWORD=$(openssl rand -base64 32 | tr -d '=+/' | cut -c1-32)
JWT_SECRET=$(openssl rand -hex 32)
CRON_SECRET=$(openssl rand -hex 32)
WEBHOOK_SECRET=$(openssl rand -hex 32)
MYSQL_ROOT_PASSWORD=$(openssl rand -base64 32 | tr -d '=+/' | cut -c1-32)

echo -e "${COLOR_GREEN}✓ Nieuwe secrets gegenereerd op $(date '+%Y-%m-%d %H:%M:%S')${COLOR_RESET}"
echo ""

# Output secrets
echo "# ── Database ─────────────────────────────────────────────────────"
echo "DB_PASSWORD=$DB_PASSWORD"
echo ""
echo "# ── JWT Authentication ───────────────────────────────────────────"
echo "JWT_SECRET=$JWT_SECRET"
echo ""
echo "# ── API Security ─────────────────────────────────────────────────"
echo "CRON_SECRET=$CRON_SECRET"
echo "WEBHOOK_SECRET=$WEBHOOK_SECRET"
echo ""
echo "# ── Docker MySQL Root ────────────────────────────────────────────"
echo "MYSQL_ROOT_PASSWORD=$MYSQL_ROOT_PASSWORD"
echo ""

# Google OAuth opmerking
echo -e "${COLOR_YELLOW}# ── Google OAuth ─────────────────────────────────────────────────${COLOR_RESET}"
echo -e "${COLOR_YELLOW}# Genereer nieuwe credentials via: https://console.cloud.google.com${COLOR_RESET}"
echo -e "${COLOR_YELLOW}# Project: your-google-project${COLOR_RESET}"
echo -e "${COLOR_YELLOW}# APIs & Services → Credentials → OAuth 2.0 Client IDs${COLOR_RESET}"
echo ""

# Update optie
if [[ "${1:-}" == "--update-env" ]]; then
    ENV_FILE="/var/www/garagepro/.env"
    
    if [[ ! -f "$ENV_FILE" ]]; then
        echo -e "${COLOR_RED}✗ Fout: $ENV_FILE niet gevonden${COLOR_RESET}"
        exit 1
    fi
    
    # Backup
    BACKUP_FILE="${ENV_FILE}.backup.$(date +%Y%m%d_%H%M%S)"
    cp "$ENV_FILE" "$BACKUP_FILE"
    echo -e "${COLOR_GREEN}✓ Backup: $BACKUP_FILE${COLOR_RESET}"
    
    # Update secrets in .env
    sed -i "s/^DB_PASSWORD=.*/DB_PASSWORD=$DB_PASSWORD/" "$ENV_FILE"
    sed -i "s/^JWT_SECRET=.*/JWT_SECRET=$JWT_SECRET/" "$ENV_FILE"
    sed -i "s/^CRON_SECRET=.*/CRON_SECRET=$CRON_SECRET/" "$ENV_FILE"
    sed -i "s/^WEBHOOK_SECRET=.*/WEBHOOK_SECRET=$WEBHOOK_SECRET/" "$ENV_FILE"
    
    echo -e "${COLOR_GREEN}✓ .env bestand bijgewerkt${COLOR_RESET}"
    echo ""
    echo -e "${COLOR_YELLOW}VOLGENDE STAPPEN:${COLOR_RESET}"
    echo "1. Update database password:"
    echo "   mysql> ALTER USER 'garagepro_user'@'localhost' IDENTIFIED BY '$DB_PASSWORD';"
    echo ""
    echo "2. Update docker-compose.yml met \${DB_PASSWORD} en \${MYSQL_ROOT_PASSWORD}"
    echo ""
    echo "3. Herstart services:"
    echo "   docker-compose down && docker-compose up -d"
    echo ""
    echo "4. Test applicatie (alle users moeten opnieuw inloggen)"
else
    echo -e "${COLOR_BLUE}TIP: Gebruik --update-env om automatisch .env bij te werken${COLOR_RESET}"
fi

echo ""
echo -e "${COLOR_BLUE}═══════════════════════════════════════════════════════════════════${COLOR_RESET}"
