<?php

declare(strict_types=1);

namespace App\Livewire\Base\Table;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * One table column. Only sortable/searchable columns can be sorted/searched,
 * so user input never reaches ORDER BY / WHERE for arbitrary columns.
 */
final class Column
{
    /** @var (Closure(Model): mixed)|null */
    private ?Closure $formatter = null;

    private bool $sortable = false;

    private bool $searchable = false;

    private bool $html = false;

    private string $align = 'left';

    private function __construct(
        public readonly string $key,
        public readonly string $label,
    ) {}

    public static function make(string $key, string $label): self
    {
        return new self($key, $label);
    }

    public function sortable(bool $sortable = true): self
    {
        $this->sortable = $sortable;

        return $this;
    }

    public function searchable(bool $searchable = true): self
    {
        $this->searchable = $searchable;

        return $this;
    }

    /**
     * @param  Closure(Model): mixed  $formatter
     */
    public function format(Closure $formatter): self
    {
        $this->formatter = $formatter;

        return $this;
    }

    /** Formatter output is trusted HTML (e.g. a rendered badge component). Escape user data yourself. */
    public function html(bool $html = true): self
    {
        $this->html = $html;

        return $this;
    }

    public function alignRight(): self
    {
        $this->align = 'right';

        return $this;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function isHtml(): bool
    {
        return $this->html;
    }

    public function align(): string
    {
        return $this->align;
    }

    public function value(Model $row): mixed
    {
        if ($this->formatter !== null) {
            return ($this->formatter)($row);
        }

        // Supports "relation.field" — eager load the relation in query().
        return data_get($row, $this->key);
    }
}
