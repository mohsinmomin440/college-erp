<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\RoleName;
use App\Enums\SessionStatus;
use App\Exceptions\Domain\AttendanceException;
use App\Livewire\Attendance\MarkSession;
use App\Livewire\Attendance\TodayLectures;
use App\Models\AttendanceOverride;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Services\Accounts\AccountService;
use App\Services\Attendance\AttendanceService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    $this->s = attendanceSetup();
    $this->service = app(AttendanceService::class);
    $this->open = fn (?Carbon $date = null) => $this->service->open($this->s->allocation, $date ?? today(), $this->s->period, $this->s->teacher->faculty, $this->s->entry);
});

it('lists today\'s lectures and opens a session from the timetable', function (): void {
    Livewire::actingAs($this->s->teacher)->test(TodayLectures::class)
        ->assertSee('CS101')->assertSee('Take attendance')
        ->call('open', $this->s->entry->id)
        ->assertRedirect(route('attendance.session', AttendanceSession::query()->sole()));
});

it('marks everyone present by default and saves the exceptions', function (): void {
    $session = ($this->open)();
    [$a, $b, $c] = $this->s->students->all();

    Livewire::actingAs($this->s->teacher)->test(MarkSession::class, ['session' => $session])
        ->assertSet("statuses.{$a->id}", 'present')
        ->set("statuses.{$b->id}", 'absent')->set("statuses.{$c->id}", 'late')
        ->set('topic', 'Loops')
        ->call('submit')->assertDispatched('toast', type: 'success');

    expect(AttendanceRecord::query()->pluck('status', 'student_id')->map->value->all())
        ->toEqual([$a->id => 'present', $b->id => 'absent', $c->id => 'late'])
        ->and($session->fresh()->submitted_at)->not->toBeNull()
        ->and($session->fresh()->topic)->toBe('Loops');
});

it('updates rather than duplicates on a second submit (mandatory 2)', function (): void {
    $session = ($this->open)();
    $student = $this->s->students->first();

    $this->service->submit($session, [], $this->s->teacher);
    $this->service->submit($session, [$student->id => 'absent'], $this->s->teacher);
    $again = ($this->open)(); // opening again returns the same session

    expect($again->id)->toBe($session->id)
        ->and(AttendanceSession::query()->count())->toBe(1)
        ->and(AttendanceRecord::query()->count())->toBe(3)
        ->and(AttendanceRecord::query()->where('student_id', $student->id)->value('status'))->toBe(AttendanceStatus::Absent);
});

it('bulk actions set all, invert, and keep leave', function (): void {
    $session = ($this->open)();
    [$a, $b] = $this->s->students->all();

    Livewire::actingAs($this->s->teacher)->test(MarkSession::class, ['session' => $session])
        ->set("statuses.{$b->id}", 'leave')
        ->call('setAll', 'absent')->assertSet("statuses.{$a->id}", 'absent')->assertSet("statuses.{$b->id}", 'leave')
        ->call('invert')->assertSet("statuses.{$a->id}", 'present')->assertSet("statuses.{$b->id}", 'leave');
});

it('keeps faculty B out of faculty A\'s attendance (mandatory 1)', function (): void {
    $session = ($this->open)();
    $other = facultyIn($this->s->department);

    $this->actingAs($other)->get(route('attendance.session', $session))->assertForbidden();
    expect(fn () => $this->service->open($this->s->allocation, today(), $this->s->period, $other->faculty, $this->s->entry))->toThrow(AttendanceException::class);
    expect($other->can('mark', $session))->toBeFalse();

    $this->flushSession();
    $this->actingAs($this->s->teacher)->get(route('attendance.session', $session))->assertOk();
});

it('refuses future dates, holidays, Sundays and lectures outside the timetable', function (): void {
    Holiday::factory()->create(['academic_year_id' => $this->s->year->id, 'date' => '2026-12-02', 'title' => 'Founders Day']);

    expect(fn () => ($this->open)(Carbon::parse('2026-12-16')))->toThrow(AttendanceException::class, 'future')
        ->and(fn () => ($this->open)(Carbon::parse('2026-12-02')))->toThrow(AttendanceException::class, 'Founders Day')
        ->and(fn () => ($this->open)(Carbon::parse('2026-12-06')))->toThrow(AttendanceException::class, 'Sunday')
        ->and(fn () => ($this->open)(Carbon::parse('2026-12-08')))->toThrow(AttendanceException::class, 'not in the timetable'); // a Tuesday

    $extra = $this->service->open($this->s->allocation, Carbon::parse('2026-12-08'), $this->s->period, $this->s->teacher->faculty, null, isExtra: true);
    expect($extra->is_extra)->toBeTrue()->and($extra->timetable_entry_id)->toBeNull();
});

it('locks after the edit window: faculty blocked, HOD override needs a reason and is logged (mandatory 3)', function (): void {
    $session = ($this->open)();
    $this->service->submit($session, [], $this->s->teacher);
    $student = $this->s->students->first();
    $record = AttendanceRecord::query()->where('student_id', $student->id)->sole();

    $this->travel(49)->hours();
    expect($this->service->lockExpired())->toBe(1)
        ->and($session->fresh()->status)->toBe(SessionStatus::Locked);
    expect(fn () => $this->service->submit($session->fresh(), [$student->id => 'absent'], $this->s->teacher))->toThrow(AttendanceException::class, 'locked');

    $hod = hodOf($this->s->department);
    Livewire::actingAs($hod)->test(MarkSession::class, ['session' => $session])
        ->set("overrideStatus.{$record->id}", 'absent')
        ->call('override', $record->id)->assertHasErrors('overrideReason')
        ->set('overrideReason', 'Left after roll call')
        ->call('override', $record->id)->assertHasNoErrors();

    $log = AttendanceOverride::query()->sole();
    expect($record->fresh()->status)->toBe(AttendanceStatus::Absent)
        ->and($log->old_status)->toBe(AttendanceStatus::Present)
        ->and($log->reason)->toBe('Left after roll call')
        ->and($log->changed_by)->toBe($hod->id);

    Livewire::actingAs($this->s->teacher)->test(MarkSession::class, ['session' => $session])->call('override', $record->id)->assertForbidden();
    Livewire::actingAs(hodOf(Department::factory()->create()))->test(MarkSession::class, ['session' => $session])->assertForbidden();
});

it('treats a session past the window as locked even before the nightly job', function (): void {
    $session = ($this->open)();
    $this->travel(49)->hours();

    expect($this->service->isEditable($session->fresh()))->toBeFalse();
});

it('pre-marks students with approved leave', function (): void {
    $student = $this->s->students->first();
    LeaveRequest::factory()->create(['student_id' => $student->id, 'from_date' => '2026-12-08', 'to_date' => '2026-12-10', 'status' => LeaveStatus::Approved]);
    LeaveRequest::factory()->create(['student_id' => $this->s->students->last()->id, 'from_date' => '2026-12-09', 'to_date' => '2026-12-09', 'status' => LeaveStatus::Pending]);

    $session = ($this->open)();
    $defaults = $this->service->defaults($session, $this->service->roster($session));

    expect($defaults[$student->id])->toBe('leave')
        ->and($defaults[$this->s->students->last()->id])->toBe('present');
});

it('handles a session with no students', function (): void {
    Student::query()->update(['division_id' => null]);
    $session = ($this->open)();

    $this->service->submit($session, [], $this->s->teacher);
    expect($session->fresh()->submitted_at)->not->toBeNull()->and(AttendanceRecord::query()->count())->toBe(0);
});

it('refuses statuses for students not on the roll', function (): void {
    $session = ($this->open)();
    $stranger = Student::factory()->create();

    expect(fn () => $this->service->submit($session, [$stranger->id => 'present'], $this->s->teacher))->toThrow(AttendanceException::class, 'not on this class list');
});

it('blocks deactivating a faculty member with an unsubmitted session', function (): void {
    ($this->open)();

    expect(app(AccountService::class)->deactivationBlockers($this->s->teacher))->toHaveCount(1);
});

it('lets admins see every session and HODs only their department', function (): void {
    ($this->open)();
    $this->actingAs(userWithRole(RoleName::Admin))->get(route('attendance.sessions'))->assertOk()->assertSee('CS101');
    $this->flushSession();
    $this->actingAs(hodOf(Department::factory()->create()))->get(route('attendance.sessions'))->assertOk()->assertDontSee('CS101');
    $this->flushSession();
    $this->actingAs(userWithRole(RoleName::Accountant))->get(route('attendance.sessions'))->assertForbidden();
});
