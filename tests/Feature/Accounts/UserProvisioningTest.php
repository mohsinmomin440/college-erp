<?php

declare(strict_types=1);

use App\DTOs\StaffData;
use App\Enums\EmploymentStatus;
use App\Enums\StaffType;
use App\Enums\UserStatus;
use App\Events\StaffInvited;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Accounts\UserProvisioningService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    seedRoles();
    $this->service = app(UserProvisioningService::class);
});

function staffData(StaffType $type, array $overrides = []): StaffData
{
    return StaffData::fromArray($overrides + [
        'name' => 'Riya Desai', 'email' => 'riya@college.test', 'phone' => '9876543210',
        'type' => $type->value, 'designation' => 'Lecturer',
        'department_id' => $type === StaffType::Faculty ? Department::factory()->create()->id : null,
        'joining_date' => '2024-06-01',
    ]);
}

it('creates an invited faculty with role, profile and EMP-YY-NNNN code', function () {
    Event::fake([StaffInvited::class]);

    $user = $this->service->createStaff(staffData(StaffType::Faculty));
    $code = 'EMP-'.now()->format('y').'-0001';

    expect($user->status)->toBe(UserStatus::Invited)
        ->and($user->login_id)->toBe($code)
        ->and($user->hasRole('faculty'))->toBeTrue()
        ->and($user->faculty->employee_code)->toBe($code)
        ->and($user->faculty->status)->toBe(EmploymentStatus::Active);

    Event::assertDispatched(StaffInvited::class, fn ($e) => $e->user->is($user));
});

it('creates accountants and admins with a staff profile and sequential codes', function () {
    Event::fake([StaffInvited::class]);

    $accountant = $this->service->createStaff(staffData(StaffType::Accountant, ['email' => 'a@college.test', 'phone' => null]));
    $admin = $this->service->createStaff(staffData(StaffType::Admin, ['email' => 'b@college.test', 'phone' => null]));

    expect($accountant->hasRole('accountant'))->toBeTrue()
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and(StaffProfile::query()->count())->toBe(2)
        ->and(Faculty::query()->count())->toBe(0)
        ->and($admin->login_id)->toEndWith('-0002');
});

it('rolls everything back when a step fails (duplicate email)', function () {
    Event::fake([StaffInvited::class]);
    User::factory()->create(['email' => 'riya@college.test']);

    expect(fn () => $this->service->createStaff(staffData(StaffType::Faculty)))->toThrow(UniqueConstraintViolationException::class);

    expect(User::query()->count())->toBe(1)
        ->and(Faculty::query()->count())->toBe(0);
    Event::assertNotDispatched(StaffInvited::class);
});

it('requires a department for faculty', function () {
    expect(fn () => $this->service->createStaff(staffData(StaffType::Faculty, ['department_id' => null])))
        ->toThrow(InvalidArgumentException::class);
});
