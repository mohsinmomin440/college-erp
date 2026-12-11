<?php

declare(strict_types=1);

use App\Actions\Students\ApproveAdmissionAction;
use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\AdmissionException;
use App\Exceptions\Domain\DivisionFullException;
use App\Models\Division;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Notifications\StaffInviteNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    seedRoles();
    Notification::fake();
    $this->setup = admissionSetup();
    $this->admin = userWithRole(RoleName::Admin);
    $this->approve = fn ($admission, ?Division $division = null) => app(ApproveAdmissionAction::class)
        ->execute($admission, $division ?? $this->setup->division, $this->admin);
});

it('creates exactly one student, user, enrollment and parent link on approval', function (): void {
    $admission = applicationFor($this->setup, ['email' => 'riya@example.com', 'guardian_email' => 'father@example.com']);

    $student = ($this->approve)($admission);

    expect($student->enrollment_no)->toBe('2026BCA0001')
        ->and($student->status)->toBe(StudentStatus::Active)
        ->and($student->division_id)->toBe($this->setup->division->id)
        ->and($student->current_semester_id)->toBe($this->setup->semester->id)
        ->and($student->photo_upload_id)->not->toBeNull()
        ->and($student->user->login_id)->toBe('2026BCA0001')
        ->and($student->user->status)->toBe(UserStatus::Invited)
        ->and($student->user->hasRole(RoleName::Student->value))->toBeTrue()
        ->and(StudentEnrollment::query()->where('student_id', $student->id)->where('status', EnrollmentStatus::Active)->count())->toBe(1);

    $guardian = $student->guardians()->sole();
    expect($guardian->phone)->toBe($admission->guardian_phone)
        ->and($guardian->pivot->is_primary)->toBeTruthy()
        ->and($guardian->user->login_id)->toBe($admission->guardian_phone)
        ->and($guardian->user->hasRole(RoleName::Parent->value))->toBeTrue();

    $admission->refresh();
    expect($admission->status)->toBe(AdmissionStatus::Approved)
        ->and($admission->student_id)->toBe($student->id)
        ->and($admission->reviewed_by)->toBe($this->admin->id);

    Notification::assertSentTo($student->user, StaffInviteNotification::class);
    Notification::assertSentTo($guardian->user, StaffInviteNotification::class);
});

it('is a no-op when the same application is approved twice', function (): void {
    $admission = applicationFor($this->setup);

    $first = ($this->approve)($admission);
    $second = ($this->approve)($admission->refresh());

    expect($second->id)->toBe($first->id)
        ->and(Student::query()->count())->toBe(1)
        ->and(User::role(RoleName::Student->value)->count())->toBe(1)
        ->and(Guardian::query()->count())->toBe(1)
        ->and(StudentEnrollment::query()->count())->toBe(1);
});

it('links siblings to the same parent account', function (): void {
    $first = ($this->approve)(applicationFor($this->setup, ['guardian_phone' => '9876500001']));
    $second = ($this->approve)(applicationFor($this->setup, ['guardian_phone' => '9876500001']));

    expect(Guardian::query()->count())->toBe(1)
        ->and(User::role(RoleName::Parent->value)->count())->toBe(1)
        ->and($second->enrollment_no)->toBe('2026BCA0002')
        ->and(Guardian::query()->sole()->students()->pluck('students.id')->all())->toEqualCanonicalizing([$first->id, $second->id]);
});

it('gives the parent role to an existing account with the same phone', function (): void {
    $staff = userWithRole(RoleName::Faculty);
    $staff->forceFill(['phone' => '9876500002'])->save();

    ($this->approve)(applicationFor($this->setup, ['guardian_phone' => '9876500002']));

    expect($staff->fresh()->hasRole(RoleName::Parent->value))->toBeTrue()
        ->and($staff->fresh()->hasRole(RoleName::Faculty->value))->toBeTrue()
        ->and(Guardian::query()->sole()->user_id)->toBe($staff->id);
});

it('enforces division capacity', function (): void {
    $this->setup->division->update(['capacity' => 1]);
    ($this->approve)(applicationFor($this->setup));

    $waiting = applicationFor($this->setup);

    expect(fn () => ($this->approve)($waiting))->toThrow(DivisionFullException::class);
    expect(Student::query()->count())->toBe(1)
        ->and($waiting->fresh()->status)->toBe(AdmissionStatus::Submitted);
});

it('does not count dropped students against capacity', function (): void {
    $this->setup->division->update(['capacity' => 1]);
    $first = ($this->approve)(applicationFor($this->setup));
    $first->forceFill(['status' => StudentStatus::Dropped])->save();

    expect(($this->approve)(applicationFor($this->setup))->enrollment_no)->toBe('2026BCA0002');
});

it('requires every document to be verified', function (): void {
    $admission = applicationFor($this->setup, documents: DocumentStatus::Pending);

    expect(fn () => ($this->approve)($admission))->toThrow(AdmissionException::class, 'Verify every document first');
    expect(Student::query()->count())->toBe(0);
});

it('refuses a division of another course or year', function (): void {
    $otherYear = Division::factory()->create(['semester_id' => $this->setup->semester->id]);

    expect(fn () => ($this->approve)(applicationFor($this->setup), $otherYear))->toThrow(AdmissionException::class, 'Pick a division');
});

it('refuses rejected applications and emails already in use', function (): void {
    $rejected = applicationFor($this->setup, ['status' => AdmissionStatus::Rejected]);
    expect(fn () => ($this->approve)($rejected))->toThrow(AdmissionException::class, 'rejected');

    User::factory()->create(['email' => 'taken@example.com']);
    $taken = applicationFor($this->setup, ['email' => 'taken@example.com']);
    expect(fn () => ($this->approve)($taken))->toThrow(AdmissionException::class, 'already belongs');
    expect(Student::query()->count())->toBe(0)
        ->and($taken->fresh()->status)->toBe(AdmissionStatus::Submitted);
});

it('rolls back everything when a later step fails', function (): void {
    // The guardian phone is valid but the parent account cannot be created: login_id already used by another user.
    User::factory()->create(['login_id' => '2026BCA0001']);
    $admission = applicationFor($this->setup);

    expect(fn () => ($this->approve)($admission))->toThrow(Throwable::class);
    expect(Student::query()->count())->toBe(0)
        ->and(Guardian::query()->count())->toBe(0)
        ->and($admission->fresh()->status)->toBe(AdmissionStatus::Submitted);
    Notification::assertNothingSent();
});
