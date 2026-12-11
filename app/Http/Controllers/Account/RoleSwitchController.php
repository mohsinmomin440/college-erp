<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\SwitchRoleRequest;
use App\Models\User;
use App\Support\ActiveRole;
use Illuminate\Http\RedirectResponse;

final class RoleSwitchController extends Controller
{
    public function __invoke(SwitchRoleRequest $request, ActiveRole $activeRole): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($activeRole->switch($user, (string) $request->validated('role')), 403);

        return redirect()->route($activeRole->dashboardRoute($user));
    }
}
