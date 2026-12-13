<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user deactivated/suspended mid-session is logged out on the next request.
 */
final class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->status->canLogin()) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                /** @var mixed $token */
                $token = $user->currentAccessToken();

                if ($token instanceof PersonalAccessToken) {
                    $token->delete();
                }

                abort(401, 'Unauthenticated.');
            }

            return redirect()->route('login')->withErrors(['login' => 'Your session has ended. Please log in again.']);
        }

        return $next($request);
    }
}
