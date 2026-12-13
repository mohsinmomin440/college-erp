<?php

declare(strict_types=1);

namespace App\Livewire\Dashboards;

use App\Enums\RoleName;
use App\Models\Student;
use App\Models\User;
use App\Services\Dashboard\StudentDashboardService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Parent dashboard with validated child switcher (/parent/dashboard?child=). */
final class ParentDashboard extends Component
{
    #[Url]
    public ?int $child = null;

    public function mount(StudentDashboardService $service): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        abort_unless($actor->hasRole(RoleName::Parent->value), 403);

        $children = $service->childrenForParent($actor);

        if ($this->child !== null && ! $children->contains('id', $this->child)) {
            abort(403);
        }

        if ($this->child === null) {
            $this->child = $children->first()?->id;
        }
    }

    public function render(StudentDashboardService $service): View
    {
        /** @var User $actor */
        $actor = auth()->user();
        $children = $service->childrenForParent($actor);

        /** @var Student|null $selected */
        $selected = null;

        if ($this->child !== null) {
            $selected = $children->firstWhere('id', $this->child);
            abort_if($selected === null, 403);
        } elseif ($children->isNotEmpty()) {
            $selected = $children->first();
            $this->child = $selected->id;
        }

        return view('livewire.dashboards.parent', [
            'children' => $children,
            'data' => $selected !== null ? $service->forStudent($selected, $actor) : null,
        ])->title(__('Parent dashboard'));
    }
}
