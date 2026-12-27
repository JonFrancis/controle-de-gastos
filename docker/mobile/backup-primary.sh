#!/bin/sh
set -eu
umask 077

database_path="${DB_DATABASE:-/var/lib/gastos-mobile/mobile.sqlite}"
backup_directory="${MOBILE_SYNC_BACKUP_DIR:-/srv/storage/gastos/backups}"
workspace_directory="${MOBILE_WORKSPACES_DIRECTORY:-/var/lib/gastos-mobile/workspaces}"
workspace_backup_directory="$backup_directory/workspaces"
mkdir -p "$backup_directory" "$workspace_backup_directory"
chmod 0700 "$workspace_backup_directory" 2>/dev/null || true

while :; do
    backup_date="$(date -u +%Y-%m-%d)"
    backup_path="$backup_directory/primary-$backup_date.sqlite"
    if [ -s "$database_path" ] && [ ! -e "$backup_path" ]; then
        php -r '$database = new PDO("sqlite:" . $argv[1]); $database->exec("VACUUM INTO " . $database->quote($argv[2]));' "$database_path" "$backup_path" || rm -f "$backup_path"
        chmod 0600 "$backup_path" 2>/dev/null || true
    fi

    for workspace_database in "$workspace_directory"/*.sqlite; do
        if [ ! -f "$workspace_database" ] || [ -L "$workspace_database" ]; then
            continue
        fi

        workspace_id="${workspace_database##*/}"
        workspace_id="${workspace_id%.sqlite}"
        case "$workspace_id" in
            ''|*[!0-9]*) continue ;;
        esac

        workspace_backup_path="$workspace_backup_directory/workspace-$workspace_id-$backup_date.sqlite"
        if [ ! -e "$workspace_backup_path" ]; then
            php -r '$database = new PDO("sqlite:" . $argv[1]); $database->exec("VACUUM INTO " . $database->quote($argv[2]));' "$workspace_database" "$workspace_backup_path" || rm -f "$workspace_backup_path"
            chmod 0600 "$workspace_backup_path" 2>/dev/null || true
        fi
    done

    find "$backup_directory" -maxdepth 1 -name 'primary-*.sqlite' -mtime +90 -delete
    find "$workspace_backup_directory" -maxdepth 1 -type f -name 'workspace-*.sqlite' -mtime +90 -delete
    sleep 3600
done
