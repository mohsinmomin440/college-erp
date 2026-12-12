<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Upload;
use App\Services\Core\UploadService;
use Illuminate\Console\Command;

/**
 * Prunes generated background report exports older than 7 days (Phase 6D §6.2).
 */
final class PruneExportsCommand extends Command
{
    protected $signature = 'exports:prune {--days=7 : Age in days after which export files are removed}';

    protected $description = 'Delete generated report export files and upload records older than N days';

    public function handle(UploadService $uploads): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);
        $deleted = 0;

        Upload::query()
            ->where('path', 'like', 'exports/%')
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($batch) use ($uploads, &$deleted): void {
                foreach ($batch as $upload) {
                    $uploads->deleteFiles($upload);
                    $upload->delete();
                    $deleted++;
                }
            });

        $this->info("Pruned {$deleted} expired report export(s).");

        return self::SUCCESS;
    }
}
