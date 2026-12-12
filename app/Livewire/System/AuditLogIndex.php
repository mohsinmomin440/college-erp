<?php

declare(strict_types=1);

namespace App\Livewire\System;

use App\Exports\ArrayExport;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use LogicException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Searchable, filterable Audit Log viewer & diff modal (/audit).
 *
 * @extends BaseDataTable<Activity>
 */
final class AuditLogIndex extends BaseDataTable
{
    public const DETAIL_MODAL = 'audit-detail';

    #[Url]
    public string $fromDate = '';

    #[Url]
    public string $toDate = '';

    #[Locked]
    public ?int $selectedActivityId = null;

    public function mount(): void
    {
        $this->authorize('audit.view');
        parent::mount();

        if ($this->fromDate === '' && $this->toDate === '') {
            $this->fromDate = today()->subDays(6)->toDateString();
            $this->toDate = today()->toDateString();
        }

        $this->sortDirection = 'desc';
    }

    public function updatedFromDate(): void
    {
        $this->resetPage();
    }

    public function updatedToDate(): void
    {
        $this->resetPage();
    }

    public function clearDates(): void
    {
        $this->fromDate = '';
        $this->toDate = '';
        $this->resetPage();
    }

    public function inspect(int $activityId): void
    {
        $this->authorize('audit.view');
        Activity::query()->findOrFail($activityId);
        $this->selectedActivityId = $activityId;
        $this->dispatch('open-modal', name: self::DETAIL_MODAL);
    }

    public function export(): BinaryFileResponse
    {
        $actor = $this->actor();
        abort_unless($actor->can('audit.view') && $actor->can('reports.export'), 403);

        return $this->toExport($this->filteredQuery());
    }

    protected function exportable(): bool
    {
        $actor = $this->actor();

        return $actor->can('audit.view') && $actor->can('reports.export');
    }

    protected function toExport(Builder $query): BinaryFileResponse
    {
        $actor = $this->actor();
        abort_unless($actor->can('audit.view') && $actor->can('reports.export'), 403);

        $dt = (string) config('erp.formats.datetime');

        /** @var list<list<string|int|float|null>> $rows */
        $rows = [];

        foreach ((clone $query)->limit(5000)->get() as $activity) {
            /** @var Activity $activity */
            $diff = self::extractDiff($activity);
            $summary = collect($diff['rows'])
                ->map(fn (array $d): string => $d['field'].': '.$d['old'].' -> '.$d['new'])
                ->implode('; ');

            $rows[] = [
                $activity->created_at?->format($dt) ?? '',
                self::causerLabel($activity),
                $activity->log_name ?? '',
                $activity->event ?? '',
                self::subjectLabel($activity),
                $activity->description,
                $summary,
            ];
        }

        return Excel::download(
            new ArrayExport(['Time', 'User', 'Log', 'Event', 'Subject', 'Description', 'Changes'], $rows),
            'audit-log-'.now()->format('Y-m-d-His').'.xlsx',
        );
    }

    protected function query(): Builder
    {
        return Activity::query()
            ->with('causer')
            ->when($this->fromDate !== '', fn (Builder $q) => $q->where('created_at', '>=', Carbon::parse($this->fromDate)->startOfDay()))
            ->when($this->toDate !== '', fn (Builder $q) => $q->where('created_at', '<=', Carbon::parse($this->toDate)->endOfDay()))
            ->orderByDesc('id');
    }

    protected function columns(): array
    {
        $act = fn (Model $m): Activity => $m instanceof Activity ? $m : throw new LogicException;
        $dt = (string) config('erp.formats.datetime');

        return [
            Column::make('created_at', 'Time')->sortable()->format(fn (Model $m): string => $act($m)->created_at?->format($dt) ?? '—'),
            Column::make('causer_id', 'User')->format(fn (Model $m): string => self::causerLabel($act($m))),
            Column::make('log_name', 'Log')->html()->format(fn (Model $m): string => view('partials.badge', [
                'color' => $act($m)->log_name === 'auth' ? 'amber' : 'slate',
                'text' => $act($m)->log_name ?? 'default',
            ])->render()),
            Column::make('event', 'Event')->html()->format(fn (Model $m): string => view('partials.badge', [
                'color' => match ($act($m)->event) {
                    'created' => 'emerald',
                    'updated' => 'indigo',
                    'deleted' => 'rose',
                    default => 'slate',
                },
                'text' => $act($m)->event ?? '—',
            ])->render()),
            Column::make('subject', 'Subject')->format(fn (Model $m): string => self::subjectLabel($act($m))),
            Column::make('description', 'Description')->searchable(),
            Column::make('actions', '')->html()->alignRight()->format(
                fn (Model $m): string => view('livewire.system._audit-actions', ['activity' => $act($m)])->render()
            ),
        ];
    }

    protected function filters(): array
    {
        $causerIds = Activity::query()->whereNotNull('causer_id')->distinct()->pluck('causer_id')->all();
        $users = User::query()
            ->whereIn('id', $causerIds === [] ? [0] : $causerIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->mapWithKeys(fn (string $name, int|string $id): array => [(string) $id => $name])
            ->all();

        $logs = Activity::query()->whereNotNull('log_name')->distinct()->orderBy('log_name')->pluck('log_name', 'log_name')->all();
        $events = Activity::query()->whereNotNull('event')->distinct()->orderBy('event')->pluck('event', 'event')->all();
        $subjects = Activity::query()
            ->whereNotNull('subject_type')
            ->distinct()
            ->orderBy('subject_type')
            ->pluck('subject_type')
            ->mapWithKeys(fn (string $type): array => [$type => class_basename($type)])
            ->all();

        return [
            Filter::make('causer_id', 'User', $users),
            Filter::make('log_name', 'Log', $logs),
            Filter::make('event', 'Event', $events),
            Filter::make('subject_type', 'Subject', $subjects),
        ];
    }

    protected function defaultSort(): string
    {
        return 'id';
    }

    protected function emptyMessage(): string
    {
        return 'No audit activity records match the selected filters.';
    }

    protected function view(): string
    {
        return 'livewire.system.audit';
    }

    protected function title(): string
    {
        return 'Audit Log';
    }

    /** @return array<string, mixed> */
    protected function extraViewData(): array
    {
        $selected = $this->selectedActivityId !== null
            ? Activity::query()->with('causer')->find($this->selectedActivityId)
            : null;

        return [
            'modal' => self::DETAIL_MODAL,
            'selectedActivity' => $selected,
            'selectedDiff' => $selected !== null ? self::extractDiff($selected) : ['rows' => [], 'extra' => []],
        ];
    }

    public static function causerLabel(Activity $activity): string
    {
        if ($activity->causer instanceof User) {
            return $activity->causer->name;
        }

        return $activity->causer_id !== null ? '#'.$activity->causer_id : 'System';
    }

    public static function subjectLabel(Activity $activity): string
    {
        if ($activity->subject_type === null) {
            return '—';
        }

        return class_basename($activity->subject_type).' #'.($activity->subject_id ?? '?');
    }

    /**
     * Extract old -> new pairs (checking Spatie v5 attribute_changes first, then properties)
     * plus any remaining scalar/array context properties.
     *
     * @return array{rows: list<array{field: string, old: string, new: string}>, extra: array<string, string>}
     */
    public static function extractDiff(Activity $activity): array
    {
        $changes = $activity->attribute_changes?->toArray() ?? [];
        $props = $activity->properties?->toArray() ?? [];

        /** @var array<string, mixed> $old */
        $old = is_array($changes['old'] ?? null)
            ? $changes['old']
            : (is_array($props['old'] ?? null) ? $props['old'] : []);

        /** @var array<string, mixed> $new */
        $new = is_array($changes['attributes'] ?? null)
            ? $changes['attributes']
            : (is_array($props['attributes'] ?? null) ? $props['attributes'] : []);

        $fields = array_values(array_unique([...array_keys($old), ...array_keys($new)]));
        $diffRows = [];

        foreach ($fields as $field) {
            $diffRows[] = [
                'field' => (string) $field,
                'old' => array_key_exists($field, $old) ? self::stringify($old[$field]) : '—',
                'new' => array_key_exists($field, $new) ? self::stringify($new[$field]) : '—',
            ];
        }

        $extra = [];

        foreach ($props as $k => $v) {
            if ($k === 'old' || $k === 'attributes') {
                continue;
            }

            $extra[(string) $k] = self::stringify($v);
        }

        return ['rows' => $diffRows, 'extra' => $extra];
    }

    private static function stringify(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
