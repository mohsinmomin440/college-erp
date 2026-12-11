<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\PasswordHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Every password change goes through here: history (last N cannot be reused),
 * must_change_password cleared, other sessions and remember-me tokens revoked.
 */
final class PasswordService
{
    public function __construct(
        private readonly SessionService $sessions,
        private readonly AuthAuditService $audit,
    ) {}

    /** True when $plain equals the current password or one of the last N. */
    public function isReused(User $user, string $plain): bool
    {
        if ($user->exists && Hash::check($plain, $user->password)) {
            return true;
        }

        return $user->passwordHistories()
            ->latest('id')
            ->limit($this->historySize())
            ->pluck('password')
            ->contains(fn (string $hash): bool => Hash::check($plain, $hash));
    }

    /**
     * Set a new password. $keepSessionId keeps the caller's current session alive.
     */
    public function update(User $user, string $plain, ?string $keepSessionId = null, string $reason = 'password_changed'): void
    {
        DB::transaction(function () use ($user, $plain, $reason): void {
            $user->forceFill([
                'password' => $plain, // hashed by the cast
                'must_change_password' => false,
                'remember_token' => Str::random(60),
            ])->save();

            $this->remember($user);
            $this->audit->record($reason, 'Password changed', $user);
        });

        $this->sessions->revokeAll($user, except: $keepSessionId);
    }

    /** Store the current hash in history and keep only the last N. */
    public function remember(User $user): void
    {
        $user->passwordHistories()->create(['password' => $user->password]);

        $keep = $user->passwordHistories()->latest('id')->limit($this->historySize())->pluck('id');
        PasswordHistory::query()->where('user_id', $user->id)->whereNotIn('id', $keep)->delete();
    }

    private function historySize(): int
    {
        return max(1, (int) config('erp.security.password_history', 3));
    }
}
