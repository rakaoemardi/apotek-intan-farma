<?php

return [
    // Keep snapshots out of public/ and storage/app/public. Never commit them.
    'backup_directory' => env('APOTEK_BACKUP_DIRECTORY', storage_path('app/private/apotek-backups')),
    'backup_keep' => (int) env('APOTEK_BACKUP_KEEP', 30),
];
