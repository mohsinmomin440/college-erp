<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Exports\ArrayExport;
use App\Models\Division;
use App\Models\Exam;
use App\Models\User;
use App\Services\Exams\ResultReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Exam result reports (Module 11, §5.3): Rank list / toppers and Subject-wise
 * analysis, scoped to Admin (all) / HOD (own department), with Excel export.
 */
final class ResultReports extends Component
{
    public const TABS = ['ranks' => 'Rank list / Toppers', 'subjects' => 'Subject-wise analysis'];

    #[Url]
    public string $tab = 'ranks';

    #[Url]
    public string $exam_id = '';

    #[Url]
    public string $division_id = '';

    public function mount(): void
    {
        abort_unless($this->actor()->can('exams.manage'), 403);
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'ranks';
    }

    public function updatedExamId(): void
    {
        $this->division_id = '';
    }

    public function exportRanks(ResultReportService $reports): BinaryFileResponse
    {
        $exam = $this->selectedExam();
        abort_if($exam === null, 404);
        $data = $reports->rankList($exam, $this->divisionId($exam));

        $rows = array_map(fn (array $r): array => [
            $r['rank'],
            $r['enrollment_no'],
            $r['name'],
            $r['division'],
            $r['total_marks'],
            $r['max_marks'],
            $r['percentage'],
            $r['sgpa'],
        ], $data['rows']);

        return Excel::download(
            new ArrayExport(['Rank', 'Enrollment', 'Student', 'Division', 'Total', 'Max', 'Percentage', 'SGPA'], $rows),
            'rank-list-'.Str::slug($exam->name).'.xlsx',
        );
    }

    public function exportSubjectAnalysis(ResultReportService $reports): BinaryFileResponse
    {
        $exam = $this->selectedExam();
        abort_if($exam === null, 404);
        $data = $reports->subjectAnalysis($exam, $this->divisionId($exam));

        $rows = array_map(fn (array $r): array => [
            $r['code'],
            $r['name'],
            $r['appeared'],
            $r['absent'],
            $r['passed'],
            $r['pass_percent'] ?? '—',
            $r['average'] ?? '—',
            $r['highest'] ?? '—',
            collect($r['grades'])->map(fn (int $c, string $g): string => "{$g}:{$c}")->implode(', '),
        ], $data['rows']);

        return Excel::download(
            new ArrayExport(['Code', 'Subject', 'Appeared', 'Absent', 'Passed', 'Pass %', 'Average', 'Highest', 'Grades'], $rows),
            'subject-analysis-'.Str::slug($exam->name).'.xlsx',
        );
    }

    private function selectedExam(): ?Exam
    {
        $exams = $this->accessibleExams();

        return $exams->firstWhere('id', (int) $this->exam_id) ?? $exams->first();
    }

    /** @return Collection<int, Exam> */
    private function accessibleExams(): Collection
    {
        return Exam::query()
            ->visibleTo($this->actor())
            ->with(['academicYear:id,name', 'semester.course:id,code'])
            ->whereIn('type', ['external', 'supplementary'])
            ->orderByDesc('start_date')
            ->get();
    }

    private function divisionId(Exam $exam): ?int
    {
        if ($this->division_id === '' || ! ctype_digit($this->division_id)) {
            return null;
        }

        $exists = Division::query()
            ->where('id', (int) $this->division_id)
            ->where('academic_year_id', $exam->academic_year_id)
            ->where('semester_id', $exam->semester_id)
            ->exists();

        return $exists ? (int) $this->division_id : null;
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(ResultReportService $reports): View
    {
        $exams = $this->accessibleExams();
        $exam = $exams->firstWhere('id', (int) $this->exam_id) ?? $exams->first();

        if ($exam !== null && $this->exam_id === '') {
            $this->exam_id = (string) $exam->id;
        }

        $divisions = $exam === null
            ? []
            : Division::query()
                ->where('academic_year_id', $exam->academic_year_id)
                ->where('semester_id', $exam->semester_id)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();

        $divisionId = $exam !== null ? $this->divisionId($exam) : null;

        return view('livewire.exams.reports', [
            'tabs' => self::TABS,
            'exams' => $exams->mapWithKeys(fn (Exam $e): array => [$e->id => $e->name.' ('.$e->semester->course->code.' '.$e->semester->name.')'])->all(),
            'divisions' => $divisions,
            'exam' => $exam,
            'ranks' => $exam !== null && $this->tab === 'ranks' ? $reports->rankList($exam, $divisionId) : null,
            'analysis' => $exam !== null && $this->tab === 'subjects' ? $reports->subjectAnalysis($exam, $divisionId) : null,
        ])->title('Result Reports');
    }
}
