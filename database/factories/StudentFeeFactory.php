<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FeeStatus;
use App\Models\StudentFee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bare invoice rows for listing tests; real invoices come from GenerateInvoicesAction.
 *
 * @extends Factory<StudentFee>
 */
final class StudentFeeFactory extends Factory
{
    protected $model = StudentFee::class;

    public function definition(): array
    {
        return [
            'invoice_no' => 'INV/TEST/'.fake()->unique()->numerify('######'),
            'gross_paise' => 5000000,
            'concession_paise' => 0,
            'net_paise' => 5000000,
            'paid_paise' => 0,
            'status' => FeeStatus::Pending,
        ];
    }
}
