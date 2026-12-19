#!/usr/bin/env bash
# Reset the public GaragePro demo database to the seeded state.
set -euo pipefail
cd "$HOME/projecten/garagepro-publiek"
docker compose --env-file .env.demo -f docker-compose.demo.yml -p garagepro-demo down
# Remove the database and visitor-data volumes (uploads/backups/logs
# are named volumes now, so a recreate alone no longer clears them);
# keep the Tailscale state volume so the public demo keeps its node
# identity and URL across daily resets.
docker volume rm garagepro-demo_demo_db_data garagepro-demo_demo_uploads \
  garagepro-demo_demo_backups garagepro-demo_demo_logs >/dev/null 2>&1 || true
docker compose --env-file .env.demo -f docker-compose.demo.yml -p garagepro-demo up -d --build
# Wait until the app answers again (DB init takes a while on first boot).
for i in $(seq 1 60); do
  if curl -sf -o /dev/null http://127.0.0.1:8100/api/v1/health/ping && curl -sf -o /dev/null http://127.0.0.1:8100/app/; then
    echo "demo reset OK"
    exit 0
  fi
  sleep 5
done
echo "demo reset: app not responding after 5 minutes" >&2
exit 1
