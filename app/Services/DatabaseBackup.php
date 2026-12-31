<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseBackup
{
    private const FILE_PATTERN = '/^apotek-\d{8}-\d{6}-[a-f0-9]{12}\.sqlite$/D';

    public function create(): string
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Backup otomatis ini hanya mendukung SQLite.');
        }
        $source = realpath($connection->getDatabaseName());
        if (!$source || !is_file($source)) {
            throw new RuntimeException('Database SQLite berbasis file tidak ditemukan.');
        }

        $directory = $this->directory(true);
        $previousUmask = umask(0077);
        $lock = null;
        $temporary = null;
        try {
            $lockPath = $directory.'/.backup.lock';
            if (is_link($lockPath)) {
                throw new RuntimeException('Lock backup tidak valid.');
            }
            $lock = fopen($lockPath, 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Backup lain sedang berlangsung.');
            }

            $suffix = bin2hex(random_bytes(6));
            $name = 'apotek-'.now()->format('Ymd-His').'-'.$suffix.'.sqlite';
            $final = $directory.'/'.$name;
            $temporary = $directory.'/.'.$name.'.partial';

            // SQLite takes an internally consistent snapshot, including committed WAL data.
            // The source connection is explicitly read-only; no migration/checkpoint is run.
            $pdo = new PDO('sqlite:'.$source, null, null, [
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->exec('PRAGMA busy_timeout=10000');
            $pdo->exec('VACUUM INTO '.$pdo->quote($temporary));
            unset($pdo);
            chmod($temporary, 0600);

            $verify = new PDO('sqlite:'.$temporary, null, null, [
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $result = $verify->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN);
            unset($verify);
            if ($result !== ['ok']) {
                throw new RuntimeException('Snapshot tidak lolos pemeriksaan integritas.');
            }
            if (!rename($temporary, $final)) {
                throw new RuntimeException('Gagal menyelesaikan file backup.');
            }
            $temporary = null;

            // Prune only this application's successfully named snapshots, after a valid new one.
            $keep = max(1, min(365, (int) config('apotek.backup_keep', 30)));
            $backups = array_values(array_filter($this->files($directory), fn ($path) => $path !== $final));
            foreach (array_slice($backups, $keep - 1) as $old) {
                if (!is_link($old) && !unlink($old)) {
                    throw new RuntimeException('Backup baru dibuat, tetapi retensi backup lama gagal.');
                }
            }
            return $final;
        } finally {
            if ($temporary && is_file($temporary)) {
                @unlink($temporary);
            }
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            umask($previousUmask);
        }
    }

    public function latestTimestamp(): ?int
    {
        try {
            $directory = $this->directory(false);
            $latest = $this->files($directory)[0] ?? null;
            return $latest ? (filemtime($latest) ?: null) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function directory(bool $create): string
    {
        $path = (string) config('apotek.backup_directory');
        if ($path === '' || !str_starts_with($path, DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Direktori backup harus berupa path absolut privat.');
        }
        // Resolve a pre-existing ancestor before creating anything; reject public and DB directories.
        $ancestor = $path;
        while (!file_exists($ancestor) && dirname($ancestor) !== $ancestor) {
            $ancestor = dirname($ancestor);
        }
        $resolved = realpath($ancestor);
        $publicRoots = array_filter([realpath(public_path()), realpath(storage_path('app/public')), realpath(database_path())]);
        if (!$resolved || $resolved === DIRECTORY_SEPARATOR || in_array('..', explode(DIRECTORY_SEPARATOR, $path), true)) {
            throw new RuntimeException('Direktori backup tidak valid.');
        }
        $candidate = $resolved.substr($path, strlen($ancestor));
        foreach ($publicRoots as $root) {
            if ($candidate === $root || str_starts_with($candidate, $root.DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Backup tidak boleh diletakkan di folder publik atau database.');
            }
        }
        // Refuse symlink at the destination itself (including dangling links).
        if (is_link($path)) {
            throw new RuntimeException('Direktori backup tidak boleh berupa symlink.');
        }
        if (!is_dir($path)) {
            if (!$create || !mkdir($path, 0700, true)) {
                throw new RuntimeException('Direktori backup belum tersedia.');
            }
        }
        $actual = realpath($path);
        foreach ($publicRoots as $root) {
            if ($actual === $root || str_starts_with($actual, $root.DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Direktori backup tidak privat.');
            }
        }
        if ($create) {
            // Do not chmod arbitrary user-selected existing directories; require restrictive permissions.
            if ((fileperms($actual) & 0077) !== 0) {
                throw new RuntimeException('Direktori backup harus memiliki izin 0700.');
            }
        }
        return $actual;
    }

    private function files(string $directory): array
    {
        $files = array_values(array_filter(glob($directory.'/apotek-*.sqlite') ?: [], fn ($path) =>
            !is_link($path) && is_file($path) && preg_match(self::FILE_PATTERN, basename($path))));
        usort($files, fn ($a, $b) => (filemtime($b) <=> filemtime($a)) ?: strcmp($b, $a));
        return $files;
    }
}
