<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Master data that can only be deleted while nothing uses it (Module 3).
 * MasterDataService counts the dependents and refuses the delete, offering
 * deactivation instead.
 */
interface HasDependents
{
    /**
     * Human label (plural) => query counting the records that use this one.
     *
     * @return array<string, Relation<*, *, *>|Builder<*>>
     */
    public function dependents(): array;

    /** A reason this record can never be deleted right now (e.g. the current year), or null. */
    public function deletionBlocker(): ?string;

    /** A reason this record cannot be deactivated right now, or null. */
    public function deactivationBlocker(): ?string;

    /** "Department Computer Science (CS)" — used in messages. */
    public function displayName(): string;
}
