#!/usr/bin/env bash
# Lance les scénarios Behat contre un serveur HTTP de test (APP_ENV=test, base covoiturage_test).
set -euo pipefail

PORT=${PORT:-8001}
export BASE_URL="http://127.0.0.1:${PORT}"

mkdir -p var/log
APP_ENV=test php -S "127.0.0.1:${PORT}" -t public public/index.php > var/log/behat-server.log 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT

# Attend que le serveur réponde (30 s au maximum).
for _ in $(seq 1 30); do
  if curl -s -o /dev/null "${BASE_URL}/api/docs"; then
    break
  fi
  sleep 1
done

vendor/bin/behat --colors "$@"
