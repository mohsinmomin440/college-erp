<?php

declare(strict_types=1);

namespace App\Services\Attendance;

/**
 * The one attendance formula (Module 7), pure and unit-tested:
 *   held     = sessions the student was on the roll for
 *   attended = present + late (if late counts) + leave (if leave counts)
 *   percent  = held == 0 ? null : round(attended / held * 100, 2)
 */
final class AttendanceCalculator
{
    public function __construct(
        private readonly bool $leaveCountsAsPresent = true,
        private readonly bool $lateCountsAsPresent = true,
    ) {}

    /** Settings-driven instance (attendance.leave_counts_as_present / late_counts_as_present). */
    public static function fromSettings(): self
    {
        return new self(
            (bool) setting('attendance.leave_counts_as_present', true),
            (bool) setting('attendance.late_counts_as_present', true),
        );
    }

    public function attended(int $present, int $late, int $leave): int
    {
        return $present
            + ($this->lateCountsAsPresent ? $late : 0)
            + ($this->leaveCountsAsPresent ? $leave : 0);
    }

    /** null when no session was held (shown as "—"); never divides by zero. */
    public function percent(int $held, int $attended): ?float
    {
        if ($held <= 0) {
            return null;
        }

        return round(min($attended, $held) / $held * 100, 2);
    }

    /**
     * @param  array{present?: int, absent?: int, late?: int, leave?: int}  $counts
     * @return array{held: int, attended: int, percent: float|null}
     */
    public function summarize(array $counts): array
    {
        $present = $counts['present'] ?? 0;
        $late = $counts['late'] ?? 0;
        $leave = $counts['leave'] ?? 0;
        $held = $present + $late + $leave + ($counts['absent'] ?? 0);
        $attended = $this->attended($present, $late, $leave);

        return ['held' => $held, 'attended' => $attended, 'percent' => $this->percent($held, $attended)];
    }

    /** "shortage" below the minimum, "warning" within the buffer above it, else "ok"; null % → "none". */
    public static function band(?float $percent, float $minimum, float $buffer): string
    {
        return match (true) {
            $percent === null => 'none',
            $percent < $minimum => 'shortage',
            $percent < $minimum + $buffer => 'warning',
            default => 'ok',
        };
    }
}
