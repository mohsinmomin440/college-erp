<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Contracts\HasDependents;
use App\Exceptions\Domain\AcademicSetupException;
use App\Exceptions\Domain\EntityInUseException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared save / delete / activate logic for Academic Setup master data (Module 3).
 * A record is deleted only when nothing uses it; otherwise the user is told
 * "in use by N records" and offered deactivation. Restrict foreign keys are the
 * final safety net (MySQL error 1451 becomes the same domain exception).
 */
final class MasterDataService
{
    private const FK_VIOLATION = 1451;

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $data
     * @return TModel
     */
    public function save(Model $model, array $data): Model
    {
        $model->fill($data)->save();

        return $model;
    }

    /**
     * Records that use $model, by label; zero counts are left out.
     *
     * @return array<string, int>
     */
    public function usage(HasDependents $model): array
    {
        $counts = [];

        foreach ($model->dependents() as $label => $query) {
            $count = $query->count();

            if ($count > 0) {
                $counts[$label] = $count;
            }
        }

        return $counts;
    }

    /**
     * @throws EntityInUseException
     * @throws AcademicSetupException
     */
    public function delete(Model&HasDependents $model): void
    {
        try {
            DB::transaction(function () use ($model): void {
                // Lock the row so nothing starts using it between the check and the delete.
                $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->firstOrFail();

                if (($blocker = $model->deletionBlocker()) !== null) {
                    throw new AcademicSetupException($blocker);
                }

                $usage = $this->usage($model);

                if ($usage !== []) {
                    throw new EntityInUseException($this->inUseMessage($model, $usage));
                }

                $model->delete();
            });
        } catch (QueryException $e) {
            // A restrict foreign key that dependents() does not list (yet).
            if ((int) ($e->errorInfo[1] ?? 0) === self::FK_VIOLATION) {
                throw new EntityInUseException($model->displayName().' is still in use by other records. Deactivate it instead.');
            }

            throw $e;
        }
    }

    /**
     * @throws AcademicSetupException
     */
    public function setActive(Model&HasDependents $model, bool $active): void
    {
        if (! $active && ($blocker = $model->deactivationBlocker()) !== null) {
            throw new AcademicSetupException($blocker);
        }

        $model->forceFill(['is_active' => $active])->save();
    }

    /**
     * "Department Computer Science (CS) is in use by 3 records (2 courses, 1 faculty member). Deactivate it instead."
     *
     * @param  array<string, int>  $usage
     */
    public function inUseMessage(HasDependents $model, array $usage): string
    {
        $total = array_sum($usage);
        $parts = [];

        foreach ($usage as $label => $count) {
            $parts[] = $count.' '.($count === 1 ? Str::singular($label) : $label);
        }

        return sprintf(
            '%s is in use by %d %s (%s). Deactivate it instead.',
            $model->displayName(),
            $total,
            Str::plural('record', $total),
            implode(', ', $parts),
        );
    }
}
