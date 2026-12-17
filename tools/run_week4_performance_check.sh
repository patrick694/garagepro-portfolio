#!/bin/bash
set -euo pipefail

DB_NAME="${DB_NAME:-garagepro}"
DB_USER="${DB_USER:-root}"
DB_PASSWORD="${DB_PASSWORD:-}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
MIGRATION_SQL="$ROOT_DIR/database/migration_v21_performance_indexes.sql"
EXPLAIN_SQL="$ROOT_DIR/tools/explain_week4.sql"

echo "=========================================="
echo " GaragePro Week 4 Performance Check"
echo "=========================================="
echo "DB_HOST=$DB_HOST DB_PORT=$DB_PORT DB_NAME=$DB_NAME DB_USER=$DB_USER"

if [ -z "$DB_PASSWORD" ]; then
	echo "ERROR: DB_PASSWORD is not set. Export DB_PASSWORD before running this script."
	exit 1
fi

echo ""
echo "[1/2] Applying performance index migration..."
MYSQL_PWD="$DB_PASSWORD" mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$DB_NAME" < "$MIGRATION_SQL"

echo ""
echo "[2/2] Running EXPLAIN sanity checks..."
MYSQL_PWD="$DB_PASSWORD" mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$DB_NAME" < "$EXPLAIN_SQL"

echo ""
echo "=========================================="
echo " Week 4 Performance Check Completed"
echo "=========================================="
