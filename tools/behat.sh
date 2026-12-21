#!/usr/bin/env bash
set -euo pipefail

export APP_ENV=test
export APP_DEBUG=1

PORT=${PORT:-8001}
export BASE_URL="http://127.0.0.1:${PORT}"

mkdir -p var/log
php -S "127.0.0.1:${PORT}" -t public public/index.php > var/log/behat-server.log 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT

SERVER_READY=false
for _ in $(seq 1 40); do
  if curl --fail --silent --output /dev/null "${BASE_URL}/api/docs"; then
      SERVER_READY=true
      break
  fi
  sleep 1
done

if [ "$SERVER_READY" != true ]; then
    echo "Erreur : le serveur Symfony n'a pas démarré."
    cat var/log/behat-server.log
    exit 1
fi

vendor/bin/behat --colors "$@"
