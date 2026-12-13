<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Models\User;
use App\Services\Auth\PasswordService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('account.password');
    }

    public function update(ChangePasswordRequest $request, PasswordService $passwords): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $passwords->update($user, (string) $request->validated('password'), $request->session()->getId());

        Toast::success(__('Password changed. Other devices have been logged out.'));

        return redirect()->route('dashboard');
    }
}
