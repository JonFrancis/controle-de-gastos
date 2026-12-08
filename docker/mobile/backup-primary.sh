#!/bin/sh
set -eu

database_path="${DB_DATABASE:-/var/lib/gastos-mobile/mobile.sqlite}"
backup_directory="${MOBILE_SYNC_BACKUP_DIR:-/srv/storage/gastos/backups}"
mkdir -p "$backup_directory"

while :; do
    backup_path="$backup_directory/primary-$(date -u +%Y-%m-%d).sqlite"
    if [ -s "$database_path" ] && [ ! -e "$backup_path" ]; then
        php -r '$database = new PDO("sqlite:" . $argv[1]); $database->exec("VACUUM INTO " . $database->quote($argv[2]));' "$database_path" "$backup_path" || rm -f "$backup_path"
        chmod 0600 "$backup_path" 2>/dev/null || true
    fi
    find "$backup_directory" -maxdepth 1 -name 'primary-*.sqlite' -mtime +90 -delete
    sleep 3600
done
