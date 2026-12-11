<?php

declare(strict_types=1);

use App\Actions\Students\PromoteStudentsAction;
use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Enums\EnrollmentStatus;
use App\Enums\ImportMode;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AdmissionException;
use App\Exceptions\Domain\DivisionFullException;
use App\Livewire\Students\StudentImport;
use App\Livewire\Students\StudentPromote;
use App\Models\AcademicYear;
use App\Models\Division;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Students\StudentProvisioningService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    Notification::fake();
    $this->setup = admissionSetup();
    $this->admin = userWithRole(RoleName::Admin);
});

function studentCsv(array $rows): UploadedFile
{
    $lines = [implode(',', App\Imports\StudentImport::HEADINGS)];
    foreach ($rows as $row) {
        $lines[] = implode(',', $row);
    }

    return UploadedFile::fake()->createWithContent('students.csv', implode("\n", $lines)."\n");
}

function studentRow(int $i, array $overrides = []): array
{
    $row = [
        'name' => "Student {$i}", 'email' => "student{$i}@example.com", 'phone' => '', 'dob' => '14-02-2007', 'gender' => 'Male', 'category' => 'OBC',
        'blood_group' => 'o+', 'address_line' => 'Ward 4', 'city' => 'Surat', 'state' => 'Gujarat', 'pincode' => '395001',
        'course_code' => 'bca', 'semester' => '1', 'division' => 'A',
        'guardian_name' => "Parent {$i}", 'guardian_relation' => 'Mother', 'guardian_phone' => '97000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'guardian_email' => '', 'guardian_occupation' => '',
        ...$overrides,
    ];

    return array_values($row);
}

function importStudents(User $as, UploadedFile $file, ImportMode $mode = ImportMode::AllOrNothing, bool $dryRun = false)
{
    return Livewire::actingAs($as)->test(StudentImport::class)->set('file', $file)->set('mode', $mode->value)->set('dryRun', $dryRun)->call('import');
}

function provisionInto(Division $division, int $i): Student
{
    return app(StudentProvisioningService::class)->provision(
        StudentData::fromArray(['name' => "Pupil {$i}", 'dob' => '2007-01-01', 'gender' => 'male', 'category' => 'general',
            'address_line' => 'Road', 'city' => 'Surat', 'state' => 'Gujarat', 'pincode' => '395001']),
        GuardianData::fromArray(['guardian_name' => "Guardian {$i}", 'guardian_relation' => 'father', 'guardian_phone' => '96000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]),
        $division,
    );
}

// ── Import ─────────────────────────────────────────────────────────────────

it('imports students into divisions with accounts and parents', function (): void {
    importStudents($this->admin, studentCsv([studentRow(1), studentRow(2), studentRow(3, ['guardian_phone' => '9700000001'])]))
        ->assertSet('result.imported', 3)->assertSet('result.failed', 0);

    expect(Student::query()->orderBy('enrollment_no')->pluck('enrollment_no')->all())->toBe(['2026BCA0001', '2026BCA0002', '2026BCA0003'])
        ->and(Guardian::query()->count())->toBe(2) // rows 1 and 3 share a parent
        ->and(Student::query()->where('enrollment_no', '2026BCA0001')->first()->blood_group)->toBe('O+')
        ->and(StudentEnrollment::query()->count())->toBe(3);
});

it('reports row errors and saves nothing in all-or-nothing mode', function (): void {
    importStudents($this->admin, studentCsv([studentRow(1), studentRow(2, ['division' => 'Z', 'pincode' => '12', 'dob' => '31-31-2007']), studentRow(3, ['email' => 'student1@example.com'])]))
        ->assertSet('result.imported', 0)
        ->assertSet('result.aborted', true)
        ->assertSee('No active division matches')
        ->assertSee('6-digit PIN');

    expect(Student::query()->count())->toBe(0)->and(User::query()->where('email', 'student1@example.com')->exists())->toBeFalse();
});

it('saves the valid rows in partial mode and reports capacity on the row', function (): void {
    $this->setup->division->update(['capacity' => 2]);

    importStudents($this->admin, studentCsv([studentRow(1), studentRow(2, ['gender' => 'robot']), studentRow(3), studentRow(4)]), ImportMode::Partial)
        ->assertSet('result.imported', 2)
        ->assertSet('result.failed', 2)
        ->assertSee('is full');

    expect(Student::query()->count())->toBe(2);
});

it('changes nothing on a dry run', function (): void {
    importStudents($this->admin, studentCsv([studentRow(1)]), dryRun: true)->assertSet('result.dry_run', true);

    expect(Student::query()->count())->toBe(0);
});

it('keeps import and promotion to admins', function (): void {
    foreach ([RoleName::Hod, RoleName::Faculty, RoleName::Accountant] as $role) {
        $user = userWithRole($role);
        $this->actingAs($user)->get(route('students.import'))->assertForbidden();
        $this->actingAs($user)->get(route('students.promote'))->assertForbidden();
    }
    $this->actingAs($this->admin)->get(route('students.import'))->assertOk()->assertSee('course_code');
    $this->actingAs($this->admin)->get(route('students.promote'))->assertOk();
});

// ── Promotion ──────────────────────────────────────────────────────────────

beforeEach(function (): void {
    $this->sem2 = $this->setup->course->semesters()->where('number', 2)->firstOrFail();
    $this->target = Division::factory()->create(['semester_id' => $this->sem2->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'A']);
    $this->promote = fn (array $detained = [], bool $dryRun = false, ?Division $to = null, ?Division $from = null) => app(PromoteStudentsAction::class)
        ->execute($from ?? $this->setup->division, $to ?? $this->target, $detained, $this->admin, $dryRun);
});

it('changes nothing on a promotion dry run', function (): void {
    $a = provisionInto($this->setup->division, 1);
    provisionInto($this->setup->division, 2);

    $result = ($this->promote)([$a->id], dryRun: true);

    expect($result->count('promote'))->toBe(1)->and($result->count('detain'))->toBe(1)
        ->and(Student::query()->where('division_id', $this->setup->division->id)->where('status', StudentStatus::Active)->count())->toBe(2)
        ->and(StudentEnrollment::query()->count())->toBe(2);
});

it('promotes, keeps detained students and is idempotent', function (): void {
    $detained = provisionInto($this->setup->division, 1);
    $promoted = provisionInto($this->setup->division, 2);

    ($this->promote)([$detained->id]);
    $second = ($this->promote)([$detained->id]);

    $promoted->refresh();
    expect($promoted->division_id)->toBe($this->target->id)
        ->and($promoted->current_semester_id)->toBe($this->sem2->id)
        ->and($promoted->enrollments()->pluck('status')->map->value->sort()->values()->all())->toBe(['active', 'promoted'])
        ->and($detained->fresh()->status)->toBe(StudentStatus::Detained)
        ->and($detained->fresh()->division_id)->toBe($this->setup->division->id)
        ->and($second->count('promote'))->toBe(0)
        ->and(StudentEnrollment::query()->where('student_id', $promoted->id)->count())->toBe(2);
});

it('marks students passed out after the last semester', function (): void {
    $sem6 = $this->setup->course->semesters()->where('number', 6)->firstOrFail();
    $final = Division::factory()->create(['semester_id' => $sem6->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'A']);
    $student = provisionInto($final, 1);

    expect(fn () => ($this->promote)(from: $final))->toThrow(AdmissionException::class); // no next semester: a target division is wrong

    app(PromoteStudentsAction::class)->execute($final, null, [], $this->admin, false);
    expect($student->fresh()->status)->toBe(StudentStatus::PassedOut)
        ->and($student->enrollments()->value('status'))->toBe(EnrollmentStatus::Completed);
});

it('refuses wrong targets and full target divisions', function (): void {
    provisionInto($this->setup->division, 1);
    provisionInto($this->setup->division, 2);

    $sameSem = Division::factory()->create(['semester_id' => $this->setup->semester->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'B']);
    $older = AcademicYear::factory()->startingIn(2025)->create();
    $pastYear = Division::factory()->create(['semester_id' => $this->sem2->id, 'academic_year_id' => $older->id, 'name' => 'A']);

    expect(fn () => ($this->promote)(to: $sameSem))->toThrow(AdmissionException::class)
        ->and(fn () => ($this->promote)(to: $pastYear))->toThrow(AdmissionException::class)
        ->and(fn () => app(PromoteStudentsAction::class)->execute($this->setup->division, null, [], $this->admin, false))->toThrow(AdmissionException::class);

    $this->target->update(['capacity' => 1]);
    expect(fn () => ($this->promote)())->toThrow(DivisionFullException::class);
    expect(Student::query()->where('division_id', $this->setup->division->id)->count())->toBe(2);
});

it('runs from the page only after a preview', function (): void {
    $student = provisionInto($this->setup->division, 1);

    Livewire::actingAs($this->admin)->test(StudentPromote::class)
        ->set('from_division_id', (string) $this->setup->division->id)
        ->set('to_division_id', (string) $this->target->id)
        ->call('promote')->assertDispatched('toast', type: 'error')
        ->call('preview')->assertSet('result.dry_run', true)->assertSet('result.promote', 1)
        ->call('promote')->assertSet('result.dry_run', false);

    expect($student->fresh()->division_id)->toBe($this->target->id);
});

// ── ID card ────────────────────────────────────────────────────────────────

it('renders the ID card PDF for people who may view the student', function (): void {
    $student = provisionInto($this->setup->division, 1);

    $this->actingAs($this->admin)->get(route('students.id-card', $student))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->flushSession();
    $this->actingAs(facultyIn())->get(route('students.id-card', $student))->assertForbidden();

    $student->forceFill(['status' => StudentStatus::Dropped])->save();
    $this->flushSession();
    $this->actingAs($this->admin)->get(route('students.id-card', $student))->assertNotFound();
});
