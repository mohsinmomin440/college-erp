<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\NotificationCategory;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string $login_id
 * @property string $password
 * @property UserStatus $status
 * @property bool $must_change_password
 * @property Carbon|null $email_verified_at
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $invite_token
 * @property Carbon|null $invited_at
 * @property Carbon|null $last_login_at
 * @property string|null $last_login_ip
 * @property string $locale
 * @property array{mail?: array<string, bool>}|null $notification_settings
 * @property-read Faculty|null $faculty
 * @property-read StaffProfile|null $staffProfile
 *
 * @implements VisibleTo<User>
 */
#[Fillable(['name', 'email', 'phone', 'login_id', 'password', 'status', 'must_change_password', 'locale'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'invite_token'])]
class User extends Authenticatable implements HasLocalePreference, VisibleTo
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasAuditTrail, HasFactory, HasRoles, Notifiable, SoftDeletes;

    private ?int $headedDepartmentIdCache = null;

    private bool $headedDepartmentResolved = false;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'invited_at' => 'datetime',
            'last_login_at' => 'datetime',
            'notification_settings' => 'array',
        ];
    }

    /**
     * Emails are stored lower-case so login and uniqueness are case-insensitive everywhere.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => $value === null || trim($value) === '' ? null : mb_strtolower(trim($value)));
    }

    /** @return HasOne<Faculty, $this> */
    public function faculty(): HasOne
    {
        return $this->hasOne(Faculty::class);
    }

    /** @return HasOne<Student, $this> */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /** @return HasOne<Guardian, $this> */
    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    /** @return HasOne<StaffProfile, $this> */
    public function staffProfile(): HasOne
    {
        return $this->hasOne(StaffProfile::class);
    }

    /** @return HasMany<PasswordHistory, $this> */
    public function passwordHistories(): HasMany
    {
        return $this->hasMany(PasswordHistory::class);
    }

    /** @return HasMany<NoticeRead, $this> */
    public function noticeReads(): HasMany
    {
        return $this->hasMany(NoticeRead::class);
    }

    public function wantsMailFor(NotificationCategory|string $category): bool
    {
        $enum = $category instanceof NotificationCategory ? $category : NotificationCategory::tryFrom($category);
        $key = $enum !== null ? $enum->value : (string) $category;
        $configured = $this->notification_settings['mail'][$key] ?? null;

        if ($configured !== null) {
            return (bool) $configured;
        }

        return $enum?->defaultMailEnabled() ?? true;
    }

    public function preferredLocale(): string
    {
        $supported = array_keys((array) config('erp.supported_locales', ['en' => 'English']));

        return in_array($this->locale, $supported, true) ? $this->locale : (string) config('app.locale', 'en');
    }

    /**
     * Roadmap 5.5: Super Admin/Admin see everybody, an HOD sees their own
     * department's faculty, everybody else only themselves.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $departmentId = $user->hasRole(RoleName::Hod->value) ? $user->headedDepartmentId() : null;

        if ($departmentId !== null) {
            return $query->where(fn (Builder $q) => $q
                ->whereKey($user->getKey())
                ->orWhereHas('faculty', fn (Builder $f) => $f->where('department_id', $departmentId)));
        }

        return $query->whereKey($user->getKey());
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeStaff(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereHas('faculty')->orWhereHas('staffProfile'));
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleName::SuperAdmin->value);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** Department this user heads as HOD, or null. Cached for the lifetime of the model. */
    public function headedDepartmentId(): ?int
    {
        if (! $this->headedDepartmentResolved) {
            $id = Department::query()
                ->whereHas('hod', fn (Builder $q) => $q->where('user_id', $this->getKey()))
                ->value('id');
            $this->headedDepartmentIdCache = $id === null ? null : (int) $id;
            $this->headedDepartmentResolved = true;
        }

        return $this->headedDepartmentIdCache;
    }

    public function forgetHeadedDepartment(): void
    {
        $this->headedDepartmentResolved = false;
        $this->headedDepartmentIdCache = null;
    }

    public function employeeCode(): ?string
    {
        return $this->faculty->employee_code ?? $this->staffProfile->employee_code ?? null;
    }

    public function requiresTwoFactor(): bool
    {
        return $this->hasAnyRole((array) config('erp.security.two_factor_roles', []));
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'invite_token'];
    }
}
