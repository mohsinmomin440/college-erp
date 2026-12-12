<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\GradeScale;
use App\Services\Exams\GradeCalculator;
use Illuminate\Support\Facades\Cache;

/**
 * Checks that the grade scale covers 0–100 % without holes (bands are stored
 * with 2 decimals, so 80–89.99 is followed by 90–100).
 */
final class GradeScaleService
{
    public const CACHE_KEY = 'erp.grade_scales';

    /**
     * Cached bands sorted highest min_percent first, stored in integer hundredths.
     *
     * @return list<array{min_h: int, max_h: int, grade: string, point_h: int, is_pass: bool}>
     */
    public function bands(): array
    {
        /** @var list<array{min_h: int, max_h: int, grade: string, point_h: int, is_pass: bool}> $bands */
        $bands = Cache::rememberForever(self::CACHE_KEY, function (): array {
            return GradeScale::query()
                ->orderByDesc('min_percent')
                ->get(['min_percent', 'max_percent', 'grade', 'grade_point', 'is_pass'])
                ->map(fn (GradeScale $band): array => [
                    'min_h' => GradeCalculator::toHundredths((string) $band->min_percent),
                    'max_h' => GradeCalculator::toHundredths((string) $band->max_percent),
                    'grade' => $band->grade,
                    'point_h' => GradeCalculator::toHundredths((string) $band->grade_point),
                    'is_pass' => $band->is_pass,
                ])
                ->all();
        });

        return $bands;
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Human-readable gaps, e.g. "No grade for 40.00 – 44.99 %". Empty when complete.
     *
     * @return list<string>
     */
    public function gaps(): array
    {
        $bands = GradeScale::query()->orderBy('min_percent')->get(['min_percent', 'max_percent']);

        if ($bands->isEmpty()) {
            return ['The grade scale is empty: results cannot be graded.'];
        }

        $gaps = [];
        $expected = 0; // in hundredths of a percent

        foreach ($bands as $band) {
            $min = (int) round((float) $band->min_percent * 100);
            $max = (int) round((float) $band->max_percent * 100);

            if ($min > $expected) {
                $gaps[] = sprintf('No grade for %s – %s %%.', number_format($expected / 100, 2), number_format(($min - 1) / 100, 2));
            }

            $expected = max($expected, $max + 1);
        }

        if ($expected <= 10000) {
            $gaps[] = sprintf('No grade for %s – 100.00 %%.', number_format($expected / 100, 2));
        }

        return $gaps;
    }

    /**
     * Default bands from config/erp.php (Appendix B): percent_min => [grade, points].
     * Each band runs to just below the next one's minimum; the top one to 100.
     *
     * @return list<array{min_percent: string, max_percent: string, grade: string, grade_point: string, is_pass: bool}>
     */
    public function defaultBands(): array
    {
        /** @var array<int, array{0: string, 1: int|float}> $config */
        $config = config('erp.grades', []);
        krsort($config);

        $bands = [];
        $upper = 10000;

        foreach ($config as $min => [$grade, $points]) {
            $bands[] = [
                'min_percent' => number_format($min, 2, '.', ''),
                'max_percent' => number_format($upper / 100, 2, '.', ''),
                'grade' => $grade,
                'grade_point' => number_format((float) $points, 2, '.', ''),
                'is_pass' => (float) $points > 0,
            ];
            $upper = $min * 100 - 1;
        }

        return $bands;
    }
}
