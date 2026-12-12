<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MarkRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $mark_id
 * @property array<string, mixed> $old_values
 * @property array<string, mixed> $new_values
 * @property string $reason
 * @property int|null $changed_by
 * @property-read Mark $mark
 * @property-read User|null $changer
 */
#[Fillable(['mark_id', 'old_values', 'new_values', 'reason', 'changed_by'])]
class MarkRevision extends Model
{
    /** @use HasFactory<MarkRevisionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    /** @return BelongsTo<Mark, $this> */
    public function mark(): BelongsTo
    {
        return $this->belongsTo(Mark::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
