<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Enums\RoomType;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property RoomType $type
 * @property int $capacity
 * @property bool $is_active
 */
#[Fillable(['name', 'type', 'capacity', 'is_active'])]
class Room extends Model implements HasDependents
{
    /** @use HasFactory<RoomFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['type' => RoomType::class, 'capacity' => 'integer', 'is_active' => 'boolean'];
    }

    /** Timetable entries and exam schedules will be listed here (Phases 3, 5). */
    public function dependents(): array
    {
        return [
            'timetable entries' => TimetableEntry::query()->where('room_id', $this->id),
            'exam schedules' => ExamSchedule::query()->where('room_id', $this->id),
        ];
    }

    public function displayName(): string
    {
        return 'Room '.$this->name;
    }
}
