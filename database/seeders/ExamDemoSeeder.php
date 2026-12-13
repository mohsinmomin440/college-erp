<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Exams\ComputeResultsAction;
use App\Actions\Exams\PublishResultsAction;
use App\Enums\CertificateType;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\RoleName;
use App\Events\MarksVerified;
use App\Events\ResultsPublished;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Division;
use App\Models\Exam;
use App\Models\MarkSheet;
use App\Models\Room;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use App\Services\Exams\ExamScheduleService;
use App\Services\Exams\ExamService;
use App\Services\Exams\HallTicketService;
use App\Services\Exams\MarksService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Non-production demo for Phase 5: for BCA Sem 1 · A, creates one External
 * exam with schedule, hall tickets, verified marks (realistic spread incl.
 * 1 failure and 1 absent), computed and published results, plus one pending
 * certificate request from student@demo.test. Idempotent.
 */
class ExamDemoSeeder extends Seeder
{
    public function run(
        ExamService $exams,
        ExamScheduleService $schedules,
        HallTicketService $tickets,
        MarksService $marks,
        ComputeResultsAction $compute,
        PublishResultsAction $publish,
        CertificateService $certificates,
    ): void {
        if (app()->isProduction() || Exam::query()->exists()) {
            return;
        }

        $year = AcademicYear::current();
        $bca = Course::query()->where('code', 'BCA')->first();
        $admin = User::query()->where('email', 'admin@demo.test')->first() ?? User::role(RoleName::Admin->value)->first();
        $hod = User::query()->where('email', 'hod@demo.test')->first() ?? User::role(RoleName::Hod->value)->first();
        $faculty = User::query()->where('email', 'faculty@demo.test')->first() ?? User::role(RoleName::Faculty->value)->first();

        if ($year === null || $bca === null || $admin === null || $hod === null || $faculty === null) {
            return;
        }

        $semester = $bca->semesters()->where('number', 1)->first();
        $division = $semester === null ? null : Division::query()
            ->where('academic_year_id', $year->id)
            ->where('semester_id', $semester->id)
            ->where('name', 'A')
            ->first();

        if ($semester === null || $division === null) {
            return;
        }

        $subjects = Subject::query()
            ->where('semester_id', $semester->id)
            ->whereIn('code', ['BCA-101', 'BCA-102', 'BCA-103', 'BCA-105'])
            ->orderBy('code')
            ->get()
            ->values();

        if ($subjects->isEmpty()) {
            return;
        }

        $examStart = $year->start_date->copy()->addMonths(4)->startOfMonth();
        $examEnd = $examStart->copy()->addDays(12);
        $room = Room::query()->where('is_active', true)->orderByDesc('capacity')->first();

        $exam = $exams->save(null, [
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'name' => 'BCA Sem 1 End-Semester Exam',
            'type' => ExamType::External->value,
            'start_date' => $examStart->toDateString(),
            'end_date' => $examEnd->toDateString(),
        ], $admin);

        foreach ($subjects as $i => $subject) {
            $schedules->save($exam, null, [
                'subject_id' => $subject->id,
                'date' => $examStart->copy()->addDays($i * 2)->toDateString(),
                'start_time' => '10:00',
                'end_time' => '13:00',
                'room_id' => $room?->id,
            ]);
        }

        $exams->transition($exam, ExamStatus::Scheduled, $admin);
        $tickets->generate($exam);
        $exams->transition($exam, ExamStatus::MarksEntry, $admin);

        // Spread of internal/external marks across the 8 demo students:
        // #0 (student@demo.test) passes cleanly; #1 fails BCA-101 external; #2 absent in BCA-102 external.
        $spread = [
            [26, 58],
            [22, 16], // fail external (< 28)
            [24, 52],
            [28, 64],
            [20, 44],
            [25, 56],
            [19, 39],
            [27, 61],
        ];

        $sheets = MarkSheet::query()
            ->with('subject')
            ->where('exam_id', $exam->id)
            ->orderBy('subject_id')
            ->get();

        Event::fakeFor(function () use ($sheets, $marks, $faculty, $hod, $spread, $exams, $exam, $admin, $compute, $publish): void {
            $now = now()->toDateTimeString();

            foreach ($sheets as $sheet) {
                $roster = $marks->roster($sheet)->values();
                $rows = [];

                foreach ($roster as $idx => $student) {
                    [$baseInt, $baseExt] = $spread[$idx % count($spread)];

                    $isPractical = $sheet->subject->code === 'BCA-105';
                    $internal = $isPractical ? min($sheet->subject->internal_max, $baseInt + 14) : min($sheet->subject->internal_max, $baseInt);
                    $isAbsent = $sheet->subject->code === 'BCA-102' && ($idx === 2 || $idx === 14);
                    $external = $isAbsent ? null : ($isPractical ? min($sheet->subject->external_max, 36) : ($sheet->subject->code === 'BCA-101' && ($idx === 1 || $idx === 11) ? 16 : min($sheet->subject->external_max, $baseExt)));

                    $rows[] = [
                        'mark_sheet_id' => $sheet->id,
                        'exam_id' => $sheet->exam_id,
                        'subject_id' => $sheet->subject_id,
                        'student_id' => $student->id,
                        'internal_marks' => number_format((float) $internal, 2, '.', ''),
                        'external_marks' => $external !== null ? number_format((float) $external, 2, '.', '') : null,
                        'is_absent' => $isAbsent ? 1 : 0,
                        'status' => $sheet->status->value,
                        'entered_by' => $faculty->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                DB::table('marks')->upsert(
                    $rows,
                    ['exam_id', 'subject_id', 'student_id'],
                    ['mark_sheet_id', 'internal_marks', 'external_marks', 'is_absent', 'status', 'entered_by', 'updated_at'],
                );

                $marks->submit($sheet, $faculty);
                $marks->verify($sheet, $hod);
            }

            $exams->transition($exam, ExamStatus::Verification, $admin);
            $compute->execute($exam);
            $publish->execute($exam, $admin);
        }, [MarksVerified::class, ResultsPublished::class]);

        $demoStudent = Student::query()->whereHas('user', fn ($q) => $q->where('email', 'student@demo.test'))->first();

        if ($demoStudent !== null) {
            $certificates->request($demoStudent, CertificateType::Bonafide, 'Bank education loan renewal', $demoStudent->user);
        }
    }
}
