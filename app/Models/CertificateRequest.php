<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\RoleName;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\CertificateRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $student_id
 * @property CertificateType $type
 * @property string $purpose
 * @property CertificateStatus $status
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $remarks
 * @property string|null $certificate_no
 * @property int $copy_no
 * @property Carbon|null $issued_at
 * @property int|null $pdf_upload_id
 * @property int|null $result_id
 * @property Carbon|null $leaving_date
 * @property string $verification_id
 * @property-read Student $student
 * @property-read User|null $requester
 * @property-read User|null $decider
 * @property-read Upload|null $pdfUpload
 * @property-read Result|null $result
 *
 * @implements VisibleTo<CertificateRequest>
 */
#[Fillable([
    'student_id', 'type', 'purpose', 'status', 'requested_by', 'decided_by', 'decided_at',
    'remarks', 'certificate_no', 'copy_no', 'issued_at', 'pdf_upload_id', 'result_id',
    'leaving_date', 'verification_id',
])]
class CertificateRequest extends Model implements VisibleTo
{
    /** @use HasFactory<CertificateRequestFactory> */
    use HasAuditTrail, HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $request): void {
            if ($request->verification_id === '' || ! isset($request->verification_id)) {
                $request->verification_id = (string) Str::ulid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => CertificateType::class,
            'status' => CertificateStatus::class,
            'decided_at' => 'datetime',
            'copy_no' => 'integer',
            'issued_at' => 'datetime',
            'leaving_date' => 'date',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<Upload, $this> */
    public function pdfUpload(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'pdf_upload_id');
    }

    /** @return BelongsTo<Result, $this> */
    public function result(): BelongsTo
    {
        return $this->belongsTo(Result::class);
    }

    /**
     * @param  Builder<CertificateRequest>  $query
     * @return Builder<CertificateRequest>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $isStudent = $user->hasRole(RoleName::Student->value);
        $isParent = $user->hasRole(RoleName::Parent->value);

        if (! $isStudent && ! $isParent) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $isStudent, $isParent): void {
            if ($isStudent) {
                $q->orWhereHas('student', fn (Builder $s) => $s->where('user_id', $user->getKey()));
            }

            if ($isParent) {
                $q->orWhereHas('student.guardians', fn (Builder $g) => $g->where('guardians.user_id', $user->getKey()));
            }
        });
    }
}
