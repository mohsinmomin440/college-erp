<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\PeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A slot of the college day. Times are "HH:MM:SS" strings (MySQL TIME).
 *
 * @property int $id
 * @property string $name
 * @property string $start_time
 * @property string $end_time
 * @property bool $is_break
 * @property bool $is_active
 */
#[Fillable(['name', 'start_time', 'end_time', 'is_break', 'is_active'])]
class Period extends Model implements HasDependents
{
    /** @use HasFactory<PeriodFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['is_break' => 'boolean', 'is_active' => 'boolean'];
    }

    public function dependents(): array
    {
        return [
            'timetable entries' => TimetableEntry::query()->where('period_id', $this->id),
            'attendance sessions' => AttendanceSession::query()->where('period_id', $this->id),
        ];
    }

    public function displayName(): string
    {
        return 'Period '.$this->name;
    }

    /** "09:00–10:00" */
    public function timeRange(): string
    {
        return substr($this->start_time, 0, 5).'–'.substr($this->end_time, 0, 5);
    }
}
