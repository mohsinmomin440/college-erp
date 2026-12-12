<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MarkStatus;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\MarkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $mark_sheet_id
 * @property int $exam_id
 * @property int $subject_id
 * @property int $student_id
 * @property string|null $internal_marks
 * @property string|null $external_marks
 * @property bool $is_absent
 * @property MarkStatus $status
 * @property int|null $entered_by
 * @property int|null $verified_by
 * @property Carbon $updated_at
 * @property-read MarkSheet $markSheet
 * @property-read Exam $exam
 * @property-read Subject $subject
 * @property-read Student $student
 * @property-read User|null $enteredBy
 * @property-read User|null $verifiedBy
 * @property-read Collection<int, MarkRevision> $revisions
 */
#[Fillable(['mark_sheet_id', 'exam_id', 'subject_id', 'student_id', 'internal_marks', 'external_marks', 'is_absent', 'status', 'entered_by', 'verified_by'])]
class Mark extends Model
{
    /** @use HasFactory<MarkFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'internal_marks' => 'decimal:2',
            'external_marks' => 'decimal:2',
            'is_absent' => 'boolean',
            'status' => MarkStatus::class,
        ];
    }

    /** @return BelongsTo<MarkSheet, $this> */
    public function markSheet(): BelongsTo
    {
        return $this->belongsTo(MarkSheet::class);
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** @return BelongsTo<User, $this> */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return HasMany<MarkRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(MarkRevision::class)->latest('id');
    }
}
