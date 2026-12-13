<?php

declare(strict_types=1);

namespace App\Livewire\Dashboards;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\Dashboard\HodDashboardService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** HOD department-scoped dashboard (/hod/dashboard). */
final class HodDashboard extends Component
{
    public function mount(): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        abort_unless($actor->hasRole(RoleName::Hod->value), 403);
    }

    public function render(HodDashboardService $service): View
    {
        /** @var User $actor */
        $actor = auth()->user();
        $data = $service->metrics($actor);
        $notices = $service->recentNotices($actor);

        return view('livewire.dashboards.hod', [
            'hasDepartment' => $data['hasDepartment'],
            'kpis' => $data['kpis'],
            'charts' => $data['charts'],
            'complianceWatch' => $data['complianceWatch'],
            'notices' => $notices,
        ])->title(__('HOD dashboard'));
    }
}
