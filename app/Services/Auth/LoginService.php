<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checks credentials (Module 1, roadmap 5.3-E):
 *  - login by login_id or email;
 *  - 5 attempts/min per login_id + IP, lockout 15 min after 10 failures per login_id;
 *  - invited/inactive/suspended users fail with the same generic message, so
 *    the response never reveals whether an account exists.
 * It does not touch the session: the controller logs the user in.
 */
final class LoginService
{
    public function __construct(
        private readonly AuthAuditService $audit,
        private readonly TwoFactorService $twoFactor,
    ) {}

    /**
     * Second step for users with 2FA: TOTP or recovery code, 5 tries per minute.
     *
     * @throws ValidationException
     */
    public function verifyTwoFactor(User $user, string $code, string $ip): void
    {
        $key = 'two-factor-challenge:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, (int) config('erp.security.login_max_attempts_per_minute', 5))) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'code' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
            ]);
        }

        if (! $user->status->canLogin() || ! $this->twoFactor->verify($user, $code)) {
            RateLimiter::hit($key, 60);
            $this->audit->failedLogin($user, $user->login_id, $ip);

            throw ValidationException::withMessages(['code' => __('The authentication code is invalid.')]);
        }

        RateLimiter::clear($key);
    }

    /**
     * @throws ValidationException
     */
    public function attempt(string $login, string $password, string $ip): User
    {
        $login = trim($login);
        $this->ensureNotThrottled($login, $ip);

        $user = $this->findByLogin($login);

        // Always hash-check (even for unknown users) so timing does not leak existence.
        $valid = Hash::check($password, $user !== null ? $user->password : $this->dummyHash());

        if ($user === null || ! $valid || ! $user->status->canLogin()) {
            $this->hit($login, $ip);
            $this->audit->failedLogin($user, $login, $ip);

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        $this->clear($login, $ip);

        return $user;
    }

    public function findByLogin(string $login): ?User
    {
        $login = trim($login);

        if ($login === '') {
            return null;
        }

        return User::query()
            ->where(fn ($q) => $q->where('login_id', $login)->orWhere('email', mb_strtolower($login)))
            ->first();
    }

    /** Called after a fully successful login (incl. 2FA). */
    public function recordSuccessfulLogin(User $user, string $ip): void
    {
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->saveQuietly();
        $this->audit->login($user, $ip);
    }

    /**
     * @throws ValidationException
     */
    private function ensureNotThrottled(string $login, string $ip): void
    {
        $perMinute = (int) config('erp.security.login_max_attempts_per_minute', 5);
        $lockoutAfter = (int) config('erp.security.lockout_after_failures', 10);

        $seconds = 0;

        if (RateLimiter::tooManyAttempts($this->lockoutKey($login), $lockoutAfter)) {
            $seconds = RateLimiter::availableIn($this->lockoutKey($login));
        } elseif (RateLimiter::tooManyAttempts($this->throttleKey($login, $ip), $perMinute)) {
            $seconds = RateLimiter::availableIn($this->throttleKey($login, $ip));
        }

        if ($seconds > 0) {
            throw ValidationException::withMessages([
                'login' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
            ]);
        }
    }

    private function hit(string $login, string $ip): void
    {
        RateLimiter::hit($this->throttleKey($login, $ip), 60);
        RateLimiter::hit($this->lockoutKey($login), (int) config('erp.security.lockout_minutes', 15) * 60);
    }

    private function clear(string $login, string $ip): void
    {
        RateLimiter::clear($this->throttleKey($login, $ip));
        RateLimiter::clear($this->lockoutKey($login));
    }

    private function throttleKey(string $login, string $ip): string
    {
        return 'login:'.sha1(Str::lower($login).'|'.$ip);
    }

    private function lockoutKey(string $login): string
    {
        return 'login-lockout:'.sha1(Str::lower($login));
    }

    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }
}
