<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\ResultStatus;
use App\Services\Academic\GradeScaleService;
use InvalidArgumentException;

/**
 * Pure grading & GPA calculator (Module 11, §4.3).
 * Rule: zero float arithmetic. All marks and points are integer hundredths
 * (e.g. 59.99 → 5999), band checks use exact cross-multiplication against
 * un-rounded totals, and SGPA/CGPA/percentage use integer half-up rounding.
 */
final class GradeCalculator
{
    /** @var list<array{min_h: int, max_h: int, grade: string, point_h: int, is_pass: bool}> */
    private readonly array $bands;

    /**
     * @param  list<array{min_h: int, max_h: int, grade: string, point_h: int, is_pass: bool}>  $bands
     */
    public function __construct(array $bands)
    {
        usort($bands, fn (array $a, array $b): int => $b['min_h'] <=> $a['min_h']);
        $this->bands = $bands;
    }

    public static function fromScale(): self
    {
        return new self(app(GradeScaleService::class)->bands());
    }

    /** Build directly from config/erp.php (for pure unit tests without DB). */
    public static function fromConfig(): self
    {
        /** @var array<int, array{0: string, 1: int|float}> $config */
        $config = config('erp.grades', []);
        krsort($config);

        $bands = [];
        $upper = 10000;

        foreach ($config as $min => [$grade, $points]) {
            $minH = (int) $min * 100;
            $pointH = self::toHundredths((string) $points);
            $bands[] = [
                'min_h' => $minH,
                'max_h' => $upper,
                'grade' => $grade,
                'point_h' => $pointH,
                'is_pass' => $pointH > 0,
            ];
            $upper = $minH - 1;
        }

        return new self($bands);
    }

    public static function toHundredths(int|string|null $value): int
    {
        if ($value === null) {
            return 0;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return 0;
        }

        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $trimmed, $m) !== 1) {
            throw new InvalidArgumentException("Invalid numeric marks value [{$value}].");
        }

        $sign = $m[1] === '-' ? -1 : 1;
        $whole = (int) $m[2];
        $frac = $m[3] ?? '';

        if (strlen($frac) > 2) {
            throw new InvalidArgumentException("At most 2 decimal places are allowed [{$value}].");
        }

        $fracHundredths = (int) str_pad($frac, 2, '0');

        return $sign * ($whole * 100 + $fracHundredths);
    }

    public static function tryParseHundredths(int|string|null $value): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return self::toHundredths($value);
    }

    public static function formatHundredths(int $hundredths): string
    {
        $sign = $hundredths < 0 ? '-' : '';
        $abs = abs($hundredths);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Exact integer half-up division: floor(numerator / denominator + 0.5).
     */
    public static function roundHalfUp(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new InvalidArgumentException('Denominator must be greater than zero.');
        }

        $quotient = intdiv($numerator, $denominator);
        $remainder = $numerator % $denominator;

        if ($remainder * 2 >= $denominator) {
            $quotient++;
        }

        return $quotient;
    }

    public function percentage(int $totalHundredths, int $maxTotal): string
    {
        if ($maxTotal <= 0) {
            return '0.00';
        }

        return self::formatHundredths(self::roundHalfUp($totalHundredths * 100, $maxTotal));
    }

    /**
     * @return array{
     *     internal: string|null,
     *     external: string|null,
     *     total: string,
     *     total_hundredths: int,
     *     max_total: int,
     *     is_pass: bool,
     *     is_absent: bool,
     *     grade: string,
     *     grade_point: string,
     *     grade_point_hundredths: int,
     *     credits: int,
     *     credits_earned: int,
     * }
     */
    public function subjectOutcome(
        int|string|null $internal,
        int|string|null $external,
        bool $isAbsent,
        int $internalMax,
        int $externalMax,
        int $internalPass,
        int $externalPass,
        int $totalPass,
        int $credits,
    ): array {
        $internalParsed = self::tryParseHundredths($internal);
        $externalParsed = $isAbsent ? null : self::tryParseHundredths($external);

        $internalH = $internalParsed ?? 0;
        $externalH = $isAbsent ? 0 : ($externalParsed ?? 0);
        $totalH = $internalH + $externalH;
        $maxTotal = $internalMax + $externalMax;

        $pass = ! $isAbsent
            && $internalH >= $internalPass * 100
            && $externalH >= $externalPass * 100
            && $totalH >= $totalPass * 100;

        $grade = 'F';
        $pointH = 0;

        if ($pass && $maxTotal > 0) {
            $matched = $this->findBand($totalH, $maxTotal);

            if ($matched !== null && $matched['is_pass']) {
                $grade = $matched['grade'];
                $pointH = $matched['point_h'];
            } else {
                $pass = false;
            }
        }

        return [
            'internal' => $internalParsed === null ? null : self::formatHundredths($internalParsed),
            'external' => $externalParsed === null ? null : self::formatHundredths($externalParsed),
            'total' => self::formatHundredths($totalH),
            'total_hundredths' => $totalH,
            'max_total' => $maxTotal,
            'is_pass' => $pass,
            'is_absent' => $isAbsent,
            'grade' => $grade,
            'grade_point' => self::formatHundredths($pointH),
            'grade_point_hundredths' => $pointH,
            'credits' => $credits,
            'credits_earned' => $pass ? $credits : 0,
        ];
    }

    /**
     * SGPA = sum(grade_point * credits) / sum(credits), rounded half-up to 2 decimals.
     *
     * @param  list<array{credits: int, grade_point_hundredths?: int, grade_point?: int|string}>  $rows
     */
    public function sgpa(array $rows): ?string
    {
        $totalCredits = 0;
        $weighted = 0;

        foreach ($rows as $row) {
            $credits = $row['credits'];
            $pointH = $row['grade_point_hundredths'] ?? self::toHundredths($row['grade_point'] ?? 0);
            $totalCredits += $credits;
            $weighted += $pointH * $credits;
        }

        if ($totalCredits <= 0) {
            return null;
        }

        return self::formatHundredths(self::roundHalfUp($weighted, $totalCredits));
    }

    /**
     * @param  list<array{is_pass?: bool, is_absent?: bool}>  $rows
     */
    public function resultStatus(array $rows, int $atktLimit): ResultStatus
    {
        if ($rows === []) {
            return ResultStatus::Fail;
        }

        $allAbsent = true;
        $fails = 0;

        foreach ($rows as $row) {
            if (! ($row['is_absent'] ?? false)) {
                $allAbsent = false;
            }

            if (! ($row['is_pass'] ?? false)) {
                $fails++;
            }
        }

        if ($allAbsent) {
            return ResultStatus::Absent;
        }

        if ($fails === 0) {
            return ResultStatus::Pass;
        }

        return $fails <= $atktLimit ? ResultStatus::Atkt : ResultStatus::Fail;
    }

    /**
     * CGPA across semesters using the latest attempt per subject.
     *
     * @param  list<list<array{subject_id?: int|string, credits: int, grade_point_hundredths?: int, grade_point?: int|string, attempt_no?: int}>>  $semesters
     */
    public function cgpa(array $semesters): ?string
    {
        $latest = [];
        $synthetic = 0;

        foreach ($semesters as $semesterRows) {
            foreach ($semesterRows as $row) {
                $key = isset($row['subject_id']) ? 's_'.$row['subject_id'] : 'r_'.(++$synthetic);
                $attempt = $row['attempt_no'] ?? 1;

                if (! isset($latest[$key]) || $attempt >= $latest[$key]['attempt_no']) {
                    $latest[$key] = [
                        'credits' => $row['credits'],
                        'grade_point_hundredths' => $row['grade_point_hundredths'] ?? self::toHundredths($row['grade_point'] ?? 0),
                        'attempt_no' => $attempt,
                    ];
                }
            }
        }

        return $this->sgpa(array_values($latest));
    }

    /**
     * Un-rounded comparison: total * 100 * 100 >= min_percent * 100 * max_total.
     *
     * @return array{min_h: int, max_h: int, grade: string, point_h: int, is_pass: bool}|null
     */
    private function findBand(int $totalHundredths, int $maxTotal): ?array
    {
        $lhs = $totalHundredths * 100;

        foreach ($this->bands as $band) {
            if ($lhs >= $band['min_h'] * $maxTotal) {
                return $band;
            }
        }

        return null;
    }
}
