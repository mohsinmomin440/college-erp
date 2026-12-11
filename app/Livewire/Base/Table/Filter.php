<?php

declare(strict_types=1);

namespace App\Livewire\Base\Table;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * A select filter. The chosen value is only applied if it is one of the options,
 * so a tampered request cannot inject arbitrary values.
 */
final class Filter
{
    /** @var (Closure(Builder<*>, string): mixed)|null */
    private ?Closure $using = null;

    /**
     * @param  array<int|string, string>  $options  value => label (numeric keys allowed, e.g. ids)
     */
    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly array $options,
    ) {}

    /**
     * @param  array<int|string, string>  $options
     */
    public static function make(string $key, string $label, array $options): self
    {
        return new self($key, $label, $options);
    }

    /**
     * Custom query logic; default is where($key, $value).
     *
     * @param  Closure(Builder<*>, string): mixed  $using
     */
    public function using(Closure $using): self
    {
        $this->using = $using;

        return $this;
    }

    /**
     * @param  Builder<*>  $query
     */
    public function apply(Builder $query, mixed $value): void
    {
        if (! is_scalar($value) || ! array_key_exists((string) $value, $this->options)) {
            return;
        }

        if ($this->using !== null) {
            ($this->using)($query, (string) $value);

            return;
        }

        $query->where($query->qualifyColumn($this->key), (string) $value);
    }
}
