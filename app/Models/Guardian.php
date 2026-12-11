<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GuardianRelation;
use App\Models\Concerns\HasAuditTrail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Parent / guardian (roadmap 6.3). Linked to students through guardian_student;
 * that relation is added in Phase 2 together with the Student model.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property GuardianRelation $relation
 * @property string $phone
 * @property string|null $email
 * @property string|null $occupation
 */
#[Fillable(['user_id', 'name', 'relation', 'phone', 'email', 'occupation'])]
class Guardian extends Model
{
    use HasAuditTrail, SoftDeletes;

    protected function casts(): array
    {
        return ['relation' => GuardianRelation::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
