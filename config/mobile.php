<?php

return [
    'server_mode' => (bool) env('MOBILE_SERVER_MODE', false),
    'primary_database' => (bool) env('MOBILE_PRIMARY_DATABASE', false),
    'auth_connection' => env('MOBILE_AUTH_CONNECTION', 'sqlite'),
    'workspaces_directory' => env('MOBILE_WORKSPACES_DIRECTORY', storage_path('app/workspaces')),
    'account_backup_directory' => env('MOBILE_ACCOUNT_BACKUP_DIRECTORY', storage_path('app/workspace-backups')),
    'sync' => [
        'url' => env('MOBILE_SYNC_URL', 'https://jonfrancisserver.tail74b2f3.ts.net:10000/api/mobile/snapshot'),
        'token_file' => env('MOBILE_SYNC_TOKEN_FILE', ''),
        'token_hash' => env('MOBILE_SYNC_TOKEN_HASH', ''),
        'snapshot_path' => env('MOBILE_SNAPSHOT_PATH', storage_path('app/mobile-source.sqlite')),
        'backup_directory' => env('MOBILE_SYNC_BACKUP_DIR', storage_path('app/mobile-backups')),
        'maximum_bytes' => (int) env('MOBILE_SYNC_MAXIMUM_BYTES', 104857600),
    ],
];
