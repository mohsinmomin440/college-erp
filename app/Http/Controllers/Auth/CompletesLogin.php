<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\Auth\LoginService;
use App\Support\ActiveRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Shared final step of password login and the 2FA challenge. */
trait CompletesLogin
{
    private const PENDING_KEY = 'login.pending';

    private function completeLogin(Request $request, User $user, bool $remember, LoginService $logins): RedirectResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget([self::PENDING_KEY, ActiveRole::SESSION_KEY]);
        $logins->recordSuccessfulLogin($user, (string) $request->ip());

        return redirect()->intended(route('dashboard'));
    }
}
