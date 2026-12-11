<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Enums\UserStatus;
use App\Exceptions\Domain\InvalidInviteException;
use App\Models\User;
use App\Notifications\StaffInviteNotification;
use App\Services\Auth\AuthAuditService;
use App\Services\Auth\PasswordService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Invite links (roadmap 5.3-B.3): signed, expire after 48h, single use.
 * Only a SHA-256 of the token is stored; resending replaces it, so older links stop working.
 */
final class InviteService
{
    public function __construct(
        private readonly PasswordService $passwords,
        private readonly AuthAuditService $audit,
    ) {}

    /** Create a fresh token and email the link. Returns the URL (useful for tests/logs). */
    public function send(User $user): string
    {
        if ($user->status !== UserStatus::Invited) {
            throw new InvalidInviteException('Only invited accounts can receive an invitation.');
        }

        if ($user->email === null) {
            throw new InvalidInviteException('This account has no email address.');
        }

        $token = Str::random(64);
        $expiresAt = now()->addHours((int) config('erp.security.invite_ttl_hours', 48));

        $user->forceFill(['invite_token' => hash('sha256', $token), 'invited_at' => now()])->saveQuietly();

        $url = URL::temporarySignedRoute('invite.show', $expiresAt, ['user' => $user->getKey(), 'token' => $token]);

        $user->notify(new StaffInviteNotification($url, $expiresAt, $user->login_id));

        return $url;
    }

    /** The invited user for a link, or null if the link is unknown, used or replaced. */
    public function find(int $userId, string $token): ?User
    {
        $user = User::query()->find($userId);

        if ($user === null
            || $user->status !== UserStatus::Invited
            || $user->invite_token === null
            || ! hash_equals($user->invite_token, hash('sha256', $token))) {
            return null;
        }

        return $user;
    }

    /**
     * Set the first password and activate the account. The link proves the
     * user owns the email address, so it also marks the email verified.
     */
    public function accept(int $userId, string $token, string $password): User
    {
        return DB::transaction(function () use ($userId, $token, $password): User {
            // Lock the row so two tabs submitting at once cannot both succeed.
            $user = User::query()->whereKey($userId)->lockForUpdate()->first();

            if ($user === null || $this->find($userId, $token) === null) {
                throw new InvalidInviteException;
            }

            $user->forceFill([
                'password' => $password,
                'status' => UserStatus::Active,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'invite_token' => null,
                'must_change_password' => false,
            ])->save();

            $this->passwords->remember($user);
            $this->audit->record('invite_accepted', 'Invitation accepted', $user);

            return $user;
        });
    }
}
