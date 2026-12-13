<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Livewire\Academic\CourseIndex;
use App\Livewire\Academic\DepartmentIndex;
use App\Livewire\Academic\SubjectIndex;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Department;
use App\Support\Navigation;
use Database\Seeders\AcademicDemoSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\GradeScaleSeeder;
use Database\Seeders\PeriodSeeder;
use Livewire\Livewire;

beforeEach(fn () => seedRoles());

dataset('academic pages', [
    'academic.index', 'academic.years', 'academic.departments', 'academic.courses', 'academic.semesters',
    'academic.subjects', 'academic.divisions', 'academic.batches', 'academic.allocations', 'academic.periods',
    'academic.rooms', 'academic.grade-scale', 'academic.holidays',
]);

it('renders every page for a super admin on the demo data', function (string $route) {
    $this->seed([DemoUserSeeder::class, GradeScaleSeeder::class, PeriodSeeder::class, AcademicDemoSeeder::class]);

    $this->actingAs(userWithRole(RoleName::SuperAdmin))->get(route($route))->assertOk();
})->with('academic pages');

it('lets HOD and faculty view but hides the write actions', function (string $route) {
    $cs = Department::factory()->create();

    foreach ([hodOf($cs), facultyIn($cs)] as $viewer) {
        $this->actingAs($viewer)->get(route($route))->assertOk()->assertDontSee('wire:click="create"', false)->assertDontSee('wire:click="edit(', false)->assertDontSee('Clone year');
    }
})->with('academic pages');

it('keeps accountants out', function (string $route) {
    $this->actingAs(userWithRole(RoleName::Accountant))->get(route($route))->assertForbidden();
})->with('academic pages');

it('forbids every write for HOD and faculty', function () {
    $cs = Department::factory()->create();
    $course = Course::factory()->create(['department_id' => $cs->id]);

    foreach ([hodOf($cs), facultyIn($cs)] as $viewer) {
        Livewire::actingAs($viewer)->test(DepartmentIndex::class)->call('create')->assertForbidden();
        Livewire::actingAs($viewer)->test(DepartmentIndex::class)->call('save')->assertForbidden();
        Livewire::actingAs($viewer)->test(DepartmentIndex::class)->call('edit', $cs->id)->assertForbidden();
        Livewire::actingAs($viewer)->test(DepartmentIndex::class)->call('delete', $cs->id)->assertForbidden();
        Livewire::actingAs($viewer)->test(CourseIndex::class)->call('toggleActive', $course->id)->assertForbidden();
        Livewire::actingAs($viewer)->test(SubjectIndex::class)->call('create')->assertForbidden();
    }

    expect(Department::query()->find($cs->id))->not->toBeNull()
        ->and($course->fresh()->is_active)->toBeTrue();
});

it('returns 404 for records that do not exist', function () {
    Livewire::actingAs(userWithRole(RoleName::Admin))->test(DepartmentIndex::class)->call('edit', 999999)->assertNotFound();
});

it('shows Academic Setup in the sidebar of admins, HODs and faculty only', function () {
    $cs = Department::factory()->create();
    $labels = function ($user): array {
        $this->actingAs($user);

        return collect(app(Navigation::class)->for($user))->flatMap(fn (array $g) => array_column($g['items'], 'label'))->all();
    };

    expect($labels(userWithRole(RoleName::Admin)))->toContain('Academic Setup')
        ->and($labels(hodOf($cs)))->toContain('Academic Setup')
        ->and($labels(facultyIn($cs)))->toContain('Academic Setup')
        ->and($labels(userWithRole(RoleName::Accountant)))->not->toContain('Academic Setup');
});

it('seeds the demo academic structure idempotently', function () {
    $seeders = [DemoUserSeeder::class, GradeScaleSeeder::class, PeriodSeeder::class, AcademicDemoSeeder::class];
    $this->seed($seeders);
    $counts = fn (): array => array_map(fn (string $t) => DB::table($t)->count(), ['academic_years', 'departments', 'courses', 'semesters', 'subjects', 'divisions', 'batches', 'subject_allocations', 'rooms', 'holidays', 'periods', 'grade_scales']);
    $first = $counts();
    $this->seed($seeders);

    expect($counts())->toBe($first)
        ->and($first)->toBe([1, 3, 5, 30, 40, 4, 8, 13, 7, 5, 7, 8])
        ->and(AcademicYear::current()?->name)->toBe('2026-27')
        ->and(setting('academic.current_year_id'))->toBe(AcademicYear::current()?->id);
});
