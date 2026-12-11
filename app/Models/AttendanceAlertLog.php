<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A shortage alert that was sent; stops a repeat within the cooldown (7 days).
 *
 * @property int $id
 * @property int $student_id
 * @property int|null $subject_id
 * @property string $percent
 * @property Carbon $sent_at
 * @property string $channel
 */
#[Fillable(['student_id', 'subject_id', 'percent', 'sent_at', 'channel'])]
class AttendanceAlertLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'percent' => 'decimal:2'];
    }
}
