<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GuardianRelation;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\GuardianFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Parent / guardian (roadmap 6.3), keyed by phone: siblings share one guardian
 * (and one parent login) through guardian_student.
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
    /** @use HasFactory<GuardianFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['relation' => GuardianRelation::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Student, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class)->withPivot('is_primary')->withTimestamps();
    }
}
