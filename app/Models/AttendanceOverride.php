<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit of a change to a locked session's record, or of the system flipping
 * absent → leave for an approved leave (changed_by = null).
 *
 * @property int $id
 * @property int $record_id
 * @property AttendanceStatus $old_status
 * @property AttendanceStatus $new_status
 * @property string $reason
 * @property int|null $changed_by
 * @property-read User|null $changer
 */
#[Fillable(['record_id', 'old_status', 'new_status', 'reason', 'changed_by'])]
class AttendanceOverride extends Model
{
    protected function casts(): array
    {
        return ['old_status' => AttendanceStatus::class, 'new_status' => AttendanceStatus::class];
    }

    /** @return BelongsTo<AttendanceRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
