<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Enums\Weekday;
use App\Exceptions\Domain\AttendanceException;
use App\Livewire\Attendance\AttendanceReports;
use App\Livewire\Attendance\MarkSession;
use App\Livewire\Attendance\ScanQr;
use App\Livewire\Attendance\StudentAttendance;
use App\Livewire\Attendance\Substitutions;
use App\Livewire\Attendance\TodayLectures;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Department;
use App\Models\Division;
use App\Models\Period;
use App\Models\Student;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\QrAttendanceService;
use App\Services\Attendance\SubstitutionService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    $this->s = attendanceSetup();
    $this->service = app(AttendanceService::class);
    $this->qr = app(QrAttendanceService::class);
    $this->session = $this->service->open($this->s->allocation, today(), $this->s->period, $this->s->teacher->faculty, $this->s->entry);
});

// ── QR ─────────────────────────────────────────────────────────────────────

it('marks a scanning student present once', function (): void {
    $student = $this->s->students->first();
    $token = $this->qr->token($this->session);

    $this->qr->scan($token, $student);
    $this->qr->scan($token, $student);

    expect(AttendanceRecord::query()->where('student_id', $student->id)->sole())
        ->status->toBe(AttendanceStatus::Present)->via_qr->toBeTrue();
});

it('expires the QR token after the TTL and rejects forged tokens', function (): void {
    $token = $this->qr->token($this->session);
    [$id, $ts] = explode('.', $token);

    $this->travel(61)->seconds();
    expect(fn () => $this->qr->verify($token))->toThrow(AttendanceException::class, 'expired');

    expect(fn () => $this->qr->verify($id.'.'.now()->getTimestamp().'.forged'))->toThrow(AttendanceException::class, 'not valid')
        ->and(fn () => $this->qr->verify('garbage'))->toThrow(AttendanceException::class, 'not valid')
        ->and(fn () => $this->qr->verify(($id + 1).'.'.$ts.'.'.explode('.', $token)[2]))->toThrow(AttendanceException::class, 'not valid');
});

it('rejects students of another division and scans outside the lecture', function (): void {
    $outsider = Student::factory()->create();
    expect(fn () => $this->qr->scan($this->qr->token($this->session), $outsider))->toThrow(AttendanceException::class, 'class list');

    $this->travelTo(Carbon::parse('2026-12-09 11:00:00')); // lecture 09:00–10:00, 15 min slack
    expect(fn () => $this->qr->scan($this->qr->token($this->session), $this->s->students->first()))->toThrow(AttendanceException::class, 'during the lecture');
});

it('flips an absent student to present when they scan after the roll was saved', function (): void {
    $student = $this->s->students->first();
    $this->service->submit($this->session, [$student->id => 'absent'], $this->s->teacher);

    $this->qr->scan($this->qr->token($this->session), $student);
    expect(AttendanceRecord::query()->where('student_id', $student->id)->value('status'))->toBe(AttendanceStatus::Present);
});

it('defaults non-scanners to absent once scans exist and shows the QR to the faculty', function (): void {
    [$scanner, $other] = $this->s->students->all();
    $this->qr->scan($this->qr->token($this->session), $scanner);

    $defaults = $this->service->defaults($this->session, $this->service->roster($this->session));
    expect($defaults[$scanner->id])->toBe('present')->and($defaults[$other->id])->toBe('absent');

    Livewire::actingAs($this->s->teacher)->test(MarkSession::class, ['session' => $this->session])
        ->call('toggleQr')->assertSee('Attendance QR code')
        ->assertSet("statuses.{$scanner->id}", 'present')->assertSet("statuses.{$other->id}", 'absent');
});

it('needs a button press on the scan page, by a student', function (): void {
    $student = $this->s->students->first();
    $student->user->forceFill(['status' => UserStatus::Active])->save();
    $token = $this->qr->token($this->session);

    $this->actingAs($student->user)->get(route('attendance.scan', ['t' => $token]))->assertOk()->assertSee('I am present');
    expect(AttendanceRecord::query()->count())->toBe(0);

    Livewire::actingAs($student->user)->withQueryParams(['t' => $token])->test(ScanQr::class)
        ->call('confirm')->assertSet('ok', true)->assertSee('Marked present');
    expect(AttendanceRecord::query()->count())->toBe(1);

    $this->flushSession();
    $this->actingAs($this->s->teacher)->get(route('attendance.scan', ['t' => $token]))->assertForbidden();
});

// ── Substitution ───────────────────────────────────────────────────────────

it('gives a dated lecture to a substitute who then marks it', function (): void {
    AttendanceSession::query()->delete();
    $sub = facultyIn($this->s->department, ['name' => 'Ravi Sub']);
    $hod = hodOf($this->s->department);

    Livewire::actingAs($hod)->test(Substitutions::class)
        ->assertSee('CS101')
        ->set("substitute.{$this->s->entry->id}", (string) $sub->faculty->id)
        ->call('assign', $this->s->entry->id)->assertDispatched('toast', type: 'success');

    $session = AttendanceSession::query()->sole();
    expect($session->marked_by)->toBe($sub->faculty->id)
        ->and($this->s->allocation->fresh()->faculty_id)->toBe($this->s->teacher->faculty->id);

    Livewire::actingAs($sub)->test(TodayLectures::class)->assertSee('CS101')->assertSee('Substitution');
    expect($sub->can('mark', $session))->toBeTrue();
    $this->service->submit($session, [], $sub);
    expect(AttendanceRecord::query()->count())->toBe(3);
});

it('refuses a busy substitute, a submitted lecture and the same faculty', function (): void {
    $service = app(SubstitutionService::class);
    $admin = userWithRole(RoleName::Admin);
    $busy = facultyIn($this->s->department);
    $other = Division::factory()->create(['semester_id' => $this->s->semester->id, 'academic_year_id' => $this->s->year->id, 'name' => 'B']);
    TimetableEntry::factory()->create([
        'subject_allocation_id' => SubjectAllocation::factory()->create(['division_id' => $other->id, 'faculty_id' => $busy->faculty->id])->id,
        'period_id' => $this->s->period->id, 'day_of_week' => Weekday::Wednesday,
    ]);

    expect(fn () => $service->assign($this->s->entry, today(), $busy->faculty, $admin))->toThrow(AttendanceException::class, 'already has a lecture')
        ->and(fn () => $service->assign($this->s->entry, today(), $this->s->teacher->faculty, $admin))->toThrow(AttendanceException::class, 'different');

    $this->service->submit($this->session, [], $this->s->teacher);
    expect(fn () => $service->assign($this->s->entry, today(), facultyIn($this->s->department)->faculty, $admin))->toThrow(AttendanceException::class, 'already submitted');
});

it('keeps substitutions to HOD and Admin', function (): void {
    $this->actingAs($this->s->teacher)->get(route('attendance.substitutions'))->assertForbidden();
});

// ── Percentages & reports ──────────────────────────────────────────────────

it('computes a student\'s subject-wise % from submitted lectures only (mandatory 4)', function (): void {
    $student = $this->s->students->first();
    $report = app(AttendanceReportService::class);

    expect($report->forStudent($student)['overall']['percent'])->toBeNull();

    $this->service->submit($this->session, [$student->id => 'leave'], $this->s->teacher);
    $second = $this->service->open($this->s->allocation, Carbon::parse('2026-12-02'), $this->s->period, $this->s->teacher->faculty, $this->s->entry);
    $this->service->submit($second, [$student->id => 'absent'], $this->s->teacher);
    $this->service->open($this->s->allocation, Carbon::parse('2026-11-25'), $this->s->period, $this->s->teacher->faculty, $this->s->entry); // not submitted: not counted

    $summary = $report->forStudent($student);
    expect($summary['overall'])->toMatchArray(['held' => 2, 'attended' => 1, 'percent' => 50.0, 'band' => 'shortage'])
        ->and($summary['subjects'][0]['code'])->toBe('CS101');

    config(['erp.attendance.leave_counts_as_present' => false]);
    expect((new AttendanceReportService)->forStudent($student)['overall']['percent'])->toBe(0.0);
});

it('keeps both histories when a student changes division', function (): void {
    $student = $this->s->students->first();
    $this->service->submit($this->session, [], $this->s->teacher);

    $b = Division::factory()->create(['semester_id' => $this->s->semester->id, 'academic_year_id' => $this->s->year->id, 'name' => 'B']);
    $student->forceFill(['division_id' => $b->id])->save();
    $bAllocation = SubjectAllocation::factory()->create(['division_id' => $b->id, 'faculty_id' => $this->s->teacher->faculty->id, 'subject_id' => $this->s->allocation->subject_id]);
    $bSession = $this->service->open($bAllocation, today(), Period::factory()->create(['start_time' => '10:00', 'end_time' => '11:00']), $this->s->teacher->faculty, null, true);
    $this->service->submit($bSession, [$student->id => 'absent'], $this->s->teacher);

    expect(app(AttendanceReportService::class)->forStudent($student)['overall'])->toMatchArray(['held' => 2, 'attended' => 1])
        ->and(app(AttendanceService::class)->roster($this->session->fresh())->pluck('id'))->toContain($student->id); // old roll unchanged
});

it('lists shortages and the warning band', function (): void {
    [$a, $b, $c] = $this->s->students->all();
    $dates = ['2026-11-11', '2026-11-18', '2026-11-25', '2026-12-02'];

    foreach ($dates as $i => $date) {
        $session = $this->service->open($this->s->allocation, Carbon::parse($date), $this->s->period, $this->s->teacher->faculty, $this->s->entry);
        $this->service->submit($session, [$a->id => $i < 2 ? 'absent' : 'present', $b->id => $i === 0 ? 'absent' : 'present'], $this->s->teacher);
    }

    $report = app(AttendanceReportService::class);
    expect($report->shortages(includeWarnings: false)->pluck('student_id')->all())->toBe([$a->id]); // 50%

    $rows = $report->shortages(); // + warning band 75–80%
    expect($rows->pluck('student_id')->all())->toBe([$a->id, $b->id])
        ->and($rows->firstWhere('student_id', $a->id)['band'])->toBe('shortage')
        ->and($rows->firstWhere('student_id', $b->id)['band'])->toBe('warning') // 3 of 4 = 75%
        ->and($rows->pluck('student_id'))->not->toContain($c->id);
});

it('reports faculty marking compliance', function (): void {
    $this->service->submit($this->session, [], $this->s->teacher);

    $rows = app(AttendanceReportService::class)->compliance(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
    // Wednesdays 2 and 9 December up to today (9th): 2 lectures, 1 submitted
    expect($rows[0])->toMatchArray(['scheduled' => 2, 'submitted' => 1, 'percent' => 50.0]);
});

it('shows reports to admins, HODs of the department, and faculty for their divisions', function (): void {
    $this->service->submit($this->session, [], $this->s->teacher);

    Livewire::actingAs(userWithRole(RoleName::Admin))->test(AttendanceReports::class)
        ->set('division_id', (string) $this->s->division->id)->assertSee('CS101')
        ->set('tab', 'compliance')->assertSee('Asha Rao');
    Livewire::actingAs($this->s->teacher)->test(AttendanceReports::class)
        ->set('division_id', (string) $this->s->division->id)->assertSee('S001')
        ->set('tab', 'shortage')->assertSet('tab', 'shortage')->assertDontSee('Marking compliance');
    Livewire::actingAs(hodOf(Department::factory()->create()))->test(AttendanceReports::class)
        ->set('division_id', (string) $this->s->division->id)->assertDontSee('S001');
});

it('lets a student and their parent see the student\'s attendance only', function (): void {
    [$a, $b] = $this->s->students->all();
    $this->service->submit($this->session, [$b->id => 'absent'], $this->s->teacher);
    $a->user->forceFill(['status' => UserStatus::Active])->save();

    $this->actingAs($a->user)->get(route('attendance.me'))->assertRedirect(route('attendance.student', $a));
    Livewire::actingAs($a->user)->test(StudentAttendance::class, ['student' => $a])->assertSee('CS101')->assertSee('100.00%');
    Livewire::actingAs($a->user)->test(StudentAttendance::class, ['student' => $b])->assertForbidden();
    Livewire::actingAs(userWithRole(RoleName::Accountant))->test(StudentAttendance::class, ['student' => $a])->assertForbidden();
});
