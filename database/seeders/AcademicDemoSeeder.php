<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\HolidayType;
use App\Enums\RoomType;
use App\Enums\SubjectType;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Faculty;
use App\Models\Holiday;
use App\Models\Room;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Academic\CourseService;
use App\Services\Core\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Academic structure for the demo (roadmap 12; non-production only, idempotent):
 * 2026-27 as current year, 3 departments, 5 courses × 6 semesters, ~40
 * subjects, 4 divisions, batches, rooms, holidays and allocations for the demo
 * faculty and HOD.
 */
class AcademicDemoSeeder extends Seeder
{
    public function run(CourseService $courses, SettingsService $settings): void
    {
        if (app()->isProduction()) {
            return;
        }

        $year = AcademicYear::query()->firstOrCreate(['name' => '2026-27'], ['start_date' => '2026-06-15', 'end_date' => '2027-05-31']);

        if (AcademicYear::current() === null) {
            $year->forceFill(['is_current' => true])->save();
            $settings->set('academic.current_year_id', $year->id);
        }

        $departments = [
            'CS' => Department::query()->firstOrCreate(['code' => 'CS'], ['name' => 'Computer Science']),
            'COM' => Department::query()->firstOrCreate(['code' => 'COM'], ['name' => 'Commerce']),
            'MGT' => Department::query()->firstOrCreate(['code' => 'MGT'], ['name' => 'Management']),
        ];

        $catalogue = [
            'BCA' => ['CS', 'Bachelor of Computer Applications', [
                1 => ['Programming in C', 'Computer Fundamentals', 'Mathematics I', 'Communication Skills', 'C Programming Lab'],
                3 => ['Data Structures', 'Object Oriented Programming', 'Database Management Systems', 'Operating Systems', 'DBMS Lab'],
                5 => ['Web Development', 'Software Engineering', 'Computer Networks', 'Python Programming', 'Web Lab'],
            ]],
            'BSCIT' => ['CS', 'B.Sc. Information Technology', [
                1 => ['Digital Electronics', 'Programming Principles', 'Discrete Mathematics', 'Electronics Lab'],
            ]],
            'BCOM' => ['COM', 'Bachelor of Commerce', [
                1 => ['Financial Accounting I', 'Business Economics', 'Business Communication', 'Principles of Management'],
                3 => ['Corporate Accounting', 'Cost Accounting', 'Business Law', 'Income Tax'],
            ]],
            'BBA' => ['MGT', 'Bachelor of Business Administration', [
                1 => ['Management Concepts', 'Business Statistics', 'Marketing Basics', 'Organisational Behaviour'],
            ]],
            'BMS' => ['MGT', 'Bachelor of Management Studies', [
                1 => ['Business Environment', 'Managerial Economics', 'Introduction to Finance', 'Computer Applications in Business'],
            ]],
        ];

        foreach ($catalogue as $code => [$dept, $name, $semesters]) {
            $course = Course::query()->where('code', $code)->first()
                ?? $courses->create(['department_id' => $departments[$dept]->id, 'code' => $code, 'name' => $name,
                    'duration_years' => 3, 'total_semesters' => 6, 'credits_required' => 132]);
            $course->load('semesters');

            foreach ($semesters as $number => $subjects) {
                $semester = $course->semesters->firstWhere('number', $number);

                foreach ($subjects as $i => $subjectName) {
                    $isLab = str_ends_with($subjectName, 'Lab');
                    Subject::query()->firstOrCreate(['code' => sprintf('%s-%d%02d', $code, $number, $i + 1)], [
                        'course_id' => $course->id, 'semester_id' => $semester->id, 'name' => $subjectName,
                        'type' => $isLab ? SubjectType::Practical : SubjectType::Theory,
                        'credits' => $isLab ? 2 : 4,
                        'internal_max' => $isLab ? 50 : 30, 'external_max' => $isLab ? 50 : 70,
                        'internal_pass' => $isLab ? 20 : 12, 'external_pass' => $isLab ? 20 : 28, 'total_pass' => 40,
                    ]);
                }
            }
        }

        $division = fn (string $course, int $semester, string $name): Division => Division::query()->firstOrCreate(
            ['semester_id' => Course::query()->where('code', $course)->firstOrFail()->semesters()->where('number', $semester)->value('id'), 'academic_year_id' => $year->id, 'name' => $name],
            ['course_id' => Course::query()->where('code', $course)->value('id'), 'capacity' => 60],
        );

        $bcaA = $division('BCA', 1, 'A');
        $division('BCA', 1, 'B');
        $division('BCA', 3, 'A');
        $division('BCOM', 1, 'A');

        $a1 = Batch::query()->firstOrCreate(['division_id' => $bcaA->id, 'name' => 'A1']);
        Batch::query()->firstOrCreate(['division_id' => $bcaA->id, 'name' => 'A2']);

        foreach ([['Room 101', RoomType::Classroom, 60], ['Room 102', RoomType::Classroom, 60], ['Room 103', RoomType::Classroom, 60],
            ['Room 104', RoomType::Classroom, 60], ['Computer Lab 1', RoomType::Lab, 30], ['Computer Lab 2', RoomType::Lab, 30],
            ['Seminar Hall', RoomType::Hall, 150]] as [$name, $type, $capacity]) {
            Room::query()->firstOrCreate(['name' => $name], ['type' => $type, 'capacity' => $capacity]);
        }

        foreach ([['2026-08-15', 'Independence Day', HolidayType::Public], ['2026-10-02', 'Gandhi Jayanti', HolidayType::Public],
            ['2026-11-08', 'Diwali', HolidayType::Public], ['2027-01-26', 'Republic Day', HolidayType::Public],
            ['2026-12-25', 'Christmas', HolidayType::Public]] as [$date, $title, $type]) {
            Holiday::query()->firstOrCreate(['academic_year_id' => $year->id, 'date' => $date], ['title' => $title, 'type' => $type]);
        }

        $faculty = Faculty::query()->where('employee_code', 'EMP-DEMO-0004')->first();
        $hod = Faculty::query()->where('employee_code', 'EMP-DEMO-0003')->first();

        if ($faculty === null || $hod === null) {
            return; // DemoUserSeeder not run
        }

        $allocate = fn (string $subject, Faculty $teacher, ?Batch $batch = null) => SubjectAllocation::query()->firstOrCreate(
            ['academic_year_id' => $year->id, 'subject_id' => Subject::query()->where('code', $subject)->value('id'), 'division_id' => $bcaA->id, 'batch_id' => $batch?->id],
            ['faculty_id' => $teacher->id],
        );

        $allocate('BCA-101', $faculty);
        $allocate('BCA-102', $faculty);
        $allocate('BCA-103', $hod);
        $allocate('BCA-105', $faculty, $a1);
    }
}
