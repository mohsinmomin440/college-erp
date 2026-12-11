<?php

declare(strict_types=1);

use App\Services\Attendance\AttendanceCalculator;

it('returns null with zero sessions held (never divides by zero)', function (): void {
    $calc = new AttendanceCalculator;

    expect($calc->percent(0, 0))->toBeNull()
        ->and($calc->summarize([]))->toBe(['held' => 0, 'attended' => 0, 'percent' => null]);
});

it('counts present, late and leave by the settings', function (): void {
    $counts = ['present' => 6, 'absent' => 2, 'late' => 1, 'leave' => 1];

    expect((new AttendanceCalculator(true, true))->summarize($counts))->toBe(['held' => 10, 'attended' => 8, 'percent' => 80.0])
        ->and((new AttendanceCalculator(false, true))->summarize($counts))->toBe(['held' => 10, 'attended' => 7, 'percent' => 70.0])
        ->and((new AttendanceCalculator(true, false))->summarize($counts))->toBe(['held' => 10, 'attended' => 7, 'percent' => 70.0])
        ->and((new AttendanceCalculator(false, false))->summarize($counts))->toBe(['held' => 10, 'attended' => 6, 'percent' => 60.0]);
});

it('rounds to two decimals', function (): void {
    expect((new AttendanceCalculator)->percent(3, 2))->toBe(66.67)
        ->and((new AttendanceCalculator)->percent(7, 7))->toBe(100.0);
});

it('places a percentage in its band', function (?float $percent, string $band): void {
    expect(AttendanceCalculator::band($percent, 75, 5))->toBe($band);
})->with([
    [null, 'none'], [74.99, 'shortage'], [75.0, 'warning'], [79.99, 'warning'], [80.0, 'ok'], [100.0, 'ok'],
]);

it('reads the counting rules from settings', function (): void {
    config(['erp.attendance.leave_counts_as_present' => false]);

    expect(AttendanceCalculator::fromSettings()->attended(1, 1, 1))->toBe(2);
});
