<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

beforeEach(fn () => seedRoles());

it('forces users with must_change_password to the change-password page', function () {
    $user = facultyIn(null, ['must_change_password' => true]);

    $this->actingAs($user)->get(route('faculty.dashboard'))->assertRedirect(route('account.password.edit'));
    $this->get(route('account.security'))->assertRedirect(route('account.password.edit'));
    $this->get(route('account.password.edit'))->assertOk()->assertSee('You must choose a new password');
});

it('lets must_change_password users log out', function () {
    $user = facultyIn(null, ['must_change_password' => true]);

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('requires 2FA setup for admin, accountant and super admin', function (RoleName $role) {
    $user = User::factory()->create();
    $user->assignRole($role->value);

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('account.two-factor.show'));
    $this->get(route('account.two-factor.show'))->assertOk()->assertSee('Your role requires two-factor authentication');
})->with([RoleName::Admin, RoleName::Accountant, RoleName::SuperAdmin]);

it('does not require 2FA for faculty', function () {
    $this->actingAs(facultyIn())->get(route('faculty.dashboard'))->assertOk();
});

it('enables 2FA with a valid code and shows recovery codes once', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::Admin->value);

    $this->actingAs($user)->get(route('account.two-factor.show'))->assertOk()->assertSee('<svg', false);
    $secret = session('two_factor.setup_secret');

    $this->post(route('account.two-factor.store'), ['code' => '123'])->assertSessionHasErrors('code');
    $this->post(route('account.two-factor.store'), ['code' => '000000'])->assertSessionHasErrors('code');

    $this->post(route('account.two-factor.store'), ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertRedirect(route('account.two-factor.show'))
        ->assertSessionHas('recovery_codes');

    $user->refresh();
    expect($user->hasTwoFactorEnabled())->toBeTrue()
        ->and($user->two_factor_recovery_codes)->toHaveCount(8)
        ->and($user->getRawOriginal('two_factor_secret'))->not->toBe($secret); // encrypted at rest

    $this->get(route('admin.dashboard'))->assertOk();
});

it('lets faculty turn 2FA off with their password but not privileged roles', function () {
    $faculty = User::factory()->withTwoFactor()->create();
    $faculty->assignRole(RoleName::Faculty->value);

    $this->actingAs($faculty)->delete(route('account.two-factor.destroy'), ['current_password' => 'wrong'])
        ->assertSessionHasErrors('current_password');
    $this->delete(route('account.two-factor.destroy'), ['current_password' => 'Secret@12345'])
        ->assertRedirect(route('account.two-factor.show'));
    expect($faculty->fresh()->hasTwoFactorEnabled())->toBeFalse();

    $admin = userWithRole(RoleName::Admin);
    $this->actingAs($admin)->delete(route('account.two-factor.destroy'), ['current_password' => 'Secret@12345'])->assertForbidden();
    expect($admin->fresh()->hasTwoFactorEnabled())->toBeTrue();
});
