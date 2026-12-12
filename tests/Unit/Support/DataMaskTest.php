<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Support\DataMask;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('masks phone numbers cleanly across edge lengths', function (): void {
    expect(DataMask::phone(null))->toBe('—')
        ->and(DataMask::phone('   '))->toBe('—')
        ->and(DataMask::phone('98'))->toBe('**')
        ->and(DataMask::phone('1234'))->toBe('****')
        ->and(DataMask::phone('9876543210'))->toBe('98******10');
});

it('masks email local parts including short, empty, and unicode names', function (): void {
    expect(DataMask::email(null))->toBe('—')
        ->and(DataMask::email(''))->toBe('—')
        ->and(DataMask::email('a@example.com'))->toBe('*@example.com')
        ->and(DataMask::email('ab@example.com'))->toBe('a***@example.com')
        ->and(DataMask::email('aarav.patel@college.edu'))->toBe('aa***@college.edu')
        ->and(DataMask::email('અમિત@college.edu'))->toBe('અમ***@college.edu')
        ->and(DataMask::email('not-an-email'))->toBe('no***');
});

it('masks names word by word including unicode words', function (): void {
    expect(DataMask::name(null))->toBe('—')
        ->and(DataMask::name('A'))->toBe('*')
        ->and(DataMask::name('Aarav Patel'))->toBe('A*** P***')
        ->and(DataMask::name('અમિત પટેલ'))->toBe('અ*** પ***');
});

it('allows full personal contact visibility only for privileged staff roles', function (): void {
    seedRoles();

    $superAdmin = userWithRole(RoleName::SuperAdmin);
    $admin = userWithRole(RoleName::Admin);
    $hod = userWithRole(RoleName::Hod);
    $accountant = userWithRole(RoleName::Accountant);
    $faculty = userWithRole(RoleName::Faculty);
    $student = userWithRole(RoleName::Student);
    $parent = userWithRole(RoleName::Parent);

    expect(DataMask::canSeeFullPersonalData($superAdmin))->toBeTrue()
        ->and(DataMask::canSeeFullPersonalData($admin))->toBeTrue()
        ->and(DataMask::canSeeFullPersonalData($hod))->toBeTrue()
        ->and(DataMask::canSeeFullPersonalData($accountant))->toBeTrue()
        ->and(DataMask::canSeeFullPersonalData($faculty))->toBeFalse()
        ->and(DataMask::canSeeFullPersonalData($student))->toBeFalse()
        ->and(DataMask::canSeeFullPersonalData($parent))->toBeFalse();
});
