<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ConfirmTwoFactorRequest;
use App\Http\Requests\Account\DisableTwoFactorRequest;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class TwoFactorController extends Controller
{
    private const SECRET_KEY = 'two_factor.setup_secret';

    public function show(Request $request, TwoFactorService $twoFactor): View
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return view('account.two-factor', ['user' => $user, 'enabled' => true]);
        }

        $secret = (string) ($request->session()->get(self::SECRET_KEY) ?: $twoFactor->generateSecret());
        $request->session()->put(self::SECRET_KEY, $secret);

        return view('account.two-factor', [
            'user' => $user,
            'enabled' => false,
            'secret' => $secret,
            'qr' => $twoFactor->qrCodeSvg($user, $secret),
        ]);
    }

    public function store(ConfirmTwoFactorRequest $request, TwoFactorService $twoFactor): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $secret = (string) $request->session()->get(self::SECRET_KEY, '');

        if ($secret === '' || $user->hasTwoFactorEnabled()) {
            return redirect()->route('account.two-factor.show');
        }

        $codes = $twoFactor->enable($user, $secret, (string) $request->validated('code'));
        $request->session()->forget(self::SECRET_KEY);

        Toast::success(__('Two-factor authentication is on.'));

        return redirect()->route('account.two-factor.show')->with('recovery_codes', $codes);
    }

    public function destroy(DisableTwoFactorRequest $request, TwoFactorService $twoFactor): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $twoFactor->disable($user);

        Toast::success(__('Two-factor authentication is off.'));

        return redirect()->route('account.two-factor.show');
    }
}
