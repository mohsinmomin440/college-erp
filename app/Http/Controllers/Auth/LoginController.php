<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\Auth\AuthAuditService;
use App\Services\Auth\LoginService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class LoginController extends Controller
{
    use CompletesLogin;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, LoginService $logins): RedirectResponse
    {
        $user = $logins->attempt((string) $request->validated('login'), (string) $request->validated('password'), (string) $request->ip());
        $remember = $request->boolean('remember');

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put(self::PENDING_KEY, [
                'id' => $user->id,
                'remember' => $remember,
                'expires' => now()->addMinutes((int) config('erp.security.two_factor_challenge_ttl_minutes', 5))->getTimestamp(),
            ]);

            return redirect()->route('two-factor.challenge');
        }

        return $this->completeLogin($request, $user, $remember, $logins);
    }

    public function destroy(Request $request, AuthAuditService $audit): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $audit->logout($user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
