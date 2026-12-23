<?php

namespace App\Console\Commands;

use App\Services\EventNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Saves the database and uploaded files as one dated pair, then removes old pairs (final audit M-09). */
class BackUpEventia extends Command
{
    protected $signature = 'eaes:backup';

    protected $description = 'Back up the PostgreSQL database and uploaded files, and check that the database file is readable.';

    public function handle(EventNotificationService $notifications): int
    {
        $directory = (string) config('services.eaes.backup.path');
        $base = $directory.DIRECTORY_SEPARATOR.'eventia-'.now()->format('Ymd-His');

        try {
            File::ensureDirectoryExists($directory, 0700);
            $this->dumpDatabase($base.'.dump');
            $this->archiveUploads($base.'-files.zip');
        } catch (Throwable $exception) {
            File::delete([$base.'.dump', $base.'-files.zip']);
            report($exception);
            $this->error('Backup failed: '.$exception->getMessage());
            $notifications->notifyOsaOfSystemProblem('backup', ['The automatic backup failed. The most recent backup may be out of date.']);

            return self::FAILURE;
        }

        // Old copies go only after a new one is safely stored.
        $this->removeOldBackups($directory);
        $this->info("Backup saved: {$base}.dump and {$base}-files.zip");

        return self::SUCCESS;
    }

    private function dumpDatabase(string $file): void
    {
        $database = config('database.connections.'.config('database.default'));
        if (($database['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('Backups need a PostgreSQL database.');
        }

        $this->runTool('pg_dump', [
            '--format=custom', '--no-owner', '--no-password',
            '--host='.$database['host'], '--port='.$database['port'], '--username='.$database['username'],
            '--file='.$file, $database['database'],
        ], filled($database['password']) ? ['PGPASSWORD' => $database['password']] : []);

        if (! str_contains($this->runTool('pg_restore', ['--list', $file]), 'TABLE DATA')) {
            throw new RuntimeException('The database backup could not be read back.');
        }
    }

    /**
     * @param  list<string>  $arguments
     * @param  array<string, string>  $environment
     */
    private function runTool(string $program, array $arguments, array $environment = []): string
    {
        $binaries = config('services.eaes.backup.postgres_bin');
        $result = Process::timeout(1800)->env($environment)
            ->run([filled($binaries) ? rtrim($binaries, '/\\').DIRECTORY_SEPARATOR.$program : $program, ...$arguments]);

        if ($result->failed()) {
            throw new RuntimeException("{$program} failed: ".trim($result->errorOutput()));
        }

        return $result->output();
    }

    private function archiveUploads(string $file): void
    {
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('The uploaded files archive could not be created.');
        }

        $root = storage_path('app');
        $zip->addEmptyDir('app');
        foreach (File::allFiles($root) as $upload) {
            $relative = str_replace('\\', '/', $upload->getRelativePathname());
            if (! str_starts_with($relative, 'private/livewire-tmp/')) {
                $zip->addFile($upload->getPathname(), 'app/'.$relative);
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException('The uploaded files archive could not be saved.');
        }
    }

    private function removeOldBackups(string $directory): void
    {
        $cutoff = now()->subDays(max(1, (int) config('services.eaes.backup.keep_days')))->getTimestamp();

        foreach (File::files($directory) as $file) {
            if (preg_match('/^eventia-\d{8}-\d{6}(\.dump|-files\.zip)$/', $file->getFilename()) && $file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
            }
        }
    }
}
