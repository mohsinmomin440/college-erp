<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Forgot/reset password through Laravel's broker. Only active accounts get a
 * link; the response is the same either way (no account enumeration).
 */
final class PasswordResetService
{
    public function __construct(private readonly PasswordService $passwords) {}

    public function sendLink(string $email): void
    {
        Password::broker()->sendResetLink([
            'email' => mb_strtolower(trim($email)),
            'status' => UserStatus::Active->value,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function reset(string $email, string $token, string $password): void
    {
        $status = Password::broker()->reset(
            [
                'email' => mb_strtolower(trim($email)),
                'token' => $token,
                'password' => $password,
                'status' => UserStatus::Active->value,
            ],
            function (User $user, string $password): void {
                if ($this->passwords->isReused($user, $password)) {
                    throw ValidationException::withMessages([
                        'password' => __('You cannot reuse your current password or one of your last :count passwords.', ['count' => (string) config('erp.security.password_history', 3)]),
                    ]);
                }

                $this->passwords->update($user, $password, null, 'password_reset');
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('This password reset link is invalid or has expired.')]);
        }
    }
}
