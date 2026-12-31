<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'apotek:backup';
    protected $description = 'Buat backup SQLite privat yang konsisten dan periksa integritasnya.';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $path = $backup->create();
            $this->info('Backup berhasil dan terverifikasi: '.basename($path));
            return self::SUCCESS;
        } catch (Throwable $exception) {
            // Report error privately; never print DB paths or connection secrets to the public UI.
            report($exception);
            $this->error('Backup gagal: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
