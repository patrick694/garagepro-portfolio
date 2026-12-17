#!/bin/bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"

echo "=========================================="
echo " GaragePro Week 1 Security/Test Gate"
echo "=========================================="

echo ""
echo "[1/2] Running security negative smoke tests..."
"$ROOT_DIR/tests/security_negative_smoke.sh"

echo ""
echo "[2/2] Running CRUD feature smoke tests..."
"$ROOT_DIR/tests/feature_crud_smoke.sh"

echo ""
echo "=========================================="
echo " WEEK 1 GATE PASSED"
echo "=========================================="
