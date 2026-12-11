<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A structure with no items or installments; use withPlan() for a full one.
 *
 * @extends Factory<FeeStructure>
 */
final class FeeStructureFactory extends Factory
{
    protected $model = FeeStructure::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'course_id' => Course::factory(),
            'semester_id' => null,
            'category' => null,
            'name' => 'Annual fees',
            'fine_per_day_paise' => 1000,
            'grace_days' => 3,
            'max_fine_paise' => 500000,
            'is_active' => true,
        ];
    }

    /**
     * @param  array<int, int>  $amountsPaise  head amounts
     * @param  array<string, int>  $installments  due date => basis points
     */
    public function withPlan(array $amountsPaise, array $installments): static
    {
        return $this->afterCreating(function (FeeStructure $structure) use ($amountsPaise, $installments): void {
            foreach ($amountsPaise as $amount) {
                $structure->items()->create(['fee_head_id' => FeeHead::factory()->create()->id, 'amount_paise' => $amount]);
            }

            $sequence = 0;

            foreach ($installments as $due => $bp) {
                $structure->installments()->create(['sequence' => ++$sequence, 'percent_bp' => $bp, 'due_date' => $due]);
            }
        });
    }
}
