<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuditTrail;
use Database\Factories\HallTicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $student_id
 * @property int $exam_id
 * @property string $ticket_no
 * @property list<string>|null $blocked_reasons
 * @property int|null $override_by
 * @property string|null $override_reason
 * @property Carbon|null $issued_at
 * @property string $verification_id
 * @property-read Student $student
 * @property-read Exam $exam
 * @property-read User|null $overriddenBy
 */
#[Fillable(['student_id', 'exam_id', 'ticket_no', 'blocked_reasons', 'override_by', 'override_reason', 'issued_at', 'verification_id'])]
class HallTicket extends Model
{
    /** @use HasFactory<HallTicketFactory> */
    use HasAuditTrail, HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $ticket): void {
            if ($ticket->verification_id === '' || ! isset($ticket->verification_id)) {
                $ticket->verification_id = (string) Str::ulid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'blocked_reasons' => 'array',
            'issued_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<User, $this> */
    public function overriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'override_by');
    }

    public function isIssued(): bool
    {
        return $this->issued_at !== null;
    }

    public function isBlocked(): bool
    {
        return $this->issued_at === null && ($this->blocked_reasons ?? []) !== [];
    }
}
