<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One student's status in one session; unique per (session, student).
 * Post-lock changes are written to attendance_overrides.
 *
 * @property int $id
 * @property int $session_id
 * @property int $student_id
 * @property AttendanceStatus $status
 * @property string|null $remarks
 * @property bool $via_qr
 * @property-read AttendanceSession $session
 * @property-read Student $student
 */
#[Fillable(['session_id', 'student_id', 'status', 'remarks', 'via_qr'])]
class AttendanceRecord extends Model
{
    protected function casts(): array
    {
        return ['status' => AttendanceStatus::class, 'via_qr' => 'boolean'];
    }

    /** @return BelongsTo<AttendanceSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return HasMany<AttendanceOverride, $this> */
    public function overrides(): HasMany
    {
        return $this->hasMany(AttendanceOverride::class, 'record_id');
    }
}
