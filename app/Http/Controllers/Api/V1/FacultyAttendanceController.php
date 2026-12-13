<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Api\V1\Concerns\AuthorizesApiStudent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\OpenLectureRequest;
use App\Http\Requests\Api\V1\SaveAttendanceRecordsRequest;
use App\Http\Requests\Api\V1\SubmitAttendanceRequest;
use App\Http\Resources\V1\AttendanceSessionResource;
use App\Http\Resources\V1\FacultyLectureResource;
use App\Models\AttendanceSession;
use App\Models\Faculty;
use App\Models\Period;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Services\Attendance\AttendanceService;
use App\Support\ApiFormat;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

final class FacultyAttendanceController extends Controller
{
    use AuthorizesApiStudent;

    public function todayLectures(Request $request, AttendanceService $attendance): JsonResponse
    {
        $faculty = $this->facultyOrFail($request);
        $date = today();
        $lectures = $attendance->lecturesFor($faculty, $date);

        return ApiResponse::success([
            'date' => ApiFormat::date($date),
            'day_blocker' => $attendance->dayBlocker($date),
            'lectures' => FacultyLectureResource::collection($lectures)->resolve($request),
        ]);
    }

    public function openLecture(OpenLectureRequest $request, AttendanceService $attendance): JsonResponse
    {
        $faculty = $this->facultyOrFail($request);
        abort_unless($this->apiUser($request)->can('attendance.mark'), 403);
        $v = $request->validated();

        $allocation = SubjectAllocation::query()->findOrFail((int) $v['subject_allocation_id']);
        $period = Period::query()->findOrFail((int) $v['period_id']);
        $date = isset($v['date']) ? Carbon::parse((string) $v['date'])->startOfDay() : today();
        $isExtra = (bool) ($v['is_extra'] ?? false);

        $entry = isset($v['timetable_entry_id'])
            ? TimetableEntry::query()->findOrFail((int) $v['timetable_entry_id'])
            : null;

        if ($entry === null && ! $isExtra) {
            $entry = TimetableEntry::query()
                ->where('subject_allocation_id', $allocation->id)
                ->where('period_id', $period->id)
                ->on($date)
                ->first();
        }

        $session = $attendance->open($allocation, $date, $period, $faculty, $entry, $isExtra);
        $session->load($this->sessionRelations());

        return ApiResponse::success(AttendanceSessionResource::make($session)->resolve($request));
    }

    public function showSession(Request $request, AttendanceSession $session, AttendanceService $attendance): JsonResponse
    {
        $user = $this->apiUser($request);

        if (Gate::forUser($user)->denies('view', $session)) {
            abort(404);
        }

        $session->load($this->sessionRelations());
        $roster = $attendance->roster($session);
        $defaults = $attendance->defaults($session, $roster);
        $recordsByStudent = $session->records()->get(['student_id', 'via_qr'])->keyBy('student_id');

        $rosterData = $roster->map(function ($student) use ($defaults, $recordsByStudent): array {
            $status = AttendanceStatus::from($defaults[$student->id]);

            return [
                'student_id' => $student->id,
                'enrollment_no' => $student->enrollment_no,
                'name' => $student->user->name,
                'status' => ApiFormat::enum($status),
                'via_qr' => $recordsByStudent->has($student->id) && $recordsByStudent->get($student->id)->via_qr,
            ];
        })->values()->all();

        return ApiResponse::success([
            'session' => AttendanceSessionResource::make($session)->resolve($request),
            'roster' => $rosterData,
        ]);
    }

    public function saveRecords(
        SaveAttendanceRecordsRequest $request,
        AttendanceSession $session,
        AttendanceService $attendance,
    ): JsonResponse {
        $user = $this->apiUser($request);

        if (Gate::forUser($user)->denies('view', $session)) {
            abort(404);
        }

        Gate::forUser($user)->authorize('mark', $session);

        $v = $request->validated();
        $statuses = $this->mapStatuses($v['records']);
        $topic = isset($v['topic']) ? (string) $v['topic'] : null;

        $updated = $attendance->saveDraft($session, $statuses, $user, $topic);
        $updated->load($this->sessionRelations());

        return ApiResponse::success(
            AttendanceSessionResource::make($updated)->resolve($request),
            'Attendance draft saved.',
        );
    }

    public function submitSession(
        SubmitAttendanceRequest $request,
        AttendanceSession $session,
        AttendanceService $attendance,
    ): JsonResponse {
        $user = $this->apiUser($request);

        if (Gate::forUser($user)->denies('view', $session)) {
            abort(404);
        }

        Gate::forUser($user)->authorize('mark', $session);

        $v = $request->validated();
        /** @var list<array{student_id: int|string, status: string}> $records */
        $records = is_array($v['records'] ?? null) ? $v['records'] : [];
        $statuses = $this->mapStatuses($records);
        $topic = isset($v['topic']) ? (string) $v['topic'] : null;

        $submitted = $attendance->submit($session, $statuses, $user, $topic);
        $submitted->load($this->sessionRelations());

        return ApiResponse::success(
            AttendanceSessionResource::make($submitted)->resolve($request),
            'Attendance submitted.',
        );
    }

    private function facultyOrFail(Request $request): Faculty
    {
        return $this->apiUser($request)->faculty()->first()
            ?? abort(403, 'A faculty profile is required.');
    }

    /**
     * @param  list<array{student_id: int|string, status: string}>  $records
     * @return array<int, string>
     */
    private function mapStatuses(array $records): array
    {
        $statuses = [];

        foreach ($records as $row) {
            $statuses[(int) $row['student_id']] = (string) $row['status'];
        }

        return $statuses;
    }

    /** @return list<string> */
    private function sessionRelations(): array
    {
        return [
            'allocation.subject:id,code,name',
            'division.course:id,code',
            'division.semester:id,number',
            'batch:id,name',
            'period',
            'marker.user:id,name',
        ];
    }
}
