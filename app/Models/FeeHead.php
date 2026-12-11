<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\FeeHeadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of fee: Tuition, Exam, Library, Lab, Transport (roadmap 6.6).
 *
 * @property int $id
 * @property string $name
 * @property bool $is_refundable
 * @property bool $is_active
 */
#[Fillable(['name', 'is_refundable', 'is_active'])]
class FeeHead extends Model implements HasDependents
{
    /** @use HasFactory<FeeHeadFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['is_refundable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function dependents(): array
    {
        return [
            'fee structure items' => FeeStructureItem::query()->where('fee_head_id', $this->id),
            'invoice lines' => StudentFeeItem::query()->where('fee_head_id', $this->id),
        ];
    }

    public function displayName(): string
    {
        return $this->name;
    }

    /** @return HasMany<FeeStructureItem, $this> */
    public function structureItems(): HasMany
    {
        return $this->hasMany(FeeStructureItem::class);
    }

    /** @return HasMany<StudentFeeItem, $this> */
    public function invoiceItems(): HasMany
    {
        return $this->hasMany(StudentFeeItem::class);
    }
}
