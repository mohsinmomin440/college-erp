<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Livewire\Academic\GradeScaleIndex;
use App\Livewire\Academic\HolidayIndex;
use App\Livewire\Academic\PeriodIndex;
use App\Livewire\Academic\RoomIndex;
use App\Models\AcademicYear;
use App\Models\GradeScale;
use App\Models\Holiday;
use App\Models\Period;
use App\Models\Room;
use App\Services\Academic\GradeScaleService;
use Database\Seeders\GradeScaleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    seedRoles();
    $this->admin = userWithRole(RoleName::Admin);
});

describe('periods', function () {
    beforeEach(fn () => Period::factory()->create(['name' => 'Lecture 1', 'start_time' => '09:00', 'end_time' => '10:00']));

    it('accepts a period that touches another', function () {
        Livewire::actingAs($this->admin)->test(PeriodIndex::class)
            ->call('create')->set('form.name', 'Lecture 2')->set('form.start_time', '10:00')->set('form.end_time', '11:00')
            ->call('save')->assertHasNoErrors();

        expect(Period::query()->count())->toBe(2);
    });

    it('rejects overlapping times, a reversed range and a duplicate name', function () {
        Livewire::actingAs($this->admin)->test(PeriodIndex::class)
            ->call('create')->set('form.name', 'Lecture 1')->set('form.start_time', '09:30')->set('form.end_time', '10:30')
            ->call('save')->assertHasErrors(['form.start_time', 'form.name' => 'unique']);

        Livewire::actingAs($this->admin)->test(PeriodIndex::class)
            ->call('create')->set('form.name', 'Late')->set('form.start_time', '12:00')->set('form.end_time', '11:00')
            ->call('save')->assertHasErrors(['form.end_time']);
    });

    it('lets a period be edited in place', function () {
        $period = Period::query()->sole();

        Livewire::actingAs($this->admin)->test(PeriodIndex::class)
            ->call('edit', $period->id)->set('form.end_time', '09:50')->set('form.is_break', true)
            ->call('save')->assertHasNoErrors();

        expect($period->fresh())->end_time->toBe('09:50:00')->is_break->toBeTrue();
    });
});

it('manages rooms', function () {
    Room::factory()->create(['name' => 'Room 101']);

    Livewire::actingAs($this->admin)->test(RoomIndex::class)
        ->call('create')->set('form.name', 'Room 101')->set('form.type', 'pool')->set('form.capacity', '0')
        ->call('save')->assertHasErrors(['form.name' => 'unique', 'form.type', 'form.capacity'])
        ->set('form.name', 'Computer Lab 1')->set('form.type', 'lab')->set('form.capacity', '30')
        ->call('save')->assertHasNoErrors();

    expect(Room::query()->where('name', 'Computer Lab 1')->sole()->type->value)->toBe('lab');
});

describe('grade scale', function () {
    it('is seeded from config without gaps, once', function () {
        $this->seed(GradeScaleSeeder::class);
        GradeScale::query()->where('grade', 'O')->update(['grade_point' => '9.50']);
        $this->seed(GradeScaleSeeder::class);

        expect(GradeScale::query()->count())->toBe(8)
            ->and(GradeScale::query()->where('grade', 'O')->value('grade_point'))->toBe('9.50')
            ->and(GradeScale::query()->where('grade', 'A+')->first()->only(['min_percent', 'max_percent']))->toBe(['min_percent' => '80.00', 'max_percent' => '89.99'])
            ->and(GradeScale::query()->where('grade', 'F')->value('is_pass'))->toBeFalse()
            ->and(app(GradeScaleService::class)->gaps())->toBe([]);
    });

    it('rejects overlapping bands and reports gaps', function () {
        $this->seed(GradeScaleSeeder::class);

        Livewire::actingAs($this->admin)->test(GradeScaleIndex::class)
            ->call('create')->set('form.min_percent', '85')->set('form.max_percent', '95')->set('form.grade', 'X')->set('form.grade_point', '9')
            ->call('save')->assertHasErrors(['form.min_percent']);

        $band = GradeScale::query()->where('grade', 'P')->sole();

        Livewire::actingAs($this->admin)->test(GradeScaleIndex::class)
            ->call('delete', $band->id)->assertDispatched('toast', type: 'success')
            ->assertSee('No grade for 40.00 – 49.99 %.');
    });

    it('validates a band', function () {
        Livewire::actingAs($this->admin)->test(GradeScaleIndex::class)
            ->call('create')->set('form.min_percent', '60')->set('form.max_percent', '50')->set('form.grade', '')->set('form.grade_point', '11')
            ->call('save')->assertHasErrors(['form.max_percent', 'form.grade', 'form.grade_point']);
    });
});

describe('holidays', function () {
    beforeEach(fn () => $this->year = AcademicYear::factory()->startingIn(2026)->current()->create()); // 2026-06-01 … 2027-05-31

    it('adds a holiday inside the year', function () {
        Livewire::actingAs($this->admin)->test(HolidayIndex::class)
            ->call('create')
            ->assertSet('form.academic_year_id', (string) $this->year->id)
            ->set('form.date', '2026-08-15')->set('form.title', 'Independence Day')->set('form.type', 'public')
            ->call('save')->assertHasNoErrors();

        expect(Holiday::query()->sole()->date->toDateString())->toBe('2026-08-15');
    });

    it('rejects a date outside the year and a second holiday on the same date', function () {
        Holiday::factory()->create(['academic_year_id' => $this->year->id, 'date' => '2026-10-02']);

        Livewire::actingAs($this->admin)->test(HolidayIndex::class)
            ->call('create')->set('form.date', '2027-08-15')->set('form.title', 'Next year')->set('form.type', 'public')
            ->call('save')->assertHasErrors(['form.date']);

        Livewire::actingAs($this->admin)->test(HolidayIndex::class)
            ->call('create')->set('form.date', '2026-10-02')->set('form.title', 'Again')->set('form.type', 'college')
            ->call('save')->assertHasErrors(['form.date' => 'unique']);
    });

    it('has no activate/deactivate', function () {
        $holiday = Holiday::factory()->create(['academic_year_id' => $this->year->id]);

        Livewire::actingAs($this->admin)->test(HolidayIndex::class)
            ->call('toggleActive', $holiday->id)->assertNotFound();
    });
});
