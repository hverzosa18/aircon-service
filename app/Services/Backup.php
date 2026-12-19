<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Zips the SQLite database (a consistent copy made with VACUUM INTO), customer
 * signatures and uploaded photos into storage/app/backups, keeping the newest N.
 * Set BACKUP_DISK to a filesystem disk (for example s3) to also copy each backup off the server.
 */
class Backup
{
    public function directory(): string
    {
        return storage_path('app'.DIRECTORY_SEPARATOR.'backups');
    }

    /** @return array{path:string, size:int, database:bool, files:int, copied_to:?string} */
    public function run(): array
    {
        File::ensureDirectoryExists($this->directory());
        $stamp = now()->format('Y-m-d-His');
        $zipPath = $this->directory()."/backup-{$stamp}.zip";

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException("Could not create {$zipPath}");
        }

        $dbCopy = null;
        $database = DB::getDriverName() === 'sqlite' ? DB::connection()->getConfig('database') : null;
        if ($database && $database !== ':memory:' && is_file($database)) {
            // A separate connection, so a consistent copy is made even while the app is busy.
            $dbCopy = $this->directory()."/db-{$stamp}.sqlite";
            (new \PDO('sqlite:'.$database))->exec("VACUUM INTO '".str_replace("'", "''", $dbCopy)."'");
            $zip->addFile($dbCopy, 'database.sqlite');
        }

        $files = 0;
        foreach (['signatures' => storage_path('app/private/signatures'), 'public' => storage_path('app/public')] as $prefix => $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            foreach (File::allFiles($dir) as $file) {
                if ($file->getFilename() === '.gitignore') {
                    continue;
                }
                $zip->addFile($file->getPathname(), $prefix.'/'.str_replace('\\', '/', $file->getRelativePathname()));
                $files++;
            }
        }

        $zip->close();
        if ($dbCopy) {
            File::delete($dbCopy);
        }

        $copiedTo = null;
        if ($disk = config('filesystems.backup_disk')) {
            $stream = fopen($zipPath, 'r');
            Storage::disk($disk)->writeStream('backups/'.basename($zipPath), $stream);
            is_resource($stream) && fclose($stream);
            $copiedTo = $disk;
        }

        $this->prune();
        Cache::forever('backup:last', now()->timestamp);

        return ['path' => $zipPath, 'size' => filesize($zipPath), 'database' => (bool) $dbCopy, 'files' => $files, 'copied_to' => $copiedTo];
    }

    public function prune(): void
    {
        $keep = max(1, (int) config('filesystems.backup_keep', 14));

        collect(File::glob($this->directory().'/backup-*.zip'))
            ->sortDesc()
            ->slice($keep)
            ->each(fn ($path) => File::delete($path));
    }
}
