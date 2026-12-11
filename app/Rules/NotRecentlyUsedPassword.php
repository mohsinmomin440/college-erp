<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\User;
use App\Services\Auth\PasswordService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Module 1: the current password and the last N cannot be reused. */
final class NotRecentlyUsedPassword implements ValidationRule
{
    public function __construct(private readonly ?User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->user === null || ! is_string($value)) {
            return;
        }

        if (app(PasswordService::class)->isReused($this->user, $value)) {
            $fail('You cannot reuse your current password or one of your last :count passwords.')
                ->translate(['count' => (string) config('erp.security.password_history', 3)]);
        }
    }
}
