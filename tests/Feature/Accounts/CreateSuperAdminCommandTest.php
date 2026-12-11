<?php

declare(strict_types=1);

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates a super admin (seeding roles if needed)', function () {
    $this->artisan('erp:create-super-admin', ['--name' => 'Root', '--email' => 'Root@College.test', '--password' => 'Strong@Pass123', '--no-interaction' => true])
        ->assertSuccessful();

    $user = User::query()->where('email', 'root@college.test')->firstOrFail();
    expect($user->isSuperAdmin())->toBeTrue()
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->login_id)->toBe('root@college.test')
        ->and(Hash::check('Strong@Pass123', $user->password))->toBeTrue()
        ->and($user->hasTwoFactorEnabled())->toBeFalse(); // enforced at first login
});

it('rejects a weak password and a duplicate email', function () {
    $this->artisan('erp:create-super-admin', ['--name' => 'Root', '--email' => 'root@college.test', '--password' => 'weak', '--no-interaction' => true])
        ->assertFailed();
    expect(User::query()->count())->toBe(0);

    User::factory()->create(['email' => 'root@college.test']);
    $this->artisan('erp:create-super-admin', ['--name' => 'Root', '--email' => 'root@college.test', '--password' => 'Strong@Pass123', '--no-interaction' => true])
        ->assertFailed();
});
