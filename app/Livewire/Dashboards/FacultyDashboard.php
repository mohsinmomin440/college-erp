<?php

declare(strict_types=1);

namespace App\Livewire\Dashboards;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\Dashboard\FacultyDashboardService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Faculty personal real-time dashboard (/faculty/dashboard). */
final class FacultyDashboard extends Component
{
    public function mount(): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        abort_unless($actor->hasRole(RoleName::Faculty->value), 403);
    }

    public function render(FacultyDashboardService $service): View
    {
        /** @var User $actor */
        $actor = auth()->user();
        $data = $service->forUser($actor);

        return view('livewire.dashboards.faculty', $data)->title(__('Faculty dashboard'));
    }
}
