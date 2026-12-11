<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Revokes a user's other sessions (database driver) and API tokens. Sessions
 * on other drivers are also cut off by the AuthenticateSession middleware
 * (password hash changes) and EnsureActiveUser (status changes).
 */
final class SessionService
{
    public function revokeAll(User $user, ?string $except = null, bool $tokens = false): void
    {
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->when($except !== null, fn ($q) => $q->where('id', '!=', $except))
                ->delete();
        }

        if ($tokens) {
            $user->tokens()->delete();
            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        }
    }
}
