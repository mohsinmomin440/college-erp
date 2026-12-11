<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\PasswordResetController;
use App\Models\User;
use App\Services\Auth\PasswordService;
use App\Services\Auth\SessionService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => seedRoles());

describe('change password', function () {
    it('changes the password and clears must_change_password', function () {
        $user = facultyIn(null, ['must_change_password' => true]);

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'Secret@12345',
            'password' => 'Brand@New12345',
            'password_confirmation' => 'Brand@New12345',
        ])->assertRedirect(route('dashboard'));

        $user->refresh();
        expect(Hash::check('Brand@New12345', $user->password))->toBeTrue()
            ->and($user->must_change_password)->toBeFalse()
            ->and($user->passwordHistories()->count())->toBe(1);
    });

    it('validates the current password and the password policy', function (array $input, string $field) {
        $this->actingAs(facultyIn())->put(route('account.password.update'), $input + [
            'current_password' => 'Secret@12345',
            'password_confirmation' => $input['password'] ?? '',
        ])->assertSessionHasErrors($field);
    })->with([
        'wrong current' => [['current_password' => 'nope', 'password' => 'Brand@New12345'], 'current_password'],
        'too short' => [['password' => 'Ab@1short'], 'password'],
        'no symbol' => [['password' => 'BrandNew12345'], 'password'],
        'no upper' => [['password' => 'brand@new12345'], 'password'],
    ]);

    it('does not allow reusing the current or the last 3 passwords', function () {
        $user = facultyIn();
        $passwords = app(PasswordService::class);

        foreach (['First@Pass1234', 'Second@Pass1234', 'Third@Pass1234'] as $p) {
            $passwords->update($user, $p);
        }

        $change = fn (string $current, string $new) => $this->actingAs($user->fresh())->put(route('account.password.update'), [
            'current_password' => $current, 'password' => $new, 'password_confirmation' => $new,
        ]);

        $change('Third@Pass1234', 'Third@Pass1234')->assertSessionHasErrors('password');
        $change('Third@Pass1234', 'First@Pass1234')->assertSessionHasErrors('password');
        $change('Third@Pass1234', 'Fourth@Pass1234')->assertSessionHasNoErrors();

        // Only the last 3 are kept, so the original factory password is usable again later.
        expect($user->passwordHistories()->count())->toBe(3);
    });

    it('logs out other devices when the password changes', function () {
        config(['session.driver' => 'database']);
        $user = facultyIn();
        DB::table('sessions')->insert([
            ['id' => 'current', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ]);

        app(PasswordService::class)->update($user, 'Brand@New12345', keepSessionId: 'current');

        expect(DB::table('sessions')->pluck('id')->all())->toBe(['current']);
    });

    it('revokes sessions and API tokens on demand', function () {
        config(['session.driver' => 'database']);
        $user = facultyIn();
        $user->createToken('phone');
        DB::table('sessions')->insert(['id' => 'x', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        app(SessionService::class)->revokeAll($user, tokens: true);

        expect(DB::table('sessions')->count())->toBe(0)
            ->and($user->tokens()->count())->toBe(0);
    });
});

describe('forgot / reset password', function () {
    it('sends a reset link to an active account', function () {
        Notification::fake();
        $user = facultyIn(null, ['email' => 'asha@college.test']);

        $this->post(route('password.email'), ['email' => 'ASHA@college.test'])
            ->assertSessionHas('status', PasswordResetController::SENT_MESSAGE);

        Notification::assertSentTo($user, ResetPassword::class);
    });

    it('answers the same way for unknown and inactive accounts without sending anything', function () {
        Notification::fake();
        User::factory()->inactive()->create(['email' => 'gone@college.test']);

        $this->post(route('password.email'), ['email' => 'gone@college.test'])->assertSessionHas('status', PasswordResetController::SENT_MESSAGE);
        $this->post(route('password.email'), ['email' => 'nobody@college.test'])->assertSessionHas('status', PasswordResetController::SENT_MESSAGE);

        Notification::assertNothingSent();
    });

    it('resets the password with a valid token and rejects reuse', function () {
        Notification::fake();
        $user = facultyIn(null, ['email' => 'asha@college.test']);
        $this->post(route('password.email'), ['email' => 'asha@college.test']);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->get(route('password.reset', ['token' => $token, 'email' => 'asha@college.test']))->assertOk();

        $this->post(route('password.update'), [
            'token' => $token, 'email' => 'asha@college.test',
            'password' => 'Secret@12345', 'password_confirmation' => 'Secret@12345',
        ])->assertSessionHasErrors('password');

        $this->post(route('password.update'), [
            'token' => $token, 'email' => 'asha@college.test',
            'password' => 'Brand@New12345', 'password_confirmation' => 'Brand@New12345',
        ])->assertRedirect(route('login'));

        expect(Hash::check('Brand@New12345', $user->fresh()->password))->toBeTrue();

        // Token is single use.
        $this->post(route('password.update'), [
            'token' => $token, 'email' => 'asha@college.test',
            'password' => 'Other@New12345', 'password_confirmation' => 'Other@New12345',
        ])->assertSessionHasErrors('email');
    });

    it('rejects an invalid token', function () {
        facultyIn(null, ['email' => 'asha@college.test']);

        $this->post(route('password.update'), [
            'token' => 'bogus', 'email' => 'asha@college.test',
            'password' => 'Brand@New12345', 'password_confirmation' => 'Brand@New12345',
        ])->assertSessionHasErrors('email');
    });
});
