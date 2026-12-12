<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\RoleName;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Division;
use App\Models\Exam;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Reports\Contracts\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Shared scoping, role gating, and filter option helpers for unified Reports Hub classes.
 */
abstract class AbstractReport implements Report
{
    public function legacyRoute(): ?string
    {
        return null;
    }

    final public function allowedFor(User $user): bool
    {
        return $user->can('reports.view') && $this->permits($user);
    }

    abstract protected function permits(User $user): bool;

    protected function isAdmin(User $user): bool
    {
        return $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
    }

    /**
     * null = unrestricted (Admin/SuperAdmin); list<int> = HOD department IDs.
     *
     * @return list<int>|null
     */
    protected function departmentScope(User $actor): ?array
    {
        return $this->isAdmin($actor) ? null : TimetablePolicy::hodDepartmentIds($actor);
    }

    protected function defaultYearId(): ?int
    {
        $current = AcademicYear::current();

        if ($current !== null) {
            return $current->id;
        }

        return AcademicYear::query()->orderByDesc('start_date')->value('id');
    }

    /** @return array<int, string> */
    protected function yearOptions(): array
    {
        return AcademicYear::query()
            ->orderByDesc('start_date')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @param  list<int>|null  $departmentIds
     * @return array<int, string>
     */
    protected function courseOptions(?array $departmentIds = null): array
    {
        return Course::query()
            ->when($departmentIds !== null, fn (Builder $q) => $q->whereIn('department_id', $departmentIds === [] ? [0] : $departmentIds))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Course $c): array => [$c->id => $c->code.' — '.$c->name])
            ->all();
    }

    /** @return array<int, string> */
    protected function divisionOptions(User $actor, ?int $yearId): array
    {
        if ($yearId === null) {
            return [];
        }

        if ($this->isAdmin($actor)) {
            return Division::options($yearId);
        }

        $depts = TimetablePolicy::hodDepartmentIds($actor);
        $facultyId = $actor->faculty()->value('id');
        $allocatedDivIds = $facultyId === null ? [] : SubjectAllocation::query()
            ->where('academic_year_id', $yearId)
            ->where('faculty_id', $facultyId)
            ->pluck('division_id')
            ->all();

        return Division::query()
            ->with(['course:id,code,department_id', 'semester:id,number'])
            ->where('academic_year_id', $yearId)
            ->where(function (Builder $q) use ($depts, $allocatedDivIds): void {
                if ($depts !== []) {
                    $q->orWhereHas('course', fn (Builder $c) => $c->whereIn('department_id', $depts));
                }

                if ($allocatedDivIds !== []) {
                    $q->orWhereIn('id', $allocatedDivIds);
                }

                if ($depts === [] && $allocatedDivIds === []) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderBy('course_id')
            ->orderBy('semester_id')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Division $d): array => [$d->id => $d->label()])
            ->all();
    }

    /** @return array<int, string> */
    protected function examOptions(User $actor): array
    {
        return Exam::query()
            ->visibleTo($actor)
            ->with(['academicYear:id,name', 'semester.course:id,code'])
            ->whereIn('type', ['external', 'supplementary'])
            ->orderByDesc('start_date')
            ->get()
            ->mapWithKeys(fn (Exam $e): array => [
                $e->id => $e->name.' ('.$e->semester->course->code.' '.$e->semester->name.')',
            ])
            ->all();
    }

    protected function intFilter(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        $str = trim((string) $value);

        return $str !== '' && ctype_digit($str) && (int) $str > 0 ? (int) $str : null;
    }

    protected function parseDate(mixed $value, Carbon $fallback): Carbon
    {
        $str = trim((string) $value);

        return $str === '' ? $fallback : Carbon::parse($str)->startOfDay();
    }
}
