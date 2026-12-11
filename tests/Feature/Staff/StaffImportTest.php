<?php

declare(strict_types=1);

use App\Enums\ImportMode;
use App\Enums\RoleName;
use App\Livewire\Staff\StaffImport;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    seedRoles();
    Notification::fake();
    Department::factory()->create(['code' => 'CS']);
    Department::factory()->create(['code' => 'IT']);
    $this->admin = userWithRole(RoleName::Admin);
});

function staffCsv(array $rows): UploadedFile
{
    $lines = ['name,email,phone,type,department_code,designation,qualification,experience_years,joining_date'];

    foreach ($rows as $r) {
        $lines[] = implode(',', $r);
    }

    return UploadedFile::fake()->createWithContent('staff.csv', implode("\n", $lines)."\n");
}

function goodRow(int $i, string $dept = 'CS'): array
{
    return ["Person {$i}", "person{$i}@college.test", '98765432'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'faculty', $dept, 'Lecturer', 'M.Sc', '2', '01-06-2024'];
}

function runImport(User $as, UploadedFile $file, ImportMode $mode, bool $dryRun = false)
{
    return Livewire::actingAs($as)->test(StaffImport::class)
        ->set('file', $file)
        ->set('mode', $mode->value)
        ->set('dryRun', $dryRun)
        ->call('import');
}

it('imports valid rows and invites everyone', function () {
    runImport($this->admin, staffCsv([goodRow(1), goodRow(2, 'it'), ['Acc One', 'acc@college.test', '', 'accountant', '', 'Clerk', '', '', '2024-06-01']]), ImportMode::AllOrNothing)
        ->assertSet('result.imported', 3)
        ->assertSet('result.failed', 0);

    expect(User::query()->where('email', 'person2@college.test')->firstOrFail()->faculty->department->code)->toBe('IT')
        ->and(User::query()->where('email', 'acc@college.test')->firstOrFail()->hasRole('accountant'))->toBeTrue();
    Notification::assertCount(3);
});

it('imports nothing in all-or-nothing mode when one row of many is bad', function () {
    $rows = array_map(fn (int $i) => goodRow($i), range(1, 20));
    $rows[] = ['Bad Row', 'not-an-email', '', 'faculty', 'ZZ', '', '', '', '31-31-2024'];

    runImport($this->admin, staffCsv($rows), ImportMode::AllOrNothing)
        ->assertSet('result.imported', 0)
        ->assertSet('result.failed', 1)
        ->assertSet('result.aborted', true)
        ->assertSee('Row')
        ->assertSee('22'); // heading + 20 good rows → bad row is line 22

    expect(User::query()->where('email', 'like', 'person%')->count())->toBe(0);
    Notification::assertNothingSent();
});

it('imports the good rows in partial mode and reports the bad ones', function () {
    runImport($this->admin, staffCsv([goodRow(1), ['No Email', '', '', 'faculty', 'CS', 'Lecturer', '', '', ''], goodRow(3)]), ImportMode::Partial)
        ->assertSet('result.imported', 2)
        ->assertSet('result.failed', 1);

    expect(User::query()->where('email', 'like', 'person%')->count())->toBe(2);
});

it('saves nothing on a dry run', function () {
    runImport($this->admin, staffCsv([goodRow(1)]), ImportMode::Partial, dryRun: true)
        ->assertSet('result.dry_run', true)
        ->assertSet('result.failed', 0);

    expect(User::query()->where('email', 'person1@college.test')->exists())->toBeFalse();
});

it('reports duplicate emails/phones inside the file and against existing users', function () {
    User::factory()->create(['email' => 'person9@college.test']);
    $dup = goodRow(1);
    $dup[0] = 'Duplicate';

    $component = runImport($this->admin, staffCsv([goodRow(1), $dup, goodRow(9)]), ImportMode::Partial)
        ->assertSet('result.imported', 1);

    $errors = $component->get('result')['errors'];
    expect(array_keys($errors))->toBe([3, 4])
        ->and(implode(' ', $errors[3]))->toContain('Duplicate email')
        ->and(implode(' ', $errors[4]))->toContain('email has already been taken');
});

it('reports missing columns', function () {
    $file = UploadedFile::fake()->createWithContent('staff.csv', "name,email\nA,a@college.test\n");

    runImport($this->admin, $file, ImportMode::Partial)
        ->assertSet('result.aborted', true)
        ->assertSee('Missing column(s)');
});

it('validates the upload', function () {
    Livewire::actingAs($this->admin)->test(StaffImport::class)
        ->set('file', UploadedFile::fake()->create('staff.pdf', 10, 'application/pdf'))
        ->call('import')
        ->assertHasErrors(['file']);
});

it('keeps an HOD import inside their department', function () {
    $hod = hodOf(Department::query()->where('code', 'CS')->firstOrFail());

    $component = runImport($hod, staffCsv([goodRow(1), goodRow(2, 'IT'), ['Acc', 'acc@college.test', '', 'accountant', '', 'Clerk', '', '', '']]), ImportMode::Partial)
        ->assertSet('result.imported', 1)
        ->assertSet('result.failed', 2);

    expect(implode(' ', $component->get('result')['errors'][3]))->toContain('own department');
});

it('is forbidden for faculty', function () {
    $this->actingAs(facultyIn())->get(route('staff.import'))->assertForbidden();
});
