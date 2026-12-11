<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ActiveRole;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "/" and "/dashboard" → the active role's dashboard. */
final class DashboardController extends Controller
{
    public function __invoke(Request $request, ActiveRole $activeRole): RedirectResponse|View
    {
        /** @var User $user */
        $user = $request->user();
        $route = $activeRole->dashboardRoute($user);

        if ($route === 'dashboard') {
            return view('dashboards.home');
        }

        return redirect()->route($route);
    }
}
