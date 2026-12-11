<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Services\Core\SettingsService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Distinct, non-overlapping years: 2001-02, 2002-03, … unless given.
 *
 * @extends Factory<AcademicYear>
 */
class AcademicYearFactory extends Factory
{
    private static int $next = 2000;

    public function definition(): array
    {
        $start = ++self::$next;

        return self::forStartYear($start);
    }

    /** @return array{name: string, start_date: string, end_date: string, is_active: bool} */
    public static function forStartYear(int $start): array
    {
        return [
            'name' => $start.'-'.str_pad((string) (($start + 1) % 100), 2, '0', STR_PAD_LEFT),
            'start_date' => $start.'-06-01',
            'end_date' => ($start + 1).'-05-31',
            'is_active' => true,
        ];
    }

    public function startingIn(int $year): static
    {
        return $this->state(fn (): array => self::forStartYear($year));
    }

    /** Like AcademicYearService::setCurrent: the flag plus the setting AcademicContext reads. */
    public function current(): static
    {
        return $this->afterCreating(function (AcademicYear $y): void {
            $y->forceFill(['is_current' => true])->save();
            app(SettingsService::class)->set('academic.current_year_id', $y->id);
        });
    }
}
