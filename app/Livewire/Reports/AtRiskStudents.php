<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Enums\RiskLevel;
use App\Enums\RoleName;
use App\Exports\ArrayExport;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Division;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Reports\Classes\AtRiskStudentsReport;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\RiskReportService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dedicated At-Risk Students drill-down page (/reports/at-risk).
 */
final class AtRiskStudents extends Component
{
    #[Url]
    public string $course_id = '';

    #[Url]
    public string $division_id = '';

    #[Url]
    public string $level = '';

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function export(string $format, AtRiskStudentsReport $report, ReportExportService $exports): BinaryFileResponse|StreamedResponse|null
    {
        $actor = $this->authorizeAccess();
        abort_unless($actor->can('reports.export'), 403);

        $built = $report->build([
            'course_id' => $this->course_id,
            'division_id' => $this->division_id,
            'level' => $this->level,
        ], $actor);

        if ($exports->shouldQueue(count($built['rows']))) {
            $exports->queueExport($report, [
                'course_id' => $this->course_id,
                'division_id' => $this->division_id,
                'level' => $this->level,
            ], $format, $actor);
            Toast::info('Large export queued. You will receive a notification when it is ready.', $this);

            return null;
        }

        if ($format === 'xlsx') {
            return Excel::download(
                new ArrayExport($built['headings'], $built['rows']),
                'at-risk-students-'.now()->format('Y-m-d-His').'.xlsx',
            );
        }

        $bytes = $exports->pdfBytesSync($report, $built['headings'], $built['rows'], $actor, $built['summary'] ?? []);

        return response()->streamDownload(
            static function () use ($bytes): void {
                echo $bytes;
            },
            'at-risk-students-'.now()->format('Y-m-d-His').'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function render(RiskReportService $risk): View
    {
        $actor = $this->authorizeAccess();
        $isAdmin = $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
        $deptIds = $isAdmin ? null : TimetablePolicy::hodDepartmentIds($actor);

        $courses = Course::query()
            ->when($deptIds !== null, fn (Builder $q) => $q->whereIn('department_id', $deptIds === [] ? [0] : $deptIds))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Course $c): array => [$c->id => $c->code.' — '.$c->name])
            ->all();

        $yearId = AcademicYear::current()?->id;
        $divisions = $yearId === null ? [] : Division::query()
            ->with(['course:id,code,department_id', 'semester:id,number'])
            ->where('academic_year_id', $yearId)
            ->when($deptIds !== null, fn (Builder $q) => $q->whereHas('course', fn (Builder $c) => $c->whereIn('department_id', $deptIds === [] ? [0] : $deptIds)))
            ->when($this->course_id !== '' && ctype_digit($this->course_id), fn (Builder $q) => $q->where('course_id', (int) $this->course_id))
            ->orderBy('course_id')
            ->orderBy('semester_id')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Division $d): array => [$d->id => $d->label()])
            ->all();

        $courseId = $this->course_id !== '' && isset($courses[(int) $this->course_id]) ? (int) $this->course_id : null;
        $divisionId = $this->division_id !== '' && isset($divisions[(int) $this->division_id]) ? (int) $this->division_id : null;
        $level = $this->level !== '' ? RiskLevel::tryFrom($this->level) : null;

        $result = $risk->evaluate($deptIds, $courseId, $divisionId, $level, $yearId);

        return view('livewire.reports.at-risk', [
            'rows' => $result['rows'],
            'counts' => $result['counts'],
            'courses' => $courses,
            'divisions' => $divisions,
            'levels' => RiskLevel::options(),
            'canExport' => $actor->can('reports.export'),
        ])->title('At-Risk Students');
    }

    private function authorizeAccess(): User
    {
        $this->authorize('reports.view');

        /** @var User $actor */
        $actor = auth()->user();

        abort_unless(
            $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value, RoleName::Hod->value])
            || $actor->can('attendance.override'),
            403,
        );

        return $actor;
    }
}
