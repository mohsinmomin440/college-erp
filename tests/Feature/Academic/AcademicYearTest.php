<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Livewire\Academic\AcademicYearIndex;
use App\Livewire\Academic\MasterDataTable;
use App\Models\AcademicYear;
use App\Models\Division;
use App\Models\Holiday;
use App\Services\Academic\AcademicYearService;
use App\Support\AcademicContext;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

beforeEach(function () {
    seedRoles();
    $this->admin = userWithRole(RoleName::Admin);
});

it('lets an admin create an academic year', function () {
    Livewire::actingAs($this->admin)->test(AcademicYearIndex::class)
        ->call('create')
        ->assertDispatched('open-modal', name: MasterDataTable::MODAL)
        ->set('form.name', '2026-27')
        ->set('form.start_date', '2026-06-15')
        ->set('form.end_date', '2027-05-31')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('close-modal', name: MasterDataTable::MODAL);

    $year = AcademicYear::query()->sole();
    expect($year->name)->toBe('2026-27')
        ->and($year->is_current)->toBeFalse()
        ->and($year->start_date->toDateString())->toBe('2026-06-15');
});

it('validates the name, the dates and overlaps', function (array $input, array $errors) {
    AcademicYear::factory()->startingIn(2025)->create(); // 2025-06-01 … 2026-05-31

    Livewire::actingAs($this->admin)->test(AcademicYearIndex::class)
        ->call('create')
        ->set('form.name', $input[0])
        ->set('form.start_date', $input[1])
        ->set('form.end_date', $input[2])
        ->call('save')
        ->assertHasErrors($errors);

    expect(AcademicYear::query()->count())->toBe(1);
})->with([
    'bad format' => [['2026/27', '2026-06-01', '2027-05-31'], ['form.name']],
    'years not consecutive' => [['2026-28', '2026-06-01', '2027-05-31'], ['form.name']],
    'duplicate name' => [['2025-26', '2026-06-01', '2027-05-31'], ['form.name']],
    'end before start' => [['2026-27', '2026-06-01', '2026-05-01'], ['form.end_date']],
    'too long' => [['2026-27', '2026-06-01', '2028-06-01'], ['form.end_date']],
    'overlaps 2025-26' => [['2026-27', '2026-05-01', '2027-04-30'], ['form.start_date']],
    'missing' => [['', '', ''], ['form.name', 'form.start_date', 'form.end_date']],
]);

describe('current year', function () {
    it('keeps exactly one current year and updates the setting', function () {
        $old = AcademicYear::factory()->startingIn(2025)->current()->create();
        $new = AcademicYear::factory()->startingIn(2026)->create();

        Livewire::actingAs($this->admin)->test(AcademicYearIndex::class)
            ->call('setCurrent', $new->id)
            ->assertDispatched('toast', type: 'success');

        expect($new->fresh()->is_current)->toBeTrue()
            ->and($old->fresh()->is_current)->toBeFalse()
            ->and(AcademicYear::query()->where('is_current', true)->count())->toBe(1)
            ->and(setting('academic.current_year_id'))->toBe($new->id)
            ->and(app(AcademicContext::class)->yearId())->toBe($new->id);

        $this->assertDatabaseHas('activity_log', ['event' => 'set_current', 'subject_id' => $new->id, 'causer_id' => $this->admin->id]);
    });

    it('is idempotent', function () {
        $year = AcademicYear::factory()->current()->create();

        app(AcademicYearService::class)->setCurrent($year, $this->admin);

        expect($year->fresh()->is_current)->toBeTrue();
    });

    it('refuses an inactive year', function () {
        $year = AcademicYear::factory()->create(['is_active' => false]);

        Livewire::actingAs($this->admin)->test(AcademicYearIndex::class)
            ->call('setCurrent', $year->id)
            ->assertDispatched('toast', type: 'error');

        expect($year->fresh()->is_current)->toBeFalse();
    });

    it('is protected by a unique index as well', function () {
        AcademicYear::factory()->current()->create();
        $other = AcademicYear::factory()->create();

        expect(fn () => $other->forceFill(['is_current' => true])->save())->toThrow(QueryException::class);
    });

    it('cannot be deleted or deactivated', function () {
        $year = AcademicYear::factory()->current()->create();

        Livewire::actingAs($this->admin)->test(AcademicYearIndex::class)
            ->call('delete', $year->id)
            ->assertDispatched('toast', type: 'error')
            ->call('toggleActive', $year->id)
            ->assertDispatched('toast', type: 'error');

        expect($year->fresh())->not->toBeNull()->is_active->toBeTrue();
    });
});

it('blocks deleting a year that has divisions or holidays, and deletes an unused one', function () {
    $used = AcademicYear::factory()->create();
    Division::factory()->create(['academic_year_id' => $used->id]);
    Holiday::factory()->create(['academic_year_id' => $used->id]);
    $unused = AcademicYear::factory()->create();

    Livewire::actingAs($this->admin)->test(AcademicYearIndex::class)
        ->call('delete', $used->id)
        ->assertDispatched('toast', fn (string $event, array $params) => $params['type'] === 'error'
            && str_contains($params['message'], 'in use by 2 records (1 division, 1 holiday)'))
        ->call('delete', $unused->id)
        ->assertDispatched('toast', type: 'success');

    expect(AcademicYear::query()->find($used->id))->not->toBeNull()
        ->and(AcademicYear::query()->find($unused->id))->toBeNull();
});

it('edits a year without tripping over its own name and dates', function () {
    $year = AcademicYear::factory()->startingIn(2026)->create();

    Livewire::actingAs($this->admin)->test(AcademicYearIndex::class)
        ->call('edit', $year->id)
        ->assertSet('form.name', '2026-27')
        ->set('form.end_date', '2027-04-30')
        ->call('save')
        ->assertHasNoErrors();

    expect($year->fresh()->end_date->toDateString())->toBe('2027-04-30');
});
