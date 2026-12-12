<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum API token lifecycle for Student, Parent, and Faculty users (Module 17).
 * Caps tokens at MAX_TOKENS_PER_USER (5) and sets 30-day expiration from config.
 */
final class ApiTokenService
{
    public const MAX_TOKENS_PER_USER = 5;

    public function __construct(
        private readonly LoginService $logins,
        private readonly AuthAuditService $audit,
    ) {}

    /**
     * Resolve Sanctum token abilities from the user's roles.
     * Admin / Super Admin / Accountant / HOD-only receive an empty list (403 on API login).
     *
     * @return list<string>
     */
    public function abilitiesFor(User $user): array
    {
        $abilities = [];

        if ($user->hasRole(RoleName::Student->value)) {
            $abilities[] = 'student:read';
        }

        if ($user->hasRole(RoleName::Parent->value)) {
            $abilities[] = 'parent:read';
        }

        if ($user->hasRole(RoleName::Faculty->value)) {
            $abilities[] = 'faculty:read';
            $abilities[] = 'faculty:attendance';
        }

        return array_values(array_unique($abilities));
    }

    /**
     * Issue a personal access token, pruning oldest tokens beyond MAX_TOKENS_PER_USER.
     *
     * @param  list<string>  $abilities
     * @return array{token: string, expires_at: Carbon, abilities: list<string>}
     */
    public function issueToken(User $user, string $deviceName, array $abilities, string $ip): array
    {
        $minutes = (int) config('sanctum.expiration', 43200);
        $expiresAt = now()->addMinutes($minutes > 0 ? $minutes : 43200);

        $plainTextToken = DB::transaction(function () use ($user, $deviceName, $abilities, $expiresAt, $ip): string {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $keepIds = $user->tokens()
                ->orderByDesc('id')
                ->limit(self::MAX_TOKENS_PER_USER - 1)
                ->pluck('id')
                ->all();

            if ($keepIds !== []) {
                $user->tokens()->whereNotIn('id', $keepIds)->delete();
            }

            $created = $user->createToken($deviceName, $abilities, $expiresAt);
            $this->logins->recordSuccessfulLogin($user, $ip);

            return $created->plainTextToken;
        });

        return [
            'token' => $plainTextToken,
            'expires_at' => $expiresAt,
            'abilities' => $abilities,
        ];
    }

    public function revokeCurrentToken(User $user): void
    {
        /** @var mixed $token */
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        $this->audit->logout($user);
    }
}
