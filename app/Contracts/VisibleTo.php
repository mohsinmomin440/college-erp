<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Role-based data scoping (roadmap 5.5). Every model with ownership implements
 * it; list queries call ->visibleTo($user) and Policies re-check single records.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 */
interface VisibleTo
{
    /**
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder;
}
