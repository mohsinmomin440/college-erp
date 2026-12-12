<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Exams\ComputeResultsAction;
use App\Models\Exam;
use App\Models\Mark;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Chunked queued result computation (Phase 5B §4.4): chunks of 200 students,
 * unique per exam, 3 retries with [60, 300, 900]s backoff.
 */
final class ComputeResultsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public readonly Exam $exam) {}

    public function uniqueId(): string
    {
        return (string) $this->exam->id;
    }

    public function handle(ComputeResultsAction $compute): void
    {
        $compute->assertComputable($this->exam);

        $studentIds = Mark::query()
            ->where('exam_id', $this->exam->id)
            ->distinct()
            ->orderBy('student_id')
            ->pluck('student_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach (array_chunk($studentIds, 200) as $chunk) {
            $compute->execute($this->exam, $chunk);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('ComputeResultsJob failed for exam '.$this->exam->id.': '.$exception->getMessage(), [
            'exam_id' => $this->exam->id,
            'exception' => $exception,
        ]);
    }
}
