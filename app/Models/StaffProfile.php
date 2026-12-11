<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuditTrail;
use Database\Factories\StaffProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Admin / Accountant profile (roadmap 6.3).
 *
 * @property int $id
 * @property int $user_id
 * @property string $employee_code
 * @property string $designation
 * @property Carbon|null $joining_date
 */
#[Fillable(['user_id', 'employee_code', 'designation', 'joining_date'])]
class StaffProfile extends Model
{
    /** @use HasFactory<StaffProfileFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['joining_date' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
