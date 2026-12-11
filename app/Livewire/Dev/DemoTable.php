<?php

declare(strict_types=1);

namespace App\Livewire\Dev;

use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Reference implementation of BaseDataTable (shown on /dev/ui). Dev only.
 *
 * @extends BaseDataTable<User>
 */
final class DemoTable extends BaseDataTable
{
    /**
     * @return Builder<User>
     */
    protected function query(): Builder
    {
        return User::query();
    }

    protected function columns(): array
    {
        return [
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('email', 'Email')->sortable()->searchable(),
            Column::make('email_verified_at', 'Verified')
                ->format(fn (Model $user): string => $user->getAttribute('email_verified_at') !== null ? 'Yes' : 'No'),
            Column::make('created_at', 'Joined')->sortable()
                ->format(fn (Model $user): string => $user->getAttribute('created_at')?->format((string) config('erp.formats.date')) ?? '—'),
        ];
    }

    /**
     * @return list<Filter>
     */
    protected function filters(): array
    {
        return [
            Filter::make('verified', 'Verified', ['yes' => 'Verified', 'no' => 'Not verified'])
                ->using(fn (Builder $query, string $value): Builder => $value === 'yes'
                    ? $query->whereNotNull('email_verified_at')
                    : $query->whereNull('email_verified_at')),
        ];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }
}
