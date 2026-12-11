<?php

declare(strict_types=1);

use App\Livewire\Dev\DemoTable;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    User::factory()->create(['name' => 'Asha Patel', 'email' => 'asha@example.test']);
    User::factory()->create(['name' => 'Bhavin Shah', 'email' => 'bhavin@example.test', 'email_verified_at' => null]);
    User::factory()->create(['name' => 'Chirag Mehta', 'email' => 'chirag@example.test']);
});

it('lists rows sorted by the default column', function () {
    Livewire::test(DemoTable::class)
        ->assertSeeInOrder(['Asha Patel', 'Bhavin Shah', 'Chirag Mehta']);
});

it('searches searchable columns', function () {
    Livewire::test(DemoTable::class)
        ->set('search', 'bhavin')
        ->assertSee('Bhavin Shah')
        ->assertDontSee('Asha Patel');
});

it('treats LIKE wildcards in the search as plain text', function () {
    Livewire::test(DemoTable::class)
        ->set('search', '%')
        ->assertSee('No records found.');
});

it('toggles sort direction on sortable columns', function () {
    Livewire::test(DemoTable::class)
        ->call('sortBy', 'name')
        ->assertSet('sortDirection', 'asc')
        ->call('sortBy', 'name')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeInOrder(['Chirag Mehta', 'Bhavin Shah', 'Asha Patel']);
});

it('ignores sorting on columns that are not whitelisted', function () {
    Livewire::test(DemoTable::class)
        ->call('sortBy', 'password')
        ->assertSet('sortField', '')
        ->call('sortBy', 'email_verified_at')
        ->assertSet('sortField', '');
});

it('applies filters and ignores tampered filter values', function () {
    Livewire::test(DemoTable::class)
        ->set('filters.verified', 'no')
        ->assertSee('Bhavin Shah')
        ->assertDontSee('Asha Patel')
        ->set('filters.verified', "1' OR 1=1")
        ->assertSee('Asha Patel')
        ->assertSee('Bhavin Shah');
});

it('falls back to the default page size when given an invalid one', function () {
    Livewire::test(DemoTable::class)
        ->set('perPage', 5000)
        ->assertSet('perPage', 25)
        ->set('perPage', 10)
        ->assertSet('perPage', 10);
});

it('paginates', function () {
    User::factory()->count(12)->create();

    Livewire::test(DemoTable::class)
        ->set('perPage', 10)
        ->assertViewHas('rows', fn ($rows) => $rows->count() === 10 && $rows->total() === 15);
});

it('selects the current page and clears the selection', function () {
    $component = Livewire::test(DemoTable::class)->set('selectPage', true);

    expect($component->get('selected'))->toHaveCount(3);

    $component->call('clearSelection')
        ->assertSet('selected', [])
        ->assertSet('selectPage', false);
});

it('resets search and filters', function () {
    Livewire::test(DemoTable::class)
        ->set('search', 'asha')
        ->set('filters.verified', 'yes')
        ->call('resetFilters')
        ->assertSet('search', '')
        ->assertSet('filters', []);
});

it('shows the empty state when nothing matches', function () {
    Livewire::test(DemoTable::class)
        ->set('search', 'nobody-matches-this')
        ->assertSee('No records found.');
});

it('blocks export when the table is not exportable', function () {
    Livewire::test(DemoTable::class)
        ->call('export')
        ->assertStatus(404);
});
