<?php

declare(strict_types=1);

use App\Enums\RiskLevel;
use App\Services\Reports\RiskInputs;
use App\Services\Reports\RiskScoreService;

it('evaluates each risk trigger, null attendance, and exact boundaries cleanly', function () {
    $scorer = new RiskScoreService;

    // 0 risk when all clear or attendance is null (no classes held yet)
    $clean = $scorer->calculate(new RiskInputs(75.0, 0, 30, 1));
    expect($clean->score)->toBe(0)
        ->and($clean->level)->toBe(RiskLevel::Low)
        ->and($clean->drivers)->toBe([]);

    $noSessions = $scorer->calculate(new RiskInputs(null, 0, 0, 0));
    expect($noSessions->score)->toBe(0)
        ->and($noSessions->level)->toBe(RiskLevel::Low);

    // Individual factor triggers and exact boundaries:
    // Attendance < 75 triggers (+40), 75.00 does not
    $att74 = $scorer->calculate(new RiskInputs(74.99, 0, 0, 0));
    expect($att74->score)->toBe(40)
        ->and($att74->level)->toBe(RiskLevel::Medium);

    // Failed subject >= 1 triggers once (+30) regardless of having 1 or 4 failed subjects
    $oneFail = $scorer->calculate(new RiskInputs(80.0, 1, 0, 0));
    $fourFails = $scorer->calculate(new RiskInputs(80.0, 4, 0, 0));
    expect($oneFail->score)->toBe(30)
        ->and($oneFail->level)->toBe(RiskLevel::Medium)
        ->and($fourFails->score)->toBe(30);

    // Fee overdue: 30 days => 0, 31 days => +20
    $fee30 = $scorer->calculate(new RiskInputs(80.0, 0, 30, 0));
    $fee31 = $scorer->calculate(new RiskInputs(80.0, 0, 31, 0));
    expect($fee30->score)->toBe(0)
        ->and($fee31->score)->toBe(20)
        ->and($fee31->level)->toBe(RiskLevel::Low);

    // Pending assignments: 1 => 0, 2 => +10
    $pending1 = $scorer->calculate(new RiskInputs(80.0, 0, 0, 1));
    $pending2 = $scorer->calculate(new RiskInputs(80.0, 0, 0, 2));
    expect($pending1->score)->toBe(0)
        ->and($pending2->score)->toBe(10);

    // Combined High risk (40 + 10 = 50 -> High, >= 50)
    $atFifty = $scorer->calculate(new RiskInputs(70.0, 0, 0, 2));
    expect($atFifty->score)->toBe(50)
        ->and($atFifty->level)->toBe(RiskLevel::High)
        ->and($atFifty->drivers)->toHaveCount(2);

    // Score threshold boundary: 49 -> Medium, 50 -> High, 29 -> Low, 30 -> Medium
    $customFortyNine = new RiskScoreService(attendanceWeight: 49, highThreshold: 50, mediumThreshold: 30);
    expect($customFortyNine->calculate(new RiskInputs(60.0, 0, 0, 0))->level)->toBe(RiskLevel::Medium);

    $customTwentyNine = new RiskScoreService(attendanceWeight: 29, highThreshold: 50, mediumThreshold: 30);
    expect($customTwentyNine->calculate(new RiskInputs(60.0, 0, 0, 0))->level)->toBe(RiskLevel::Low);

    // Capped at 100 even when custom weights sum above 100
    $overCap = new RiskScoreService(
        attendanceWeight: 60,
        failedSubjectWeight: 40,
        feeOverdueWeight: 30,
        pendingAssignmentsWeight: 20,
    );
    $allFour = $overCap->calculate(new RiskInputs(50.0, 2, 45, 5));
    expect($allFour->score)->toBe(100)
        ->and($allFour->level)->toBe(RiskLevel::High)
        ->and($allFour->drivers)->toHaveCount(4);
});
