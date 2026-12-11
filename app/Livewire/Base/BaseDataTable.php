<?php

declare(strict_types=1);

namespace App\Livewire\Base;

use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every list page extends this: define query(), columns() and optionally filters().
 * Gives search, whitelisted sorting, filters, pagination, per-page, bulk select
 * and an export hook. A concrete table should be ~30 lines.
 *
 * @template TModel of Model
 */
abstract class BaseDataTable extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $sortField = '';

    #[Url(except: 'asc')]
    public string $sortDirection = 'asc';

    #[Url(except: 25)]
    public int $perPage = 25;

    /** @var array<string, string> */
    #[Url(except: [])]
    public array $filters = [];

    /** @var list<string> selected row keys (for bulk actions) */
    public array $selected = [];

    public bool $selectPage = false;

    /**
     * Base query, already scoped to what the user may see (visibleTo) and eager loaded.
     *
     * @return Builder<TModel>
     */
    abstract protected function query(): Builder;

    /**
     * @return list<Column>
     */
    abstract protected function columns(): array;

    /**
     * @return list<Filter>
     */
    protected function filters(): array
    {
        return [];
    }

    protected function defaultSort(): string
    {
        return '';
    }

    protected function emptyMessage(): string
    {
        return 'No records found.';
    }

    /** Return true and implement toExport() to show the Export button. */
    protected function exportable(): bool
    {
        return false;
    }

    /**
     * @param  Builder<TModel>  $query  filtered + sorted query (not paginated)
     */
    protected function toExport(Builder $query): Response
    {
        throw new LogicException(static::class.' must implement toExport() when exportable() is true.');
    }

    public function mount(): void
    {
        if (! in_array($this->perPage, $this->perPageOptions(), true)) {
            $this->perPage = (int) config('erp.ui.default_per_page', 25);
        }
    }

    public function sortBy(string $field): void
    {
        if (! $this->isSortable($field)) {
            return;
        }

        $this->sortDirection = $this->sortField === $field && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortField = $field;
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, $this->perPageOptions(), true)) {
            $this->perPage = (int) config('erp.ui.default_per_page', 25);
        }

        $this->resetPage();
    }

    public function updatedSelectPage(bool $value): void
    {
        $this->selected = $value
            ? array_values(array_map(fn (Model $row): string => (string) $row->getKey(), $this->rows()->items()))
            : [];
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectPage = false;
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'filters');
        $this->resetPage();
        $this->clearSelection();
    }

    public function export(): Response
    {
        abort_unless($this->exportable(), 404);

        return $this->toExport($this->filteredQuery());
    }

    /**
     * @return list<int>
     */
    public function perPageOptions(): array
    {
        /** @var list<int> $options */
        $options = config('erp.ui.per_page_options', [10, 25, 50, 100]);

        return $options;
    }

    /**
     * @return Builder<TModel>
     */
    protected function filteredQuery(): Builder
    {
        $query = $this->query();
        $columns = $this->columns();

        $term = trim($this->search);
        $searchable = array_values(array_filter($columns, fn (Column $c): bool => $c->isSearchable()));

        if ($term !== '' && $searchable !== []) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function (Builder $q) use ($searchable, $like): void {
                foreach ($searchable as $column) {
                    if (str_contains($column->key, '.')) {
                        // "relation.field" → search through the relation.
                        $q->orWhereRelation(Str::beforeLast($column->key, '.'), Str::afterLast($column->key, '.'), 'like', $like);
                    } else {
                        $q->orWhere($q->qualifyColumn($column->key), 'like', $like);
                    }
                }
            });
        }

        foreach ($this->filters() as $filter) {
            if (($this->filters[$filter->key] ?? '') !== '') {
                $filter->apply($query, $this->filters[$filter->key]);
            }
        }

        $sort = $this->isSortable($this->sortField) ? $this->sortField : $this->defaultSort();

        if ($sort !== '') {
            $query->orderBy($query->qualifyColumn($sort), $this->sortDirection === 'desc' ? 'desc' : 'asc');
        }

        return $query;
    }

    /**
     * @return LengthAwarePaginator<int, TModel>
     */
    protected function rows(): LengthAwarePaginator
    {
        return $this->filteredQuery()->paginate($this->perPage);
    }

    protected function isSortable(string $field): bool
    {
        foreach ($this->columns() as $column) {
            // Relation columns ("a.b") are not sortable here; sort them via a join in query().
            if ($column->key === $field && $column->isSortable() && ! str_contains($field, '.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * View to render. Full-page tables return a page view that
     * includes the livewire.base.data-table partial inside their own header/actions.
     */
    protected function view(): string
    {
        return 'livewire.base.data-table';
    }

    /** Page title when used as a full-page component. */
    protected function title(): ?string
    {
        return null;
    }

    /**
     * Extra data for a custom view().
     *
     * @return array<string, mixed>
     */
    protected function extraViewData(): array
    {
        return [];
    }

    public function render(): View
    {
        $view = view($this->view(), [
            'rows' => $this->rows(),
            'columns' => $this->columns(),
            'filterDefinitions' => $this->filters(),
            'emptyMessage' => $this->emptyMessage(),
            'canExport' => $this->exportable(),
            'hasSearch' => array_filter($this->columns(), fn (Column $c): bool => $c->isSearchable()) !== [],
            ...$this->extraViewData(),
        ]);

        $title = $this->title();

        return $title === null ? $view : $view->title($title);
    }
}
