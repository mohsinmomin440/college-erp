<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\User;
use Database\Factories\UserFactory;
use PragmaRX\Google2FA\Google2FA;

beforeEach(fn () => seedRoles());

function login(string $login, string $password = UserFactory::PASSWORD, string $ip = '10.0.0.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(route('login.store'), ['login' => $login, 'password' => $password]);
}

it('shows the login page to guests and redirects guests away from the app', function () {
    $this->get('/login')->assertOk()->assertSee('Login ID or email');
    $this->get('/dashboard')->assertRedirect('/login');
});

it('logs in with the login ID', function () {
    $user = facultyIn(null, ['login_id' => 'EMP-26-0042']);

    login('EMP-26-0042')->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull()
        ->and($user->fresh()->last_login_ip)->toBe('10.0.0.1');
    $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'event' => 'login', 'subject_id' => $user->id]);
});

it('logs in with the email, case-insensitively', function () {
    $user = facultyIn(null, ['email' => 'asha@college.test']);

    login('Asha@College.TEST')->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

it('validates the login form', function () {
    $this->post(route('login.store'), [])->assertSessionHasErrors(['login', 'password']);
    $this->assertGuest();
});

it('gives the same generic error for a wrong password and an unknown account', function () {
    $user = facultyIn();

    login($user->login_id, 'Wrong@Pass123')->assertSessionHasErrors(['login' => __('auth.failed')]);
    login('nobody@nowhere.test')->assertSessionHasErrors(['login' => __('auth.failed')]);

    $this->assertGuest();
});

it('blocks invited, inactive and suspended users with the same generic message', function (string $state) {
    $user = User::factory()->{$state}()->create(['password' => UserFactory::PASSWORD]);

    login($user->login_id)->assertSessionHasErrors(['login' => __('auth.failed')]);

    $this->assertGuest();
})->with(['inactive', 'suspended', 'invited']);

it('rate limits to 5 attempts per minute per login ID and IP', function () {
    $user = facultyIn();

    foreach (range(1, 5) as $i) {
        login($user->login_id, 'Wrong@Pass123');
    }

    // Even the right password is refused while throttled…
    login($user->login_id)->assertSessionHasErrors('login');
    $this->assertGuest();
    expect(session('errors')->first('login'))->toContain('Too many login attempts');

    // …but another IP is not throttled by the per-IP limiter.
    login($user->login_id, UserFactory::PASSWORD, '10.0.0.2')->assertRedirect(route('dashboard'));
});

it('locks the account for 15 minutes after 10 failures from any IP', function () {
    $user = facultyIn();

    foreach (range(1, 10) as $i) {
        login($user->login_id, 'Wrong@Pass123', '10.1.0.'.$i);
    }

    login($user->login_id, UserFactory::PASSWORD, '10.9.9.9')->assertSessionHasErrors('login');
    $this->assertGuest();

    $this->travel(16)->minutes();

    login($user->login_id, UserFactory::PASSWORD, '10.9.9.9')->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

it('logs out and invalidates the session', function () {
    $user = facultyIn();

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));

    $this->assertGuest();
    $this->assertDatabaseHas('activity_log', ['event' => 'logout', 'subject_id' => $user->id]);
});

it('logs out a user who was deactivated mid-session', function () {
    $user = facultyIn();
    $this->actingAs($user)->get(route('faculty.dashboard'))->assertOk();

    $user->forceFill(['status' => UserStatus::Inactive])->save();

    $this->get(route('faculty.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

describe('two-factor login', function () {
    it('asks for a code instead of logging in', function () {
        $secret = (new Google2FA)->generateSecretKey();
        $user = facultyIn();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

        login($user->login_id)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->post(route('two-factor.challenge.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.challenge.store'), ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    });

    it('accepts a recovery code only once', function () {
        $user = userWithRole(RoleName::Admin);

        login($user->login_id);
        $this->post(route('two-factor.challenge.store'), ['code' => 'recovery-code-1'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        expect($user->fresh()->two_factor_recovery_codes)->toBe(['RECOVERY-CODE-2']);

        $this->post(route('logout'));
        login($user->login_id);
        $this->post(route('two-factor.challenge.store'), ['code' => 'RECOVERY-CODE-1'])->assertSessionHasErrors('code');
        $this->assertGuest();
    });

    it('cannot reuse the same TOTP code', function () {
        $user = userWithRole(RoleName::Admin);
        $code = (new Google2FA)->getCurrentOtp($user->two_factor_secret);

        login($user->login_id);
        $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        login($user->login_id);
        $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    });

    it('expires the pending challenge', function () {
        $user = userWithRole(RoleName::Admin);
        login($user->login_id);

        $this->travel(6)->minutes();

        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    });

    it('cannot open the challenge without a pending login', function () {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    });
});
