<?php

declare(strict_types=1);

use App\Enums\ResultStatus;
use App\Services\Exams\GradeCalculator;
use App\Support\VerificationToken;
use Illuminate\Support\Str;

it('computes Appendix C and golden SGPA/CGPA values across backlog and supplementary clear (mandatory 11)', function (): void {
    $calc = GradeCalculator::fromConfig();

    // Sem 1: S1 4cr A+ (82), S2 3cr B (58), S3 3cr F (external 10 < 28 pass)
    $s1 = $calc->subjectOutcome(25, 57, false, 30, 70, 12, 28, 40, 4); // 82 → A+ (9)
    $s2 = $calc->subjectOutcome(18, 40, false, 30, 70, 12, 28, 40, 3); // 58 → B (6)
    $s3Fail = $calc->subjectOutcome(25, 10, false, 30, 70, 12, 28, 40, 3); // fail → F (0)

    expect($s1['grade'])->toBe('A+')->and($s1['grade_point'])->toBe('9.00')->and($s1['credits_earned'])->toBe(4)
        ->and($s2['grade'])->toBe('B')->and($s2['grade_point'])->toBe('6.00')->and($s2['credits_earned'])->toBe(3)
        ->and($s3Fail['grade'])->toBe('F')->and($s3Fail['grade_point'])->toBe('0.00')->and($s3Fail['credits_earned'])->toBe(0);

    $sem1Before = [
        ['subject_id' => 1, ...$s1, 'attempt_no' => 1],
        ['subject_id' => 2, ...$s2, 'attempt_no' => 1],
        ['subject_id' => 3, ...$s3Fail, 'attempt_no' => 1],
    ];

    expect($calc->sgpa($sem1Before))->toBe('5.40')
        ->and($calc->resultStatus($sem1Before, 2))->toBe(ResultStatus::Atkt)
        ->and(array_sum(array_column($sem1Before, 'credits_earned')))->toBe(7);

    // Sem 2: S4 4cr A (72 → 8), S5 4cr B+ (62 → 7)
    $s4 = $calc->subjectOutcome(22, 50, false, 30, 70, 12, 28, 40, 4); // 72 → A (8)
    $s5 = $calc->subjectOutcome(20, 42, false, 30, 70, 12, 28, 40, 4); // 62 → B+ (7)

    $sem2 = [
        ['subject_id' => 4, ...$s4, 'attempt_no' => 1],
        ['subject_id' => 5, ...$s5, 'attempt_no' => 1],
    ];

    expect($calc->sgpa($sem2))->toBe('7.50')
        ->and($calc->cgpa([$sem1Before, $sem2]))->toBe('6.33'); // (54 + 60) / 18

    // S3 cleared in supplementary with P (42 → P, 4)
    $s3Clear = $calc->subjectOutcome(12, 30, false, 30, 70, 12, 28, 40, 3);
    $sem1After = [
        ['subject_id' => 1, ...$s1, 'attempt_no' => 1],
        ['subject_id' => 2, ...$s2, 'attempt_no' => 1],
        ['subject_id' => 3, ...$s3Clear, 'attempt_no' => 2],
    ];

    expect($s3Clear['grade'])->toBe('P')->and($s3Clear['grade_point'])->toBe('4.00')
        ->and($calc->sgpa($sem1After))->toBe('6.60')
        ->and($calc->cgpa([$sem1After, $sem2]))->toBe('7.00'); // (66 + 60) / 18
});

it('compares grade bands on un-rounded percentages and enforces component pass rules', function (): void {
    $calc = GradeCalculator::fromConfig();

    $justBelow = $calc->subjectOutcome('20.00', '39.99', false, 30, 70, 12, 28, 40, 4); // 59.99 / 100
    $exactBoundary = $calc->subjectOutcome('20.00', '40.00', false, 30, 70, 12, 28, 40, 4); // 60.00 / 100
    $unroundedEdge = $calc->subjectOutcome('40.00', '79.99', false, 60, 140, 24, 56, 80, 4); // 119.99 / 200 = 59.995%
    $failInternal = $calc->subjectOutcome('10.00', '60.00', false, 30, 70, 12, 28, 40, 4); // total 70 >= 40, internal 10 < 12

    expect($justBelow['grade'])->toBe('B')
        ->and($exactBoundary['grade'])->toBe('B+')
        ->and($unroundedEdge['grade'])->toBe('B')
        ->and($failInternal['is_pass'])->toBeFalse()
        ->and($failInternal['grade'])->toBe('F')
        ->and($failInternal['grade_point'])->toBe('0.00')
        ->and($failInternal['credits_earned'])->toBe(0);
});

it('applies exact half-up rounding and edge result statuses', function (): void {
    $calc = GradeCalculator::fromConfig();

    // (27 * 7 + 13 * 6) / 40 = 267 / 40 = 6.675 → 6.68
    expect($calc->sgpa([
        ['credits' => 27, 'grade_point' => 7],
        ['credits' => 13, 'grade_point' => 6],
    ]))->toBe('6.68')
        ->and($calc->sgpa([]))->toBeNull()
        ->and($calc->sgpa([['credits' => 0, 'grade_point' => 9]]))->toBeNull()
        ->and($calc->cgpa([]))->toBeNull();

    // All absent → Absent
    expect($calc->resultStatus([
        ['is_pass' => false, 'is_absent' => true],
        ['is_pass' => false, 'is_absent' => true],
    ], 2))->toBe(ResultStatus::Absent);

    // 3 fails with ATKT limit 2 → Fail
    expect($calc->resultStatus([
        ['is_pass' => false, 'is_absent' => false],
        ['is_pass' => false, 'is_absent' => false],
        ['is_pass' => false, 'is_absent' => true],
    ], 2))->toBe(ResultStatus::Fail);

    // Absent in external with passing internal still fails the subject
    $absExternal = $calc->subjectOutcome('28.00', null, true, 30, 70, 12, 28, 40, 4);
    expect($absExternal['is_pass'])->toBeFalse()
        ->and($absExternal['is_absent'])->toBeTrue()
        ->and($absExternal['external'])->toBeNull()
        ->and($absExternal['grade'])->toBe('F');
});

it('rejects invalid decimals and verifies HMAC tokens strictly', function (): void {
    expect(fn () => GradeCalculator::toHundredths('12.345'))->toThrow(InvalidArgumentException::class);

    $ulid = (string) Str::ulid();
    $token = VerificationToken::make(VerificationToken::PURPOSE_RESULT, $ulid);

    expect(VerificationToken::verify(VerificationToken::PURPOSE_RESULT, $token))->toBe($ulid)
        ->and(VerificationToken::verify(VerificationToken::PURPOSE_CERTIFICATE, $token))->toBeNull()
        ->and(VerificationToken::verify(VerificationToken::PURPOSE_RESULT, '12345'))->toBeNull()
        ->and(VerificationToken::verify(VerificationToken::PURPOSE_RESULT, $ulid.'.'.str_repeat('0', 32)))->toBeNull();
});
