<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\GradeScale;
use App\Models\Holiday;
use App\Models\Period;
use App\Models\Room;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Support\AcademicContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Academic Setup landing page: one card per section with its count. */
final class AcademicSetupHub extends Component
{
    public function mount(): void
    {
        $this->authorize('viewAny', AcademicYear::class);
    }

    public function render(AcademicContext $context): View
    {
        /** @var User $user */
        $user = auth()->user();
        $yearId = $context->yearId();
        $year = $yearId === null ? null : AcademicYear::query()->find($yearId);
        $inYear = fn ($q) => $q->where('academic_year_id', $yearId ?? 0);

        $sections = [
            ['Academic Years', 'academic.years', AcademicYear::query()->count(), 'years'],
            ['Departments', 'academic.departments', Department::query()->count(), 'departments'],
            ['Courses', 'academic.courses', Course::query()->count(), 'courses'],
            ['Semesters', 'academic.semesters', Semester::query()->count(), 'semesters'],
            ['Subjects', 'academic.subjects', Subject::query()->count(), 'subjects'],
            ['Divisions', 'academic.divisions', Division::query()->where($inYear)->count(), 'divisions this year'],
            ['Batches', 'academic.batches', Batch::query()->whereHas('division', $inYear)->count(), 'batches this year'],
            ['Subject Allocation', 'academic.allocations', SubjectAllocation::query()->visibleTo($user)->where($inYear)->count(), 'allocations this year'],
            ['Periods', 'academic.periods', Period::query()->count(), 'periods'],
            ['Rooms', 'academic.rooms', Room::query()->count(), 'rooms'],
            ['Grade Scale', 'academic.grade-scale', GradeScale::query()->count(), 'grade bands'],
            ['Holidays', 'academic.holidays', Holiday::query()->where($inYear)->count(), 'holidays this year'],
        ];

        return view('livewire.academic.hub', [
            'year' => $year,
            'sections' => $sections,
        ])->title('Academic Setup');
    }
}
