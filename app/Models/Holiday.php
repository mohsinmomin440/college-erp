<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Enums\HolidayType;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_year_id
 * @property Carbon $date
 * @property string $title
 * @property HolidayType $type
 */
#[Fillable(['academic_year_id', 'date', 'title', 'type'])]
class Holiday extends Model implements HasDependents
{
    /** @use HasFactory<HolidayFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return ['date' => 'date', 'type' => HolidayType::class];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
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
        return 'Holidays cannot be deactivated; delete it instead.';
    }

    public function displayName(): string
    {
        return 'Holiday '.$this->title;
    }
}
