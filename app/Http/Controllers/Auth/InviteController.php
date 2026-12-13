<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Exceptions\Domain\InvalidInviteException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInviteRequest;
use App\Services\Accounts\InviteService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Set-password page reached from the signed invite link (roadmap 5.3-B.3). */
final class InviteController extends Controller
{
    public function show(Request $request, InviteService $invites, int $user, string $token): Response
    {
        $invited = $request->hasValidSignature() ? $invites->find($user, $token) : null;

        if ($invited === null) {
            return $this->invalid();
        }

        return response()->view('auth.set-password', ['user' => $invited, 'action' => $request->fullUrl()]);
    }

    public function store(AcceptInviteRequest $request, InviteService $invites, int $user, string $token): Response|RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->invalid();
        }

        try {
            $invites->accept($user, $token, (string) $request->validated('password'));
        } catch (InvalidInviteException) {
            return $this->invalid();
        }

        Toast::success(__('Your password is set. You can now log in.'));

        return redirect()->route('login');
    }

    private function invalid(): Response
    {
        return response()->view('auth.invite-invalid', [], 410);
    }
}
