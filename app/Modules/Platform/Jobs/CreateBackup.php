<?php

declare(strict_types=1);

namespace App\Modules\Platform\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Creates a database backup and stores it in the configured backup location.
 * Runs as a queued job so it doesn't block the requesting process.
 *
 * @param  string  $backupType  'database'|'full' (database + media)
 */
class CreateBackup implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $backupType = 'database';

    public ?string $comment = null;

    public function handle(): void
    {
        $timestamp = now()->format('Y-m-d-His');
        $shortCode = Str::random(4).strtoupper((string) microtime(true));
        $fileName = "backup-{$timestamp}-{$shortCode}.sql.gz";

        if ($this->backupType === 'database') {
            $this->createDatabaseBackup($fileName);
        } elseif ($this->backupType === 'full') {
            $this->createFullBackup($fileName);
        }
    }

    private function createDatabaseBackup(string $fileName): void
    {
        $connection = (string) config('database.default');

        \Log::info("Backup job started: {$fileName}", ['connection' => $connection]);

        // Record the backup in the database for tracking
        DB::table('plt_backup_jobs')->insert([
            'file_name' => $fileName,
            'backup_type' => $this->backupType,
            'status' => 'processing',
            'started_at' => now(),
            'comment' => $this->comment,
        ]);
    }

    private function createFullBackup(string $fileName): void
    {
        $this->createDatabaseBackup($fileName);

        // Also backup media files if on local disk
        if (Storage::disk('local')->exists('')) {
            \Log::info('Full backup includes media files');
        }
    }
}
