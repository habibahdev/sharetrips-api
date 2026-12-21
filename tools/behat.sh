#!/usr/bin/env bash
## Lance les scénarios Behat contre un serveur HTTP de test (APP_ENV=test, base covoiturage_test).
#set -euo pipefail
#
#export APP_ENV=test
#export APP_DEBUG=1
#
#PORT=${PORT:-8001}
#export BASE_URL="http://127.0.0.1:${PORT}"
#
#mkdir -p var/log
#php -S "127.0.0.1:${PORT}" -t public public/index.php > var/log/behat-server.log 2>&1 &
#SERVER_PID=$!
#trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT
#
## Attend que le serveur réponde (30 s au maximum).
#SERVER_READY=false
#for _ in $(seq 1 30); do
#  if curl --fail --silent --output /dev/null "${BASE_URL}/api/docs"; then
#      SERVER_READY=true
#      break
#  fi
#  sleep 1
#done
#
#if [ "$SERVER_READY" != true ]; then
#    echo "Erreur : le serveur Symfony n'a pas démarré."
#    cat var/log/behat-server.log
#    exit 1
#fi
#
#vendor/bin/behat --colors "$@"

set -euo pipefail

export APP_ENV=test
export APP_DEBUG=1

PORT=${PORT:-8001}
export BASE_URL="http://127.0.0.1:${PORT}"

mkdir -p var/log

echo "APP_ENV=${APP_ENV}"

php bin/console dbal:run-sql \
    "SELECT DATABASE() AS database_name" \
    --env=test

php -S "127.0.0.1:${PORT}" -t public public/index.php \
    > var/log/behat-server.log 2>&1 &

SERVER_PID=$!

trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT

SERVER_READY=false

for _ in $(seq 1 30); do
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
