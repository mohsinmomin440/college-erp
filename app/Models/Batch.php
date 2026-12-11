<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Practical sub-group of a division. Student membership (student_batches)
 * arrives with students in Phase 2.
 *
 * @property int $id
 * @property int $division_id
 * @property string $name
 * @property bool $is_active
 * @property-read Division $division
 */
#[Fillable(['division_id', 'name', 'is_active'])]
class Batch extends Model implements HasDependents
{
    /** @use HasFactory<BatchFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Division, $this> */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /** @return HasMany<SubjectAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(SubjectAllocation::class);
    }

    public function dependents(): array
    {
        return ['subject allocations' => $this->allocations()];
    }

    public function displayName(): string
    {
        return 'Batch '.$this->name;
    }
}
