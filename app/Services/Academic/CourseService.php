<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Exceptions\Domain\AcademicSetupException;
use App\Models\Course;
use App\Models\Semester;
use Illuminate\Support\Facades\DB;

/**
 * Courses own their semesters: creating a course creates "Semester 1..N", and
 * changing total_semesters adds the missing ones or removes unused extra ones.
 */
final class CourseService
{
    public function __construct(private readonly MasterDataService $masterData) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Course
    {
        return DB::transaction(function () use ($data): Course {
            $course = Course::query()->create($data);
            $this->addSemesters($course, 1);

            return $course;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AcademicSetupException when a semester that would be removed is in use
     */
    public function update(Course $course, array $data): Course
    {
        return DB::transaction(function () use ($course, $data): Course {
            /** @var Course $course */
            $course = Course::query()->whereKey($course->getKey())->lockForUpdate()->firstOrFail();
            $oldTotal = $course->total_semesters;
            $course->fill($data)->save();

            $extra = Semester::query()->where('course_id', $course->id)
                ->where('number', '>', $course->total_semesters)->orderBy('number')->get();

            foreach ($extra as $semester) {
                if (($usage = $this->masterData->usage($semester)) !== []) {
                    throw new AcademicSetupException(sprintf(
                        'Cannot reduce to %d semesters: %s',
                        $course->total_semesters,
                        $this->masterData->inUseMessage($semester, $usage),
                    ));
                }

                $semester->delete();
            }

            // Only numbers above the old total: a semester deleted on purpose is not re-created.
            $this->addSemesters($course, $oldTotal + 1);

            return $course;
        });
    }

    private function addSemesters(Course $course, int $from): void
    {
        for ($number = $from; $number <= $course->total_semesters; $number++) {
            Semester::query()->firstOrCreate(
                ['course_id' => $course->id, 'number' => $number],
                ['name' => 'Semester '.$number],
            );
        }
    }
}
