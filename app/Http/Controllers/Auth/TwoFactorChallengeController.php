<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Models\User;
use App\Services\Auth\LoginService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class TwoFactorChallengeController extends Controller
{
    use CompletesLogin;

    public function create(Request $request): View|RedirectResponse
    {
        if ($this->pendingUser($request) === null) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function store(TwoFactorChallengeRequest $request, LoginService $logins): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()->route('login')->withErrors(['login' => __('Your login session expired. Please log in again.')]);
        }

        $logins->verifyTwoFactor($user, (string) $request->validated('code'), (string) $request->ip());

        /** @var array{remember: bool} $pending */
        $pending = $request->session()->get(self::PENDING_KEY);

        return $this->completeLogin($request, $user, (bool) $pending['remember'], $logins);
    }

    private function pendingUser(Request $request): ?User
    {
        /** @var array{id: int, remember: bool, expires: int}|null $pending */
        $pending = $request->session()->get(self::PENDING_KEY);

        if ($pending === null || $pending['expires'] < now()->getTimestamp()) {
            $request->session()->forget(self::PENDING_KEY);

            return null;
        }

        return User::query()->find($pending['id']);
    }
}
