<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\Admission;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\AcademicDemoSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\GradeScaleSeeder;
use Database\Seeders\PeriodSeeder;
use Database\Seeders\StudentDemoSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
    $this->seed([DemoUserSeeder::class, GradeScaleSeeder::class, PeriodSeeder::class, AcademicDemoSeeder::class, StudentDemoSeeder::class]);
    $this->superAdmin = userWithRole(RoleName::SuperAdmin);
});

it('seeds demo students and applications once', function (): void {
    $this->seed(StudentDemoSeeder::class);

    expect(Student::query()->count())->toBe(240)
        ->and(Admission::query()->count())->toBe(3)
        ->and(User::query()->where('email', 'student@demo.test')->sole()->hasRole(RoleName::Student->value))->toBeTrue()
        ->and(User::query()->where('email', 'parent@demo.test')->sole()->hasRole(RoleName::Parent->value))->toBeTrue();
});

it('renders every student and admission page on the demo data', function (): void {
    $student = Student::query()->orderBy('enrollment_no')->firstOrFail();
    $admission = Admission::query()->firstOrFail();

    foreach ([
        route('students.index'), route('students.create'), route('students.import'), route('students.promote'),
        route('students.show', $student), route('students.edit', $student),
        route('admissions.index'), route('admissions.show', $admission),
    ] as $url) {
        $this->actingAs($this->superAdmin)->get($url)->assertOk();
    }
});

it('shows the demo student and parent their own pages', function (): void {
    $studentUser = User::query()->where('email', 'student@demo.test')->sole();
    $parentUser = User::query()->where('email', 'parent@demo.test')->sole();
    $own = $studentUser->student;

    $this->actingAs($studentUser)->get(route('students.me'))->assertRedirect(route('students.show', $own));
    $this->actingAs($studentUser)->get(route('students.show', $own))->assertOk()->assertSee('My Profile');
    $this->flushSession();
    $this->actingAs($parentUser)->get(route('students.index'))->assertOk()->assertSee($own->enrollment_no)->assertSee('My Children');
});
