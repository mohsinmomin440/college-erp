<?php

declare(strict_types=1);

use App\Actions\Fees\GenerateInvoicesAction;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\RoleName;
use App\Enums\Weekday;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Faculty;
use App\Models\FeeStructure;
use App\Models\Period;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Models\Upload;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
| Feature tests hit the MySQL test database (college_erp_test, see phpunit.xml)
| and are wrapped in RefreshDatabase. Unit tests boot the app (for config) but
| must not touch the database.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

/*
| Helpers for account/role tests. Call seedRoles() first (beforeEach).
*/

function seedRoles(): void
{
    test()->seed(RolePermissionSeeder::class);
}

/** An active user with $role (privileged roles get 2FA so the 2fa middleware lets them through). */
function userWithRole(RoleName $role, array $attributes = []): User
{
    $user = User::factory()->role($role)->create($attributes);

    if (in_array($role, [RoleName::Admin, RoleName::Accountant, RoleName::SuperAdmin], true)) {
        StaffProfile::factory()->create(['user_id' => $user->id]);
    }

    return $user->fresh();
}

function facultyIn(?Department $department = null, array $userAttributes = []): User
{
    $user = User::factory()->role(RoleName::Faculty)->create($userAttributes);
    Faculty::factory()->create(['user_id' => $user->id, 'department_id' => ($department ?? Department::factory()->create())->id]);

    return $user->fresh();
}

function hodOf(Department $department): User
{
    $user = facultyIn($department);
    $user->assignRole(RoleName::Hod->value);
    $department->forceFill(['hod_faculty_id' => $user->faculty()->value('id')])->save();

    return $user->fresh();
}

/*
| Helpers for student/admission tests.
*/

/** A current academic year 2026-27 with course BCA (6 semesters) and division A of semester 1. */
function admissionSetup(int $capacity = 60): object
{
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $department = Department::factory()->create(['code' => 'CS']);
    $course = Course::factory()->withSemesters()->create(['department_id' => $department->id, 'code' => 'BCA']);
    $semester = $course->semesters()->where('number', 1)->firstOrFail();
    $division = Division::factory()->create(['semester_id' => $semester->id, 'academic_year_id' => $year->id, 'name' => 'A', 'capacity' => $capacity]);

    return (object) compact('year', 'department', 'course', 'semester', 'division');
}

/** An application with a photo and a marksheet, documents verified unless told otherwise. */
function applicationFor(object $setup, array $attributes = [], DocumentStatus $documents = DocumentStatus::Verified): Admission
{
    $admission = Admission::factory()->create(['academic_year_id' => $setup->year->id, 'course_id' => $setup->course->id, ...$attributes]);

    foreach ([DocumentType::Photo, DocumentType::Marksheet] as $type) {
        $upload = Upload::query()->create([
            'disk' => 'local', 'path' => 'admissions/'.$admission->id.'/'.Str::random(20).'.png', 'original_name' => $type->value.'.png',
            'mime' => 'image/png', 'size' => 100, 'uploadable_type' => $admission->getMorphClass(), 'uploadable_id' => $admission->id,
        ]);
        AdmissionDocument::query()->create(['admission_id' => $admission->id, 'type' => $type, 'upload_id' => $upload->id, 'status' => $documents]);
    }

    return $admission;
}

/**
 * Attendance fixture on Wednesday 2026-12-09 09:30: BCA Sem 1 · A with
 * $students students, period P1 09:00–10:00, faculty with an allocation and a
 * Wednesday P1 timetable entry.
 */
function attendanceSetup(int $students = 3): object
{
    test()->travelTo(Carbon::parse('2026-12-09 09:30:00'));
    $setup = admissionSetup();
    $setup->period = Period::factory()->create(['name' => 'P1', 'start_time' => '09:00', 'end_time' => '10:00']);
    $setup->teacher = facultyIn($setup->department, ['name' => 'Asha Rao']);
    $setup->allocation = SubjectAllocation::factory()->create([
        'division_id' => $setup->division->id, 'faculty_id' => $setup->teacher->faculty->id,
        'subject_id' => Subject::factory()->create(['course_id' => $setup->course->id, 'semester_id' => $setup->semester->id, 'code' => 'CS101'])->id,
    ]);
    $setup->entry = TimetableEntry::factory()->create([
        'subject_allocation_id' => $setup->allocation->id, 'period_id' => $setup->period->id, 'day_of_week' => Weekday::Wednesday,
    ]);
    $setup->students = Student::factory()->count($students)->sequence(fn ($s) => ['enrollment_no' => 'S'.str_pad((string) ($s->index + 1), 3, '0', STR_PAD_LEFT)])
        ->create(['division_id' => $setup->division->id]);

    return $setup;
}

/**
 * Fee fixture on 2026-06-15 10:00: admissionSetup (year 2026-27) + students in
 * BCA Sem 1 · A, a structure of ₹50,000 split 50/50 due 01-07-2026 and
 * 01-01-2027 (fine ₹10/day after 3 grace days, max ₹5,000), an accountant,
 * and one invoice for the first student.
 *
 * @param  array<string, int>  $installments  due date => basis points
 */
function feeSetup(int $students = 2, array $installments = ['2026-07-01' => 5000, '2027-01-01' => 5000], int $totalPaise = 5000000): object
{
    test()->travelTo(Carbon::parse('2026-06-15 10:00:00'));
    $setup = admissionSetup();
    $setup->students = Student::factory()->count($students)->sequence(fn ($s) => ['enrollment_no' => 'F'.str_pad((string) ($s->index + 1), 3, '0', STR_PAD_LEFT)])
        ->create(['division_id' => $setup->division->id]);
    $setup->student = $setup->students->first();
    $setup->structure = FeeStructure::factory()->withPlan([$totalPaise], $installments)->create([
        'academic_year_id' => $setup->year->id, 'course_id' => $setup->course->id, 'name' => 'BCA fees',
    ]);
    $setup->accountant = userWithRole(RoleName::Accountant);
    $setup->admin = userWithRole(RoleName::Admin);
    $setup->invoice = app(GenerateInvoicesAction::class)->forStudent($setup->student, $setup->structure);

    return $setup;
}
