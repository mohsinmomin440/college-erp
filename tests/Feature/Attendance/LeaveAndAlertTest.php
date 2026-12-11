<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\RoleName;
use App\Enums\SessionStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\AttendanceException;
use App\Jobs\CheckAttendanceShortageJob;
use App\Livewire\Account\Notifications as NotificationsPage;
use App\Livewire\Leave\LeaveApprovals;
use App\Livewire\Leave\MyLeave;
use App\Models\AttendanceAlertLog;
use App\Models\AttendanceOverride;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Guardian;
use App\Models\LeaveRequest;
use App\Notifications\AttendanceShortageNotification;
use App\Notifications\LeaveDecidedNotification;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\LeaveService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    $this->s = attendanceSetup();
    $this->student = $this->s->students->first();
    $this->student->user->forceFill(['status' => UserStatus::Active, 'email' => 'kid@example.com'])->save();
    $this->leaves = app(LeaveService::class);
    $this->attendance = app(AttendanceService::class);
    $this->apply = fn (string $from, string $to) => $this->leaves->apply($this->student, Carbon::parse($from), Carbon::parse($to), LeaveType::Medical, 'Viral fever');
});

// ── Applying ───────────────────────────────────────────────────────────────

it('lets a student apply with a certificate', function (): void {
    Storage::fake('local');

    Livewire::actingAs($this->student->user)->test(MyLeave::class)
        ->set('from_date', '2026-12-10')->set('to_date', '2026-12-11')->set('type', 'medical')->set('reason', 'Viral fever')
        ->set('attachment', UploadedFile::fake()->create('cert.pdf', 100, 'application/pdf'))
        ->call('apply')->assertHasNoErrors()->assertSee('Pending');

    $leave = LeaveRequest::query()->sole();
    expect($leave->status)->toBe(LeaveStatus::Pending)->and($leave->days())->toBe(2)->and($leave->attachment_id)->not->toBeNull();

    $this->get(route('leave.attachment', $leave))->assertOk();
});

it('enforces dates, the backdate limit and no overlaps', function (): void {
    expect(fn () => ($this->apply)('2026-12-12', '2026-12-10'))->toThrow(AttendanceException::class, 'end before')
        ->and(fn () => ($this->apply)('2026-11-30', '2026-12-01'))->toThrow(AttendanceException::class, '7 days back');

    ($this->apply)('2026-12-02', '2026-12-04'); // 7 days back is allowed
    expect(fn () => ($this->apply)('2026-12-04', '2026-12-06'))->toThrow(AttendanceException::class, 'already have');

    Livewire::actingAs($this->student->user)->test(MyLeave::class)
        ->set('from_date', '2026-12-10')->set('to_date', '2026-12-09')->set('type', 'medical')->set('reason', 'x')
        ->call('apply')->assertHasErrors(['to_date', 'reason']);
});

it('cancels while pending or before an approved leave starts', function (): void {
    $pending = ($this->apply)('2026-12-10', '2026-12-10');
    expect($this->leaves->cancel($pending)->status)->toBe(LeaveStatus::Cancelled);

    $future = ($this->apply)('2026-12-14', '2026-12-15');
    $this->leaves->decide($future, true, userWithRole(RoleName::Admin));
    expect($this->leaves->cancel($future)->status)->toBe(LeaveStatus::Cancelled);

    $started = ($this->apply)('2026-12-08', '2026-12-09');
    $this->leaves->decide($started, true, userWithRole(RoleName::Admin));
    expect(fn () => $this->leaves->cancel($started))->toThrow(AttendanceException::class);

    ($this->apply)('2026-12-10', '2026-12-10'); // a cancelled leave no longer blocks the dates
    expect(LeaveRequest::query()->count())->toBe(4);
});

// ── Deciding ───────────────────────────────────────────────────────────────

it('turns absences in an approved leave into leave, even in locked sessions, and notifies', function (): void {
    Notification::fake();
    $session = $this->attendance->open($this->s->allocation, Carbon::parse('2026-12-02'), $this->s->period, $this->s->teacher->faculty, $this->s->entry);
    $this->attendance->submit($session, [$this->student->id => 'absent'], $this->s->teacher);
    $session->forceFill(['status' => SessionStatus::Locked])->save();
    $parent = Guardian::factory()->create(['user_id' => userWithRole(RoleName::Parent, ['email' => 'mum@example.com'])->id]);
    $this->student->guardians()->attach($parent->id, ['is_primary' => true]);

    $leave = ($this->apply)('2026-12-02', '2026-12-03');
    Livewire::actingAs($this->s->teacher)->test(LeaveApprovals::class)
        ->assertSee($this->student->user->name)
        ->call('approve', $leave->id)->assertDispatched('toast', type: 'success');

    $record = AttendanceRecord::query()->where('student_id', $this->student->id)->sole();
    expect($leave->fresh()->status)->toBe(LeaveStatus::Approved)
        ->and($leave->fresh()->decided_by)->toBe($this->s->teacher->id)
        ->and($record->status)->toBe(AttendanceStatus::Leave)
        ->and(AttendanceOverride::query()->sole())->changed_by->toBeNull()->reason->toBe('Approved leave #'.$leave->id);

    Notification::assertSentTo($this->student->user, LeaveDecidedNotification::class, fn ($n, array $channels) => $channels === ['mail', 'database']);
    Notification::assertSentTo($parent->user, LeaveDecidedNotification::class);
});

it('requires remarks to reject and refuses deciding twice', function (): void {
    $leave = ($this->apply)('2026-12-10', '2026-12-10');
    $admin = userWithRole(RoleName::Admin);

    expect(fn () => $this->leaves->decide($leave, false, $admin))->toThrow(AttendanceException::class, 'reason');
    $this->leaves->decide($leave, false, $admin, 'No certificate');
    expect($leave->fresh()->status)->toBe(LeaveStatus::Rejected)
        ->and(fn () => $this->leaves->decide($leave->fresh(), true, $admin))->toThrow(AttendanceException::class, 'already');
});

it('limits approvers to the student\'s department', function (): void {
    $leave = ($this->apply)('2026-12-10', '2026-12-10');
    $outsider = facultyIn(Department::factory()->create());

    expect(fn () => $this->leaves->decide($leave, true, $outsider))->toThrow(AttendanceException::class, 'department');
    Livewire::actingAs($outsider)->test(LeaveApprovals::class)->assertDontSee($this->student->user->name);
    $this->actingAs($outsider)->get(route('leave.attachment', $leave))->assertForbidden();

    expect($this->leaves->canDecide(hodOf($this->s->department), $this->student))->toBeTrue()
        ->and($this->leaves->canDecide(userWithRole(RoleName::Accountant), $this->student))->toBeFalse();

    $this->flushSession();
    $this->actingAs(userWithRole(RoleName::Accountant))->get(route('leave.approvals'))->assertForbidden();
});

it('keeps the student leave page to students', function (): void {
    $other = $this->s->students->last();
    LeaveRequest::factory()->create(['student_id' => $other->id, 'reason' => 'Cousin wedding']);

    Livewire::actingAs($this->student->user)->test(MyLeave::class)->assertDontSee('Cousin wedding')
        ->call('cancel', LeaveRequest::query()->sole()->id)->assertStatus(404);
    $this->actingAs($this->s->teacher)->get(route('leave.index'))->assertForbidden();
});

// ── Shortage alert ─────────────────────────────────────────────────────────

it('alerts a student below the minimum once per 7 days', function (): void {
    Notification::fake();
    foreach (['2026-11-25', '2026-12-02', '2026-12-09'] as $i => $date) {
        $session = $this->attendance->open($this->s->allocation, Carbon::parse($date), $this->s->period, $this->s->teacher->faculty, $this->s->entry);
        $this->attendance->submit($session, [$this->student->id => $i === 0 ? 'present' : 'absent'], $this->s->teacher);
    }

    (new CheckAttendanceShortageJob)->handle(app(AttendanceReportService::class));
    (new CheckAttendanceShortageJob)->handle(app(AttendanceReportService::class));

    Notification::assertSentToTimes($this->student->user, AttendanceShortageNotification::class, 1);
    expect(AttendanceAlertLog::query()->sole())->student_id->toBe($this->student->id)->percent->toBe('33.33');
    Notification::assertNotSentTo($this->s->students->last()->user, AttendanceShortageNotification::class); // 100%

    $this->travel(8)->days();
    (new CheckAttendanceShortageJob)->handle(app(AttendanceReportService::class));
    Notification::assertSentToTimes($this->student->user, AttendanceShortageNotification::class, 2);
});

it('lists in-app notifications and marks them read', function (): void {
    ($this->apply)('2026-12-10', '2026-12-10');
    $this->leaves->decide(LeaveRequest::query()->sole(), true, userWithRole(RoleName::Admin));

    Livewire::actingAs($this->student->user)->test(NotificationsPage::class)
        ->assertSee('Leave approved')->assertSee('1 unread')
        ->call('markAllRead')->assertSee('0 unread');
});
