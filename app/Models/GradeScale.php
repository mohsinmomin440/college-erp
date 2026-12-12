<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Models\Concerns\HasAuditTrail;
use App\Services\Academic\GradeScaleService;
use Database\Factories\GradeScaleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One band of the editable grade scale: min_percent ≤ % ≤ max_percent → grade.
 * Bands never overlap (validated); results (Phase 5) copy the grade they used.
 *
 * @property int $id
 * @property string $min_percent
 * @property string $max_percent
 * @property string $grade
 * @property string $grade_point
 * @property bool $is_pass
 */
#[Fillable(['min_percent', 'max_percent', 'grade', 'grade_point', 'is_pass'])]
class GradeScale extends Model implements HasDependents
{
    /** @use HasFactory<GradeScaleFactory> */
    use HasAuditTrail, HasFactory;

    protected static function booted(): void
    {
        static::saved(fn () => app(GradeScaleService::class)->flush());
        static::deleted(fn () => app(GradeScaleService::class)->flush());
    }

    protected function casts(): array
    {
        return [
            'min_percent' => 'decimal:2',
            'max_percent' => 'decimal:2',
            'grade_point' => 'decimal:2',
            'is_pass' => 'boolean',
        ];
    }

    public function dependents(): array
    {
        return [];
    }

    public function deletionBlocker(): ?string
    {
        return null;
    }

    public function deactivationBlocker(): ?string
    {
        return 'Grade bands cannot be deactivated.';
    }

    public function displayName(): string
    {
        return 'Grade '.$this->grade;
    }
}
