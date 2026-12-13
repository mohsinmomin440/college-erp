<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\PasswordResetService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PasswordResetController extends Controller
{
    public const SENT_MESSAGE = 'If an active account uses this email, a password reset link has been sent to it.';

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(ForgotPasswordRequest $request, PasswordResetService $resets): RedirectResponse
    {
        $resets->sendLink((string) $request->validated('email'));

        // Same answer whether or not the account exists.
        return back()->with('status', __('If an active account uses this email, a password reset link has been sent to it.'));
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function update(ResetPasswordRequest $request, PasswordResetService $resets): RedirectResponse
    {
        $data = $request->validated();
        $resets->reset((string) $data['email'], (string) $data['token'], (string) $data['password']);

        Toast::success(__('Your password has been reset. Please log in.'));

        return redirect()->route('login');
    }
}
