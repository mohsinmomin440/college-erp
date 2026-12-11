<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ApprovalStatus;
use App\Models\Concerns\HasAuditTrail;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $payment_id
 * @property Money $amount_paise
 * @property string $reason
 * @property ApprovalStatus $status
 * @property int|null $requested_by
 * @property int|null $approved_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_remarks
 * @property Carbon $created_at
 * @property-read Payment $payment
 * @property-read User|null $requester
 * @property-read User|null $approver
 * @property-read Receipt|null $creditNote
 */
#[Fillable(['payment_id', 'amount_paise', 'reason', 'status', 'requested_by'])]
class Refund extends Model
{
    use HasAuditTrail;

    protected function casts(): array
    {
        return ['amount_paise' => MoneyCast::class, 'status' => ApprovalStatus::class, 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasOne<Receipt, $this> */
    public function creditNote(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }
}
