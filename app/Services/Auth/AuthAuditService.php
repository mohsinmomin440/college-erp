<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;

/**
 * Security events → activity log (log name "auth"). This is also the login
 * history (Module 1) until a dedicated screen exists.
 */
final class AuthAuditService
{
    public function login(User $user, string $ip): void
    {
        activity('auth')->causedBy($user)->performedOn($user)->event('login')
            ->withProperties(['ip' => $ip])->log('Logged in');
    }

    public function logout(User $user): void
    {
        activity('auth')->causedBy($user)->performedOn($user)->event('logout')->log('Logged out');
    }

    public function failedLogin(?User $user, string $login, string $ip): void
    {
        $logger = activity('auth')->event('login_failed')->withProperties(['login' => $login, 'ip' => $ip]);

        if ($user !== null) {
            $logger->performedOn($user);
        }

        $logger->log('Failed login');
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(string $event, string $description, User $subject, ?User $causer = null, array $properties = []): void
    {
        activity('auth')->causedBy($causer ?? $subject)->performedOn($subject)->event($event)
            ->withProperties($properties)->log($description);
    }
}
