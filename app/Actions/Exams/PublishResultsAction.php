<?php

declare(strict_types=1);

namespace App\Actions\Exams;

use App\Enums\ExamStatus;
use App\Enums\MarkStatus;
use App\Events\ResultsPublished;
use App\Exceptions\Domain\ExamException;
use App\Models\Exam;
use App\Models\Mark;
use App\Models\MarkSheet;
use App\Models\Result;
use App\Models\Student;
use App\Models\User;
use App\Services\Dashboard\DashboardCache;
use App\Services\Exams\CgpaSnapshotService;
use App\Services\Exams\MarksService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Admin-only result publication (Module 11, §4.5).
 * Checks verified sheets, no missing roster students, and fresh computation;
 * locks marks/sheets/exam as Published, updates CGPA snapshots, and dispatches
 * ResultsPublished after commit.
 */
final class PublishResultsAction
{
    public function __construct(
        private readonly MarksService $marks,
        private readonly CgpaSnapshotService $cgpa,
        private readonly ComputeResultsAction $compute,
    ) {}

    /**
     * @throws ExamException
     */
    public function execute(Exam $exam, User $actor): int
    {
        $publishedCount = DB::transaction(function () use ($exam, $actor): int {
            /** @var Exam $locked */
            $locked = Exam::query()->with('semester')->whereKey($exam->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ExamStatus::Published) {
                return 0;
            }

            if (! $locked->type->producesResult()) {
                throw new ExamException('Only External and Supplementary exams can be published.');
            }

            if ($locked->status !== ExamStatus::Verification) {
                throw new ExamException('Exam must be in Verification status before results can be published.');
            }

            $sheets = MarkSheet::query()
                ->with(['subject:id,code', 'division:id,name', 'exam:id,academic_year_id,semester_id,type'])
                ->where('exam_id', $locked->id)
                ->lockForUpdate()
                ->get();

            if ($sheets->isEmpty()) {
                throw new ExamException('No mark sheets exist for this exam.');
            }

            $unverified = $sheets->filter(fn (MarkSheet $s): bool => $s->status !== MarkStatus::Verified);

            if ($unverified->isNotEmpty()) {
                $labels = $unverified->take(5)->map(fn (MarkSheet $s): string => $s->subject->code.' '.$s->division->name)->implode(', ');

                throw new ExamException('Every mark sheet must be Verified before publishing. Pending: '.$labels);
            }

            foreach ($sheets as $sheet) {
                $missing = $this->marks->missingRosterStudents($sheet);

                if ($missing !== []) {
                    $list = implode(', ', array_map(fn (Student $s): string => $s->enrollment_no, array_slice($missing, 0, 5)));

                    throw new ExamException('Missing marks for roster student(s) in '.$sheet->subject->code.' '.$sheet->division->name.': '.$list);
                }
            }

            $expectedStudentIds = $this->marks->resultStudentIds($locked);

            // A student dropped after the last compute must not get a published result.
            $this->compute->pruneStale($locked, $expectedStudentIds);

            $results = Result::query()
                ->where('exam_id', $locked->id)
                ->lockForUpdate()
                ->get();

            $computedStudentIds = $results->pluck('student_id')->map(fn ($id): int => (int) $id)->all();

            if (array_diff($expectedStudentIds, $computedStudentIds) !== []) {
                throw new ExamException('Some students do not have computed results yet. Re-run compute before publishing.');
            }

            $latestMarkAt = $this->marks->latestMarkTimestamp($locked);
            $earliestCompute = $results->min('computed_at');

            if ($latestMarkAt !== null && $earliestCompute !== null) {
                $computedCarbon = $earliestCompute instanceof Carbon ? $earliestCompute : Carbon::parse((string) $earliestCompute);

                if ($computedCarbon->lt($latestMarkAt)) {
                    throw new ExamException('Marks were changed after the last calculation. Please re-run compute before publishing.');
                }
            }

            $publishedAt = now();

            Result::query()
                ->where('exam_id', $locked->id)
                ->whereNull('published_at')
                ->update(['published_at' => $publishedAt]);

            MarkSheet::query()
                ->where('exam_id', $locked->id)
                ->update(['status' => MarkStatus::Published->value]);

            Mark::query()
                ->where('exam_id', $locked->id)
                ->update(['status' => MarkStatus::Published->value]);

            $locked->forceFill(['status' => ExamStatus::Published])->save();

            foreach ($results as $result) {
                $this->cgpa->refreshFromSemester($result->student_id, $locked->semester, $locked);
            }

            activity('audit')->performedOn($locked)->causedBy($actor)->event('published')
                ->withProperties(['results_count' => $results->count()])
                ->log('Exam results published');

            return $results->count();
        });

        if ($publishedCount > 0) {
            DashboardCache::invalidate('admin', 'hod');
            ResultsPublished::dispatch($exam->refresh());
        } else {
            $exam->refresh();
        }

        return $publishedCount;
    }
}
