<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\AuthorizesApiStudent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StudentAttendanceRequest;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Services\Attendance\AttendanceReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class StudentAttendanceController extends Controller
{
    use AuthorizesApiStudent;

    public function __invoke(
        StudentAttendanceRequest $request,
        Student $student,
        AttendanceReportService $reports,
    ): JsonResponse {
        $user = $this->authorizeStudentScope($request, $student);
        abort_unless($user->can('attendance.view'), 403);

        $year = $this->resolveAcademicYear($request, $student);
        $report = $reports->forStudent($student, academicYearId: $year?->id);

        $subjects = array_map(static fn (array $row): array => [
            'subject' => [
                'id' => $row['subject_id'],
                'code' => $row['code'],
                'name' => $row['name'],
            ],
            'held' => $row['held'],
            'attended' => $row['attended'],
            'percent' => $row['percent'],
            'band' => $row['band'],
        ], $report['subjects']);

        return ApiResponse::success([
            'academic_year' => $year !== null ? ['id' => $year->id, 'name' => $year->name] : null,
            'overall' => $report['overall'],
            'subjects' => $subjects,
        ]);
    }

    private function resolveAcademicYear(StudentAttendanceRequest $request, Student $student): ?AcademicYear
    {
        $requestedId = $request->validated('academic_year_id');

        if ($requestedId !== null) {
            $yearId = (int) $requestedId;
            $enrolled = $student->enrollments()->where('academic_year_id', $yearId)->exists()
                || $student->academic_year_id === $yearId;

            if (! $enrolled) {
                throw ValidationException::withMessages([
                    'academic_year_id' => ['The student was not enrolled in the selected academic year.'],
                ]);
            }

            return AcademicYear::query()->findOrFail($yearId);
        }

        $current = AcademicYear::current();

        if ($current !== null && ($student->academic_year_id === $current->id
            || $student->enrollments()->where('academic_year_id', $current->id)->exists())) {
            return $current;
        }

        $fallbackYearId = $student->enrollments()->orderByDesc('academic_year_id')->value('academic_year_id')
            ?? $student->academic_year_id;

        return AcademicYear::query()->find($fallbackYearId);
    }
}
