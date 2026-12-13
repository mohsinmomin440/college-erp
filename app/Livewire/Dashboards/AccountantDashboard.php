<?php

declare(strict_types=1);

namespace App\Livewire\Dashboards;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\Dashboard\AccountantDashboardService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Accountant finance & fee collection dashboard (/accountant/dashboard). */
final class AccountantDashboard extends Component
{
    public function mount(): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        abort_unless($actor->hasRole(RoleName::Accountant->value), 403);
    }

    public function render(AccountantDashboardService $service): View
    {
        $data = $service->metrics();

        return view('livewire.dashboards.accountant', $data)->title(__('Accountant dashboard'));
    }
}
