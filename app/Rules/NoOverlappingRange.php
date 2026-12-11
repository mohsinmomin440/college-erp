<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The range [value, $end] must not overlap another row's [start, end] range.
 * Used for academic year dates, period times and grade-scale percentages.
 *
 * $touching = true lets ranges share an end point (period 09:00–10:00 next to
 * 10:00–11:00); false treats both ends as inclusive (dates, percent bands).
 */
final class NoOverlappingRange implements ValidationRule
{
    /**
     * @param  (Closure(Builder): mixed)|null  $scope  extra where clauses (e.g. same academic year)
     */
    public function __construct(
        private readonly string $table,
        private readonly string $startColumn,
        private readonly string $endColumn,
        private readonly mixed $end,
        private readonly ?int $ignoreId = null,
        private readonly bool $touching = false,
        private readonly string $message = 'This range overlaps :other.',
        private readonly string $labelColumn = 'name',
        private readonly ?Closure $scope = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || $this->end === null || $this->end === '') {
            return; // required/format rules report missing values
        }

        $operator = $this->touching ? ['<', '>'] : ['<=', '>='];

        $clash = DB::table($this->table)
            ->when($this->ignoreId !== null, fn (Builder $q) => $q->where('id', '!=', $this->ignoreId))
            ->when($this->scope !== null, fn (Builder $q) => ($this->scope)($q))
            ->where($this->startColumn, $operator[0], $this->end)
            ->where($this->endColumn, $operator[1], $value)
            ->value($this->labelColumn);

        if ($clash !== null) {
            $fail(str_replace(':other', '"'.$clash.'"', $this->message));
        }
    }
}
