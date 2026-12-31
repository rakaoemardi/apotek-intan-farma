<?php

namespace Tests\Feature;

use App\Services\DatabaseBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    public function test_backup_is_verified_consistent_and_private_without_writing_source(): void
    {
        $dir = sys_get_temp_dir().'/apotek-test-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        $source = $dir.'/source.sqlite';
        $backupDir = $dir.'/snapshots';
        $originalConnection = config('database.default');
        $originalDB = config('database.connections.sqlite.database');
        try {
            $pdo = new PDO('sqlite:'.$source);
            $pdo->exec('PRAGMA journal_mode=WAL');
            $pdo->exec('CREATE TABLE inventory (name TEXT, stock INTEGER)');
            $pdo->exec("INSERT INTO inventory VALUES ('Uji', 22)");
            $before = hash_file('sha256', $source);
            config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $source,
                'apotek.backup_directory' => $backupDir, 'apotek.backup_keep' => 2]);
            DB::purge('sqlite');

            $this->artisan('apotek:backup')->assertSuccessful();
            $snapshot = glob($backupDir.'/apotek-*.sqlite')[0];
            $this->assertSame(0600, fileperms($snapshot) & 0777);
            $this->assertSame(0700, fileperms($backupDir) & 0777);
            $this->assertSame($before, hash_file('sha256', $source));
            $check = new PDO('sqlite:'.$snapshot);
            $this->assertSame('ok', $check->query('PRAGMA integrity_check')->fetchColumn());
            $this->assertSame(22, (int) $check->query('SELECT stock FROM inventory')->fetchColumn());
            unset($check);

            // A later backup includes committed changes, and only managed files are pruned.
            $pdo->exec("UPDATE inventory SET stock=23");
            file_put_contents($backupDir.'/manual.sqlite', 'not managed');
            $service = app(DatabaseBackup::class);
            $snapshot2 = $service->create();
            $snapshot3 = $service->create();
            $this->assertCount(2, glob($backupDir.'/apotek-*.sqlite'));
            $this->assertFileExists($backupDir.'/manual.sqlite');
            $this->assertFileExists($snapshot3);
            $snapshotCheck = new PDO('sqlite:'.$snapshot3);
            $this->assertSame(23, (int) $snapshotCheck->query('SELECT stock FROM inventory')->fetchColumn());
            $this->assertNotNull($service->latestTimestamp());
            unset($pdo, $snapshotCheck);
        } finally {
            DB::purge('sqlite');
            config(['database.default' => $originalConnection, 'database.connections.sqlite.database' => $originalDB]);
            File::deleteDirectory($dir);
        }
    }
}
