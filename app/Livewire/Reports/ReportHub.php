<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Enums\ReportCategory;
use App\Models\Upload;
use App\Models\User;
use App\Reports\Contracts\Report;
use App\Reports\ReportRegistry;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Unified Reports Hub (/reports): lists permitted reports grouped by domain category.
 */
final class ReportHub extends Component
{
    public function mount(): void
    {
        $this->authorize('reports.view');
    }

    public function render(ReportRegistry $registry): View
    {
        /** @var User $actor */
        $actor = auth()->user();

        $allowed = $registry->forUser($actor);
        $grouped = [];

        foreach (ReportCategory::cases() as $category) {
            $items = array_values(array_filter(
                $allowed,
                static fn (Report $r): bool => $r->category() === $category,
            ));

            if ($items !== []) {
                $grouped[] = [
                    'category' => $category,
                    'reports' => $items,
                ];
            }
        }

        $recentExports = $actor->can('reports.export')
            ? Upload::query()
                ->where('uploaded_by', $actor->getKey())
                ->where('path', 'like', 'exports/%')
                ->latest('id')
                ->limit(8)
                ->get()
            : collect();

        return view('livewire.reports.hub', [
            'grouped' => $grouped,
            'recentExports' => $recentExports,
            'canExport' => $actor->can('reports.export'),
        ])->title('Reports Hub');
    }
}
