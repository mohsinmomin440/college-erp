<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Enums\AudienceType;
use App\Enums\EmploymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Models\AcademicYear;
use App\Models\Faculty;
use App\Models\Notice;
use App\Models\Student;
use App\Models\SubjectAllocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for notice audience resolution (Phase 6A §3.2–3.3).
 *
 * Both notification sending (`users()`) and board visibility (`constrainNoticesFor()` /
 * `scopeVisibleTo()`) derive from the same user/student status and audience rules so
 * recipients and viewers can never disagree:
 * - Only `active` users are eligible; inactive/suspended/invited users see nothing new.
 * - Students with status `dropped`, `passed_out`, or `tc_issued` see nothing new (and
 *   do not grant Department/Course/Division visibility to their guardians).
 */
final class NoticeAudience
{
    /** @var list<string> */
    public const ENROLLED_STUDENT_STATUSES = [
        StudentStatus::Active->value,
        StudentStatus::Detained->value,
    ];

    /** @var list<string> */
    public const EXCLUDED_STUDENT_STATUSES = [
        StudentStatus::Dropped->value,
        StudentStatus::PassedOut->value,
        StudentStatus::TcIssued->value,
    ];

    /**
     * Eligible recipients of $notice (used by sending and visibility tests).
     *
     * @return Builder<User>
     */
    public static function users(Notice $notice): Builder
    {
        $query = User::query()
            ->where('status', UserStatus::Active->value)
            ->whereDoesntHave('student', fn (Builder $s) => $s->whereIn('status', self::EXCLUDED_STUDENT_STATUSES));

        $ids = $notice->audience_ids;
        $currentYear = AcademicYear::current();
        $currentYearId = $currentYear !== null ? $currentYear->id : 0;

        return match ($notice->audience_type) {
            AudienceType::All => $query,
            AudienceType::Role => self::filterByRoles($query, $ids),
            AudienceType::Department => self::filterByDepartments($query, $ids),
            AudienceType::Course => self::filterByCourses($query, $ids),
            AudienceType::Division => self::filterByDivisions($query, $ids, $currentYearId),
        };
    }

    /**
     * Constrain a Notice query to notices whose audience matches $user.
     *
     * @param  Builder<Notice>  $query
     * @return Builder<Notice>
     */
    public static function constrainNoticesFor(Builder $query, User $user): Builder
    {
        if (! self::isEligibleUser($user)) {
            return $query->whereRaw('1 = 0');
        }

        $roles = $user->getRoleNames()->map(fn ($r): string => (string) $r)->values()->all();
        $departmentIds = self::userDepartmentIds($user);
        $courseIds = self::userCourseIds($user);
        $currentYear = AcademicYear::current();
        $divisionIds = self::userDivisionIds($user, $currentYear !== null ? $currentYear->id : 0);

        return $query->where(function (Builder $q) use ($roles, $departmentIds, $courseIds, $divisionIds): void {
            $q->where('audience_type', AudienceType::All->value);

            if ($roles !== []) {
                $q->orWhere(function (Builder $r) use ($roles): void {
                    $r->where('audience_type', AudienceType::Role->value)
                        ->where(function (Builder $inner) use ($roles): void {
                            foreach ($roles as $role) {
                                $inner->orWhereJsonContains('audience_ids', $role);
                            }
                        });
                });
            }

            if ($departmentIds !== []) {
                $q->orWhere(function (Builder $d) use ($departmentIds): void {
                    $d->where('audience_type', AudienceType::Department->value)
                        ->where(function (Builder $inner) use ($departmentIds): void {
                            foreach ($departmentIds as $departmentId) {
                                $inner->orWhereJsonContains('audience_ids', $departmentId);
                            }
                        });
                });
            }

            if ($courseIds !== []) {
                $q->orWhere(function (Builder $c) use ($courseIds): void {
                    $c->where('audience_type', AudienceType::Course->value)
                        ->where(function (Builder $inner) use ($courseIds): void {
                            foreach ($courseIds as $courseId) {
                                $inner->orWhereJsonContains('audience_ids', $courseId);
                            }
                        });
                });
            }

            if ($divisionIds !== []) {
                $q->orWhere(function (Builder $div) use ($divisionIds): void {
                    $div->where('audience_type', AudienceType::Division->value)
                        ->where(function (Builder $inner) use ($divisionIds): void {
                            foreach ($divisionIds as $divisionId) {
                                $inner->orWhereJsonContains('audience_ids', $divisionId);
                            }
                        });
                });
            }
        });
    }

    /**
     * Full visibility rule for Notice::scopeVisibleTo().
     *
     * @param  Builder<Notice>  $query
     * @return Builder<Notice>
     */
    public static function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->status !== UserStatus::Active) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $now = now();

        return $query->where(function (Builder $q) use ($user, $now): void {
            $q->where('created_by', $user->getKey())
                ->orWhere(function (Builder $live) use ($user, $now): void {
                    $live->where('publish_at', '<=', $now)
                        ->where(fn (Builder $e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', $now));
                    self::constrainNoticesFor($live, $user);
                });
        });
    }

    public static function isEligibleUser(User $user): bool
    {
        if ($user->status !== UserStatus::Active) {
            return false;
        }

        return ! Student::query()
            ->where('user_id', $user->getKey())
            ->whereIn('status', self::EXCLUDED_STUDENT_STATUSES)
            ->exists();
    }

    /**
     * @param  Builder<User>  $query
     * @param  list<int|string>  $ids
     * @return Builder<User>
     */
    private static function filterByRoles(Builder $query, array $ids): Builder
    {
        $roles = array_values(array_filter(array_map('strval', $ids), fn (string $v): bool => $v !== ''));

        if ($roles === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('roles', fn (Builder $r) => $r->whereIn('name', $roles));
    }

    /**
     * @param  Builder<User>  $query
     * @param  list<int|string>  $ids
     * @return Builder<User>
     */
    private static function filterByDepartments(Builder $query, array $ids): Builder
    {
        $departmentIds = array_values(array_filter(array_map('intval', $ids), fn (int $v): bool => $v > 0));

        if ($departmentIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($departmentIds): void {
            $q->whereHas('faculty', fn (Builder $f) => $f
                ->where('status', EmploymentStatus::Active->value)
                ->whereIn('department_id', $departmentIds))
                ->orWhereHas('student', fn (Builder $s) => $s
                    ->whereIn('status', self::ENROLLED_STUDENT_STATUSES)
                    ->whereHas('course', fn (Builder $c) => $c->whereIn('department_id', $departmentIds)))
                ->orWhereHas('guardian.students', fn (Builder $s) => $s
                    ->whereIn('students.status', self::ENROLLED_STUDENT_STATUSES)
                    ->whereHas('course', fn (Builder $c) => $c->whereIn('department_id', $departmentIds)));
        });
    }

    /**
     * @param  Builder<User>  $query
     * @param  list<int|string>  $ids
     * @return Builder<User>
     */
    private static function filterByCourses(Builder $query, array $ids): Builder
    {
        $courseIds = array_values(array_filter(array_map('intval', $ids), fn (int $v): bool => $v > 0));

        if ($courseIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($courseIds): void {
            $q->whereHas('student', fn (Builder $s) => $s
                ->whereIn('status', self::ENROLLED_STUDENT_STATUSES)
                ->whereIn('course_id', $courseIds))
                ->orWhereHas('guardian.students', fn (Builder $s) => $s
                    ->whereIn('students.status', self::ENROLLED_STUDENT_STATUSES)
                    ->whereIn('students.course_id', $courseIds));
        });
    }

    /**
     * @param  Builder<User>  $query
     * @param  list<int|string>  $ids
     * @return Builder<User>
     */
    private static function filterByDivisions(Builder $query, array $ids, int $currentYearId): Builder
    {
        $divisionIds = array_values(array_filter(array_map('intval', $ids), fn (int $v): bool => $v > 0));

        if ($divisionIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($divisionIds, $currentYearId): void {
            $q->whereHas('student', fn (Builder $s) => $s
                ->whereIn('status', self::ENROLLED_STUDENT_STATUSES)
                ->whereIn('division_id', $divisionIds))
                ->orWhereHas('guardian.students', fn (Builder $s) => $s
                    ->whereIn('students.status', self::ENROLLED_STUDENT_STATUSES)
                    ->whereIn('students.division_id', $divisionIds))
                ->orWhereHas('faculty', fn (Builder $f) => $f
                    ->where('status', EmploymentStatus::Active->value)
                    ->whereHas('allocations', fn (Builder $a) => $a
                        ->where('academic_year_id', $currentYearId)
                        ->whereIn('division_id', $divisionIds)));
        });
    }

    /** @return list<int> */
    private static function userDepartmentIds(User $user): array
    {
        $facultyDept = Faculty::query()
            ->where('user_id', $user->getKey())
            ->where('status', EmploymentStatus::Active->value)
            ->pluck('department_id')
            ->all();

        $studentDept = Student::query()
            ->join('courses', 'courses.id', '=', 'students.course_id')
            ->where('students.user_id', $user->getKey())
            ->whereIn('students.status', self::ENROLLED_STUDENT_STATUSES)
            ->pluck('courses.department_id')
            ->all();

        $childDept = DB::table('guardian_student as gs')
            ->join('guardians as g', 'g.id', '=', 'gs.guardian_id')
            ->join('students as s', 's.id', '=', 'gs.student_id')
            ->join('courses as c', 'c.id', '=', 's.course_id')
            ->where('g.user_id', $user->getKey())
            ->whereNull('g.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereIn('s.status', self::ENROLLED_STUDENT_STATUSES)
            ->pluck('c.department_id')
            ->all();

        return array_values(array_unique(array_map('intval', [...$facultyDept, ...$studentDept, ...$childDept])));
    }

    /** @return list<int> */
    private static function userCourseIds(User $user): array
    {
        $studentCourse = Student::query()
            ->where('user_id', $user->getKey())
            ->whereIn('status', self::ENROLLED_STUDENT_STATUSES)
            ->pluck('course_id')
            ->all();

        $childCourse = DB::table('guardian_student as gs')
            ->join('guardians as g', 'g.id', '=', 'gs.guardian_id')
            ->join('students as s', 's.id', '=', 'gs.student_id')
            ->where('g.user_id', $user->getKey())
            ->whereNull('g.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereIn('s.status', self::ENROLLED_STUDENT_STATUSES)
            ->pluck('s.course_id')
            ->all();

        return array_values(array_unique(array_map('intval', [...$studentCourse, ...$childCourse])));
    }

    /** @return list<int> */
    private static function userDivisionIds(User $user, int $currentYearId): array
    {
        $studentDiv = Student::query()
            ->where('user_id', $user->getKey())
            ->whereIn('status', self::ENROLLED_STUDENT_STATUSES)
            ->whereNotNull('division_id')
            ->pluck('division_id')
            ->all();

        $childDiv = DB::table('guardian_student as gs')
            ->join('guardians as g', 'g.id', '=', 'gs.guardian_id')
            ->join('students as s', 's.id', '=', 'gs.student_id')
            ->where('g.user_id', $user->getKey())
            ->whereNull('g.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereIn('s.status', self::ENROLLED_STUDENT_STATUSES)
            ->whereNotNull('s.division_id')
            ->pluck('s.division_id')
            ->all();

        $facultyDiv = SubjectAllocation::query()
            ->where('academic_year_id', $currentYearId)
            ->whereHas('faculty', fn (Builder $f) => $f
                ->where('user_id', $user->getKey())
                ->where('status', EmploymentStatus::Active->value))
            ->pluck('division_id')
            ->all();

        return array_values(array_unique(array_map('intval', [...$studentDiv, ...$childDiv, ...$facultyDiv])));
    }
}
