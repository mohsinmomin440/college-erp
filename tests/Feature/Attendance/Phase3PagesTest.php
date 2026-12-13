<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\AttendanceSession;
use App\Models\LeaveRequest;
use App\Models\Room;
use App\Models\Student;
use App\Models\TimetableEntry;
use App\Models\User;
use Database\Seeders\AcademicDemoSeeder;
use Database\Seeders\AttendanceDemoSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\GradeScaleSeeder;
use Database\Seeders\PeriodSeeder;
use Database\Seeders\StudentDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-12-09 09:30:00'));
    $this->seed([DemoUserSeeder::class, GradeScaleSeeder::class, PeriodSeeder::class, AcademicDemoSeeder::class, StudentDemoSeeder::class, AttendanceDemoSeeder::class]);
});

it('seeds a conflict-free timetable, two weeks of attendance and a leave, once', function (): void {
    $this->seed(AttendanceDemoSeeder::class);

    expect(TimetableEntry::query()->count())->toBeGreaterThanOrEqual(12)
        ->and(AttendanceSession::query()->whereNull('submitted_at')->count())->toBe(0)
        ->and(AttendanceSession::query()->count())->toBeGreaterThan(10)
        ->and(LeaveRequest::query()->count())->toBe(1);
});

it('renders every timetable, attendance and leave page for a super admin', function (): void {
    $admin = userWithRole(RoleName::SuperAdmin);
    $entry = TimetableEntry::query()->firstOrFail();

    foreach ([
        route('timetable.index', ['division' => $entry->division_id]),
        route('timetable.view', ['mode' => 'faculty', 'id' => $entry->faculty_id]),
        route('timetable.view', ['mode' => 'room', 'id' => Room::query()->value('id')]),
        route('timetable.view', ['mode' => 'division', 'id' => $entry->division_id]),
        route('attendance.sessions'),
        route('attendance.session', AttendanceSession::query()->firstOrFail()),
        route('attendance.substitutions'),
        route('attendance.reports', ['division_id' => $entry->division_id]),
        route('attendance.reports', ['tab' => 'shortage']),
        route('attendance.reports', ['tab' => 'compliance']),
        route('attendance.student', Student::query()->firstOrFail()),
        route('leave.approvals'),
        route('notifications'),
    ] as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }
});

it('renders the demo faculty, student and parent pages', function (): void {
    $faculty = User::query()->where('email', 'faculty@demo.test')->sole();
    $student = User::query()->where('email', 'student@demo.test')->sole();
    $parent = User::query()->where('email', 'parent@demo.test')->sole();

    $this->actingAs($faculty)->get(route('attendance.index'))->assertOk()->assertSee('Lecture');
    $this->actingAs($faculty)->get(route('attendance.reports'))->assertOk();
    $this->actingAs($faculty)->followingRedirects()->get(route('timetable.me'))->assertOk()->assertSee('Workload');
    $this->flushSession();

    $this->actingAs($student)->followingRedirects()->get(route('attendance.me'))->assertOk()->assertSee('Subject-wise');
    $this->actingAs($student)->get(route('leave.index'))->assertOk()->assertSee('Pending');
    $this->actingAs($student)->followingRedirects()->get(route('timetable.me'))->assertOk();
    $this->flushSession();

    $this->actingAs($parent)->get(route('attendance.student', $student->student))->assertOk();
    $this->actingAs($parent)->get(route('notifications'))->assertOk();
});
