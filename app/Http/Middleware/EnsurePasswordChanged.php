<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * must_change_password blocks everything except the change-password page and logout.
 */
final class EnsurePasswordChanged
{
    private const ALLOWED = ['account.password.edit', 'account.password.update', 'logout', 'api.v1.auth.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            if ($request->is('api/*')) {
                abort(403, 'Change your password on the website first.');
            }

            if ($request->expectsJson()) {
                abort(403, 'You must change your password first.');
            }

            return redirect()->route('account.password.edit');
        }

        return $next($request);
    }
}
