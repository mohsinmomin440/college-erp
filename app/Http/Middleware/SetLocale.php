<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets Laravel + Carbon locale on web requests from the authenticated user's
 * preference, session locale (for guests), or default app locale (Phase 7D).
 */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys((array) config('erp.supported_locales', ['en' => 'English', 'gu' => 'ગુજરાતી']));
        $default = (string) config('app.locale', 'en');

        $user = $request->user();
        $candidate = $user instanceof User
            ? $user->locale
            : ($request->hasSession() ? (string) $request->session()->get('locale', $default) : $default);

        $locale = in_array($candidate, $supported, true) ? $candidate : $default;

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
