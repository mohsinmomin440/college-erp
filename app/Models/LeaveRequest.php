<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\LeaveRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A student's leave application (Module 8).
 *
 * @property int $id
 * @property int $student_id
 * @property Carbon $from_date
 * @property Carbon $to_date
 * @property LeaveType $type
 * @property string $reason
 * @property int|null $attachment_id
 * @property LeaveStatus $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_remarks
 * @property Carbon $created_at
 * @property-read Student $student
 * @property-read Upload|null $attachment
 * @property-read User|null $decider
 */
#[Fillable(['student_id', 'from_date', 'to_date', 'type', 'reason', 'attachment_id', 'status'])]
class LeaveRequest extends Model
{
    /** @use HasFactory<LeaveRequestFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'type' => LeaveType::class,
            'status' => LeaveStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Upload, $this> */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'attachment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function days(): int
    {
        return (int) $this->from_date->diffInDays($this->to_date) + 1;
    }
}
