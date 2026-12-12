<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ResultSubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $result_id
 * @property int $subject_id
 * @property string|null $internal
 * @property string|null $external
 * @property string $total
 * @property int $max_total
 * @property string $grade
 * @property string $grade_point
 * @property int $credits
 * @property int $credits_earned
 * @property bool $is_pass
 * @property bool $is_absent
 * @property int $attempt_no
 * @property-read Result $result
 * @property-read Subject $subject
 */
#[Fillable([
    'result_id', 'subject_id', 'internal', 'external', 'total', 'max_total',
    'grade', 'grade_point', 'credits', 'credits_earned', 'is_pass', 'is_absent', 'attempt_no',
])]
class ResultSubject extends Model
{
    /** @use HasFactory<ResultSubjectFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'internal' => 'decimal:2',
            'external' => 'decimal:2',
            'total' => 'decimal:2',
            'max_total' => 'integer',
            'grade_point' => 'decimal:2',
            'credits' => 'integer',
            'credits_earned' => 'integer',
            'is_pass' => 'boolean',
            'is_absent' => 'boolean',
            'attempt_no' => 'integer',
        ];
    }

    /** @return BelongsTo<Result, $this> */
    public function result(): BelongsTo
    {
        return $this->belongsTo(Result::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
