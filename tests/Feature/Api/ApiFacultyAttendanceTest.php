<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\RoleName;
use App\Enums\SessionStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\Period;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\SubstitutionService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

beforeEach(fn () => seedRoles());

function facultyTokenRequest(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

it('blocks student and parent tokens from faculty attendance endpoints with 403', function () {
    $setup = attendanceSetup(students: 1);
    $stuToken = $setup->students[0]->user->createToken('stu', ['student:read'])->plainTextToken;
    $parUser = userWithRole(RoleName::Parent);
    $parToken = $parUser->createToken('par', ['parent:read'])->plainTextToken;

    foreach ([$stuToken, $parToken] as $token) {
        facultyTokenRequest($token)->getJson('/api/v1/faculty/lectures/today')->assertForbidden();
        facultyTokenRequest($token)->postJson('/api/v1/faculty/lectures/open', [
            'subject_allocation_id' => $setup->allocation->id,
            'period_id' => $setup->period->id,
        ])->assertForbidden();
    }
});

it('lists today lectures including substitutions, opens idempotently, saves draft without duplicates, and submits', function () {
    $setup = attendanceSetup(students: 3);
    $teacherToken = $setup->teacher->createToken('fac', ['faculty:read', 'faculty:attendance'])->plainTextToken;

    // Substituted extra lecture for teacher from another faculty
    $otherFaculty = facultyIn($setup->department);
    $period2 = Period::factory()->create(['name' => 'P2', 'start_time' => '10:00', 'end_time' => '11:00']);
    $sub2 = Subject::factory()->create(['course_id' => $setup->course->id, 'semester_id' => $setup->semester->id, 'code' => 'CS102']);
    $alloc2 = SubjectAllocation::factory()->create([
        'division_id' => $setup->division->id,
        'faculty_id' => $otherFaculty->faculty->id,
        'subject_id' => $sub2->id,
    ]);
    $entry2 = TimetableEntry::factory()->create([
        'subject_allocation_id' => $alloc2->id,
        'period_id' => $period2->id,
        'day_of_week' => $setup->entry->day_of_week,
    ]);
    $subSession = app(SubstitutionService::class)->assign($entry2, today(), $setup->teacher->faculty, hodOf($setup->department));

    $todayRes = $this->withToken($teacherToken)
        ->getJson('/api/v1/faculty/lectures/today')
        ->assertOk()
        ->assertJsonCount(2, 'data.lectures')
        ->assertJsonPath('data.lectures.0.state', 'not_started')
        ->assertJsonPath('data.lectures.1.session_id', $subSession->id)
        ->assertJsonPath('data.lectures.1.state', 'draft')
        ->assertJsonPath('data.lectures.1.is_substitution', true);

    expect($todayRes->json('data.lectures.0.subject.code'))->toBe('CS101');

    // Open twice -> same session (idempotent)
    $openPayload = [
        'subject_allocation_id' => $setup->allocation->id,
        'period_id' => $setup->period->id,
        'timetable_entry_id' => $setup->entry->id,
    ];
    $sessionId1 = $this->withToken($teacherToken)->postJson('/api/v1/faculty/lectures/open', $openPayload)
        ->assertOk()
        ->assertJsonPath('data.state', 'draft')
        ->json('data.id');
    $sessionId2 = $this->withToken($teacherToken)->postJson('/api/v1/faculty/lectures/open', $openPayload)
        ->assertOk()
        ->json('data.id');

    expect($sessionId1)->toBe($sessionId2)
        ->and(AttendanceSession::query()->where('subject_allocation_id', $setup->allocation->id)->count())->toBe(1);

    // Get roster
    $this->withToken($teacherToken)
        ->getJson("/api/v1/attendance-sessions/{$sessionId1}")
        ->assertOk()
        ->assertJsonCount(3, 'data.roster');

    // Save draft twice -> updates, zero duplicates (mandatory test 2), submitted_at stays null
    $this->withToken($teacherToken)->putJson("/api/v1/attendance-sessions/{$sessionId1}/records", [
        'topic' => 'Arrays',
        'records' => [
            ['student_id' => $setup->students[0]->id, 'status' => 'present'],
            ['student_id' => $setup->students[1]->id, 'status' => 'absent'],
            ['student_id' => $setup->students[2]->id, 'status' => 'late'],
        ],
    ])->assertOk()->assertJsonPath('data.state', 'draft');

    $this->withToken($teacherToken)->putJson("/api/v1/attendance-sessions/{$sessionId1}/records", [
        'topic' => 'Linked Lists',
        'records' => [
            ['student_id' => $setup->students[0]->id, 'status' => 'absent'],
            ['student_id' => $setup->students[1]->id, 'status' => 'present'],
            ['student_id' => $setup->students[2]->id, 'status' => 'present'],
        ],
    ])->assertOk()->assertJsonPath('data.topic', 'Linked Lists');

    expect(AttendanceRecord::query()->where('session_id', $sessionId1)->count())->toBe(3)
        ->and(AttendanceSession::query()->findOrFail($sessionId1)->submitted_at)->toBeNull();

    // Student not on roster -> 422
    $outsider = Student::factory()->create();
    $this->withToken($teacherToken)->putJson("/api/v1/attendance-sessions/{$sessionId1}/records", [
        'records' => [
            ['student_id' => $outsider->id, 'status' => 'present'],
        ],
    ])->assertUnprocessable();

    // Submit -> submitted_at set & state becomes submitted
    $this->withToken($teacherToken)->postJson("/api/v1/attendance-sessions/{$sessionId1}/submit", [])
        ->assertOk()
        ->assertJsonPath('data.state', 'submitted');

    expect(AttendanceRecord::query()->where('session_id', $sessionId1)->where('student_id', $setup->students[0]->id)->value('status'))
        ->toBe(AttendanceStatus::Absent);
});

it('enforces batch-aware roster, Faculty A vs Faculty B isolation (mandatory test 1), and lock/edit-window rules', function () {
    $setup = attendanceSetup(students: 2);
    $batch = Batch::factory()->create(['division_id' => $setup->division->id, 'name' => 'Lab-1']);
    $setup->students[0]->batches()->attach($batch->id);

    $labSub = Subject::factory()->create(['course_id' => $setup->course->id, 'semester_id' => $setup->semester->id, 'code' => 'CS103P']);
    $labAlloc = SubjectAllocation::factory()->create([
        'division_id' => $setup->division->id,
        'batch_id' => $batch->id,
        'faculty_id' => $setup->teacher->faculty->id,
        'subject_id' => $labSub->id,
    ]);
    $period2 = Period::factory()->create(['name' => 'P2', 'start_time' => '10:00', 'end_time' => '11:00']);
    $labSession = app(AttendanceService::class)->open($labAlloc, today(), $period2, $setup->teacher->faculty, isExtra: true);

    $teacherToken = $setup->teacher->createToken('fac-a', ['faculty:read', 'faculty:attendance'])->plainTextToken;
    $otherFaculty = facultyIn($setup->department);
    $otherToken = $otherFaculty->createToken('fac-b', ['faculty:read', 'faculty:attendance'])->plainTextToken;
    $hodToken = hodOf($setup->department)->createToken('hod', ['faculty:read', 'faculty:attendance'])->plainTextToken;

    // Batch-aware roster has only student[0], and student[1] is rejected with 422
    facultyTokenRequest($teacherToken)->getJson("/api/v1/attendance-sessions/{$labSession->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.roster')
        ->assertJsonPath('data.roster.0.student_id', $setup->students[0]->id);

    facultyTokenRequest($teacherToken)->putJson("/api/v1/attendance-sessions/{$labSession->id}/records", [
        'records' => [['student_id' => $setup->students[1]->id, 'status' => 'present']],
    ])->assertUnprocessable();

    // Faculty B cannot see/touch Faculty A's session -> 404 (mandatory test 1)
    facultyTokenRequest($otherToken)->getJson("/api/v1/attendance-sessions/{$labSession->id}")->assertNotFound();
    facultyTokenRequest($otherToken)->putJson("/api/v1/attendance-sessions/{$labSession->id}/records", [
        'records' => [['student_id' => $setup->students[0]->id, 'status' => 'present']],
    ])->assertNotFound();
    facultyTokenRequest($otherToken)->postJson("/api/v1/attendance-sessions/{$labSession->id}/submit", [])->assertNotFound();

    // HOD can view department session, but cannot mark -> 403
    facultyTokenRequest($hodToken)->getJson("/api/v1/attendance-sessions/{$labSession->id}")->assertOk();
    facultyTokenRequest($hodToken)->putJson("/api/v1/attendance-sessions/{$labSession->id}/records", [
        'records' => [['student_id' => $setup->students[0]->id, 'status' => 'present']],
    ])->assertForbidden();

    // Past edit window (48h) -> same lock behavior as web (422)
    $this->travelTo(Carbon::parse('2026-12-12 09:30:00'));
    facultyTokenRequest($teacherToken)->putJson("/api/v1/attendance-sessions/{$labSession->id}/records", [
        'records' => [['student_id' => $setup->students[0]->id, 'status' => 'present']],
    ])->assertUnprocessable();
    facultyTokenRequest($teacherToken)->postJson("/api/v1/attendance-sessions/{$labSession->id}/submit", [])
        ->assertUnprocessable();

    // Explicitly locked session -> 422
    $labSession->forceFill(['status' => SessionStatus::Locked, 'locked_at' => now()])->save();
    facultyTokenRequest($teacherToken)->putJson("/api/v1/attendance-sessions/{$labSession->id}/records", [
        'records' => [['student_id' => $setup->students[0]->id, 'status' => 'present']],
    ])->assertUnprocessable();
});
