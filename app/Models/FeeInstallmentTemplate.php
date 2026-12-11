<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One installment of a structure: share of the total (basis points) and due date.
 *
 * @property int $id
 * @property int $fee_structure_id
 * @property int $sequence
 * @property int $percent_bp
 * @property Carbon $due_date
 */
#[Fillable(['fee_structure_id', 'sequence', 'percent_bp', 'due_date'])]
class FeeInstallmentTemplate extends Model
{
    protected function casts(): array
    {
        return ['due_date' => 'date'];
    }
}
