<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuditTrail;
use Database\Factories\ExamScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $exam_id
 * @property int $subject_id
 * @property Carbon $date
 * @property string $start_time
 * @property string $end_time
 * @property int|null $room_id
 * @property int $max_marks
 * @property-read Exam $exam
 * @property-read Subject $subject
 * @property-read Room|null $room
 */
#[Fillable(['exam_id', 'subject_id', 'date', 'start_time', 'end_time', 'room_id', 'max_marks'])]
class ExamSchedule extends Model
{
    /** @use HasFactory<ExamScheduleFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'max_marks' => 'integer',
        ];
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

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function timeWindow(): string
    {
        return substr($this->start_time, 0, 5).'–'.substr($this->end_time, 0, 5);
    }
}
