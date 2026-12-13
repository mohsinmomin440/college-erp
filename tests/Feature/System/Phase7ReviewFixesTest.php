<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\AttendanceSession;
use App\Services\Dashboard\DashboardCache;
use App\Services\Fees\FeeLedgerService;
use Database\Factories\UserFactory;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(fn () => seedRoles());

it('refuses an API token to a user whose role requires 2FA until 2FA is set up', function (): void {
    $user = facultyIn(null, ['login_id' => 'EMP-26-909']);
    $user->assignRole(RoleName::Admin->value);

    app('auth')->forgetGuards();
    $this->postJson('/api/v1/auth/login', [
        'login' => 'EMP-26-909',
        'password' => UserFactory::PASSWORD,
        'device_name' => 'Android App',
    ])->assertForbidden();

    expect($user->tokens()->count())->toBe(0);
});

it('does not let the API open a lecture without the attendance.mark permission', function (): void {
    $setup = attendanceSetup(students: 1);
    Role::findByName(RoleName::Faculty->value)->revokePermissionTo('attendance.mark');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $token = $setup->teacher->createToken('fac', ['faculty:read', 'faculty:attendance'])->plainTextToken;
    app('auth')->forgetGuards();

    $this->withToken($token)->postJson('/api/v1/faculty/lectures/open', [
        'subject_allocation_id' => $setup->allocation->id,
        'period_id' => $setup->period->id,
        'timetable_entry_id' => $setup->entry->id,
    ])->assertForbidden();

    expect(AttendanceSession::query()->count())->toBe(0);
});

it('leaves the dashboard cache alone when a fee refresh changes nothing', function (): void {
    $setup = feeSetup(students: 1);
    $invoice = $setup->invoice->fresh()->load('installments');
    $ledger = app(FeeLedgerService::class);

    $ledger->refresh($invoice);
    $version = DashboardCache::version('admin');

    $ledger->refresh($invoice->fresh()->load('installments'));

    expect(DashboardCache::version('admin'))->toBe($version);
});

it('shows the Assign batches link to the HOD of the division department', function (): void {
    $setup = admissionSetup();
    $hod = hodOf($setup->department);

    $this->actingAs($hod)
        ->get(route('academic.divisions'))
        ->assertOk()
        ->assertSee('Assign batches');
});
