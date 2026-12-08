#!/bin/sh
set -eu

project=/home/jonfrancis/projects/gastos-mobile
cd "$project"

backup="/srv/storage/gastos/backups/pre-primary-$(date -u +%Y%m%d-%H%M%S).sqlite"
docker exec gastos-mobile php -r '$database = new PDO("sqlite:/var/lib/gastos-mobile/mobile.sqlite"); $database->exec("VACUUM INTO " . $database->quote($argv[1]));' "$backup"
docker exec gastos-mobile chmod 0600 "$backup"

docker compose -f docker-compose.mobile.yaml up -d --build
docker compose -f docker-compose.mobile.yaml ps
curl --fail --silent --show-error http://127.0.0.1:8088/mobile/login >/dev/null
echo 'Servidor principal implantado e login móvel disponível.'
