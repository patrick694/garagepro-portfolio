#!/usr/bin/env bash
#
# bin/deploy.sh — Handmatig deploy-script (ook door CI/CD aangeroepen)
#
# Gebruik:
#   ./bin/deploy.sh            # Productiemodus (host Apache)
#   ./bin/deploy.sh --dev      # Ontwikkelmodus (composer dev-deps bijhouden)
#   ./bin/deploy.sh --docker   # Rebuild Docker test-omgeving na deploy
#   ./bin/deploy.sh --dev --docker  # Combineren
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
DEV_MODE=false
DOCKER_REBUILD=false
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

for arg in "$@"; do
  [[ "$arg" == "--dev" ]] && DEV_MODE=true
  [[ "$arg" == "--docker" ]] && DOCKER_REBUILD=true
done

log()  { echo -e "${GREEN}▶▶ $*${NC}"; }
warn() { echo -e "${YELLOW}⚠  $*${NC}"; }
fail() { echo -e "${RED}✗  $*${NC}"; exit 1; }

cd "$PROJECT_DIR"

log "GaragePro deploy gestart op $(date)"

# 1. Git pull (optioneel — sla over als geen git repo)
if git rev-parse --git-dir > /dev/null 2>&1; then
  log "Git: laatste commits ophalen..."
  git pull origin "$(git rev-parse --abbrev-ref HEAD)"
else
  warn "Geen git-repository gevonden, git pull overgeslagen"
fi

# 2. Composer
log "Composer: packages bijwerken..."
if [[ "$DEV_MODE" == "true" ]]; then
  composer install --no-interaction --prefer-dist
else
  composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
fi

# 3. Tests (alleen in dev-modus)
if [[ "$DEV_MODE" == "true" ]]; then
  log "PHPUnit tests uitvoeren..."
  vendor/bin/phpunit --testdox || fail "Tests gefaald — deploy gestopt"
fi

# 4. Migrations
log "Database migrations uitvoeren..."
php bin/migrate.php run

# 5. APCu cache leegmaken (status_definitions)
log "APCu cache legen..."
php -r "
  if (function_exists('apcu_clear_cache')) {
    apcu_clear_cache();
    echo 'APCu cache geleegd' . PHP_EOL;
  } else {
    echo 'APCu niet beschikbaar in CLI, cache wordt automatisch verlopen' . PHP_EOL;
  }
" || true

# 6. Apache herladen
log "Apache2 herladen..."
if command -v systemctl &>/dev/null; then
  sudo systemctl reload apache2 && log "Apache2 herladen" || warn "Apache2 reload mislukt (niet fataal)"
else
  warn "Systemctl niet gevonden, Apache handmatig herladen indien nodig"
fi

# 7. Docker test-omgeving rebuilden (optioneel)
if [[ "$DOCKER_REBUILD" == "true" ]]; then
  log "Docker test-omgeving rebuilden..."
  if command -v docker &>/dev/null && [[ -f "$PROJECT_DIR/docker-compose.yml" ]]; then
    docker compose -f "$PROJECT_DIR/docker-compose.yml" down app 2>/dev/null || true
    docker compose -f "$PROJECT_DIR/docker-compose.yml" build --no-cache app
    docker compose -f "$PROJECT_DIR/docker-compose.yml" up -d app
    log "Docker container opnieuw gestart — wacht op healthcheck..."
    sleep 10
    HEALTH=$(docker inspect --format='{{.State.Health.Status}}' garagepro-app 2>/dev/null || echo "unknown")
    if [[ "$HEALTH" == "healthy" ]]; then
      log "Docker container is healthy"
    else
      warn "Docker container status: $HEALTH (controleer met 'docker logs garagepro-app')"
    fi
  else
    warn "Docker of docker-compose.yml niet gevonden, Docker rebuild overgeslagen"
  fi
fi

log "Deploy voltooid op $(date)"
