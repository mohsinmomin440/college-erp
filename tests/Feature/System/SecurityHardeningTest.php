<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\RoleName;
use App\Http\Middleware\SecurityHeaders;
use App\Livewire\Attendance\MarkSession;
use App\Livewire\Attendance\Substitutions;
use App\Livewire\Attendance\TodayLectures;
use App\Livewire\Fees\FeeReports;
use App\Livewire\Fees\FeeStructureIndex;
use App\Livewire\Leave\LeaveApprovals;
use App\Livewire\Leave\MyLeave;
use App\Livewire\Students\StudentIndex;
use App\Models\AttendanceSession;
use App\Models\FeeStructure;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(fn () => seedRoles());

it('adds security headers on web responses and limits HSTS to production HTTPS', function (): void {
    $response = $this->get('/login');

    $response->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()')
        ->assertHeader('Content-Security-Policy-Report-Only')
        ->assertHeaderMissing('Strict-Transport-Security');

    app()->detectEnvironment(fn (): string => 'production');
    try {
        $middleware = new SecurityHeaders;
        $httpsRequest = Request::create('https://erp.example.test/login', 'GET');
        $httpsResponse = $middleware->handle($httpsRequest, fn () => response('ok'));
        expect($httpsResponse->headers->get('Strict-Transport-Security'))
            ->toBe('max-age=31536000; includeSubDomains');
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

it('masks student phone and email in StudentIndex for faculty while showing full values to admin', function (): void {
    $setup = attendanceSetup(1);
    $student = $setup->students->first();
    $student->forceFill(['phone' => '9876501234'])->save();
    $student->user->forceFill(['email' => 'riya.mehta@example.edu'])->save();

    $faculty = $setup->teacher;
    $admin = userWithRole(RoleName::Admin);

    $this->actingAs($faculty);
    Livewire::test(StudentIndex::class)
        ->assertSee('98******34')
        ->assertSee('ri***@example.edu')
        ->assertDontSee('9876501234')
        ->assertDontSee('riya.mehta@example.edu');

    $this->actingAs($admin);
    Livewire::test(StudentIndex::class)
        ->assertSee('9876501234')
        ->assertSee('riya.mehta@example.edu');
});

it('locks FeeStructureIndex generatingId and enforces authorization on fee Livewire actions', function (): void {
    $setup = feeSetup();
    $studentUser = $setup->student->user;

    // Non-authorized role cannot mount or forge generatingId.
    $this->actingAs($setup->accountant);
    Livewire::test(FeeStructureIndex::class)
        ->call('generate')
        ->assertForbidden();

    // Tampering with locked generatingId throws CannotUpdateLockedPropertyException.
    $this->actingAs($setup->admin);
    expect(fn () => Livewire::test(FeeStructureIndex::class)
        ->set('generatingId', $setup->structure->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    // FeeReports actions forbid unprivileged users.
    $this->actingAs($studentUser);
    Livewire::test(FeeReports::class)->assertForbidden();
});

it('enforces authorization on attendance and leave Livewire actions', function (): void {
    $att = attendanceSetup(2);
    $session = app(AttendanceService::class)->open($att->allocation, today(), $att->period, $att->teacher->faculty, $att->entry);
    $hod = hodOf($att->department);
    $otherFaculty = facultyIn($att->department);
    $studentUser = $att->students->first()->user;

    $this->actingAs($hod);
    Livewire::test(MarkSession::class, ['session' => $session])
        ->call('setAll', AttendanceStatus::Absent->value)
        ->assertForbidden();

    $this->actingAs($otherFaculty);
    Livewire::test(MarkSession::class, ['session' => $session])->assertForbidden();

    $this->actingAs($studentUser);
    Livewire::test(TodayLectures::class)->assertForbidden();
    Livewire::test(Substitutions::class)->assertForbidden();
    Livewire::test(LeaveApprovals::class)->assertForbidden();

    $this->actingAs($otherFaculty);
    Livewire::test(MyLeave::class)->assertForbidden();
});

it('authorizes FeeReports exports when invoked directly even after mount bypass', function (): void {
    $setup = feeSetup();
    $accountant = $setup->accountant;

    $this->actingAs($accountant);
    Livewire::test(FeeReports::class)
        ->call('exportCollection')
        ->assertFileDownloaded();

    $structure = FeeStructure::query()->findOrFail($setup->structure->id);
    expect($structure)->not->toBeNull();
});

it('ensures attendance session leave and HOD substitution guards work for authorized roles', function (): void {
    $att = attendanceSetup(1);
    $hod = hodOf($att->department);
    $substitute = facultyIn($att->department);
    $student = $att->students->first();

    $leave = LeaveRequest::query()->create([
        'student_id' => $student->id,
        'from_date' => Carbon::today(),
        'to_date' => Carbon::today(),
        'type' => LeaveType::Personal,
        'reason' => 'Family function',
        'status' => LeaveStatus::Pending,
    ]);

    $this->actingAs($hod);
    Livewire::test(LeaveApprovals::class)
        ->call('approve', $leave->id)
        ->assertHasNoErrors();

    expect($leave->fresh()->status)->toBe(LeaveStatus::Approved);

    $this->actingAs($hod);
    Livewire::test(Substitutions::class, ['date' => today()->toDateString()])
        ->set("substitute.{$att->entry->id}", (string) $substitute->faculty->id)
        ->call('assign', $att->entry->id)
        ->assertHasNoErrors();

    expect(AttendanceSession::query()->where('timetable_entry_id', $att->entry->id)->exists())->toBeTrue();
});
