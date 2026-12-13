<?php

declare(strict_types=1);

namespace App\Livewire\Dashboards;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\Dashboard\AdminDashboardService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Admin / Super Admin dashboard (/admin/dashboard). */
final class AdminDashboard extends Component
{
    public function mount(): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        abort_unless($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]), 403);
    }

    public function render(AdminDashboardService $service): View
    {
        /** @var User $actor */
        $actor = auth()->user();
        $data = $service->metrics();
        $notices = $service->recentNotices($actor);

        return view('livewire.dashboards.admin', [
            'kpis' => $data['kpis'],
            'charts' => $data['charts'],
            'notices' => $notices,
        ])->title(__('Admin dashboard'));
    }
}
