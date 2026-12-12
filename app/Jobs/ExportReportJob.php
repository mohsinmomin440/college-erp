<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Reports\ReportRegistry;
use App\Services\Reports\ReportExportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Background export builder for large (>2000 row) reports (Phase 6D §6.2).
 */
final class ExportReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    /** @param  array<string, mixed>  $filters */
    public function __construct(
        public readonly string $reportKey,
        public readonly array $filters,
        public readonly string $format,
        public readonly int $userId,
    ) {}

    public function handle(ReportRegistry $registry, ReportExportService $exports): void
    {
        $user = User::query()->findOrFail($this->userId);
        $report = $registry->findOrFail($this->reportKey);

        $exports->generateQueuedExport($report, $this->filters, $this->format, $user);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Report export job failed permanently.', [
            'report_key' => $this->reportKey,
            'format' => $this->format,
            'user_id' => $this->userId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
