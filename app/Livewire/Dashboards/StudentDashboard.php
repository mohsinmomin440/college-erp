<?php

declare(strict_types=1);

namespace App\Livewire\Dashboards;

use App\Enums\RoleName;
use App\Models\Student;
use App\Models\User;
use App\Services\Dashboard\StudentDashboardService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Student personal dashboard (/student/dashboard). */
final class StudentDashboard extends Component
{
    public function mount(): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        abort_unless($actor->hasRole(RoleName::Student->value), 403);
    }

    public function render(StudentDashboardService $service): View
    {
        /** @var User $actor */
        $actor = auth()->user();
        /** @var Student|null $student */
        $student = $actor->student()->first();

        if ($student === null) {
            return view('livewire.dashboards.student', ['data' => null])->title(__('Student dashboard'));
        }

        return view('livewire.dashboards.student', [
            'data' => $service->forStudent($student, $actor),
        ])->title(__('Student dashboard'));
    }
}
