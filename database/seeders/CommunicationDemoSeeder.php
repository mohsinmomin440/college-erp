<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AudienceType;
use App\Enums\RoleName;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Notice;
use App\Models\Student;
use App\Models\StudyMaterial;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Services\Core\UploadService;
use Illuminate\Database\Seeder;

/**
 * Non-production demo for Phase 6 (idempotent): notices across all visibility scopes,
 * scheduled/expired notices, assignments with graded & pending submissions, and study material PDFs.
 */
class CommunicationDemoSeeder extends Seeder
{
    public function run(UploadService $uploads): void
    {
        if (app()->isProduction() || Notice::query()->exists() || Assignment::query()->exists()) {
            return;
        }

        $year = AcademicYear::current();
        $csDept = Department::query()->where('code', 'CS')->first();
        $bca = Course::query()->where('code', 'BCA')->first();
        $admin = User::query()->where('email', 'admin@demo.test')->first() ?? User::role(RoleName::Admin->value)->first();
        $hod = User::query()->where('email', 'hod@demo.test')->first() ?? User::role(RoleName::Hod->value)->first();
        $facultyUser = User::query()->where('email', 'faculty@demo.test')->first() ?? User::role(RoleName::Faculty->value)->first();

        if ($year === null || $csDept === null || $bca === null || $admin === null || $hod === null || $facultyUser === null) {
            return;
        }

        $divisionA = Division::query()
            ->where('course_id', $bca->id)
            ->where('academic_year_id', $year->id)
            ->where('name', 'A')
            ->whereHas('semester', fn ($q) => $q->where('number', 1))
            ->first();

        if ($divisionA === null) {
            return;
        }

        // 1. Notices across All, Role, Department, Division, plus scheduled & expired samples
        Notice::query()->create([
            'title' => 'Welcome to Academic Session 2026–27',
            'body' => "## Orientation Schedule\n\nAll students and faculty members are requested to assemble in the **Main Auditorium** at **10:00 AM** on Monday.",
            'audience_type' => AudienceType::All,
            'audience_ids' => [],
            'publish_at' => now()->subDays(3),
            'expires_at' => now()->addMonths(2),
            'is_pinned' => true,
            'created_by' => $admin->id,
            'notified_at' => now()->subDays(3),
        ]);

        Notice::query()->create([
            'title' => 'Mid-Semester Fee Installment Reminder',
            'body' => 'Parents and students are advised to clear pending fee installments before the due date to avoid late fines.',
            'audience_type' => AudienceType::Role,
            'audience_ids' => [RoleName::Student->value, RoleName::Parent->value],
            'publish_at' => now()->subDays(2),
            'is_pinned' => false,
            'created_by' => $admin->id,
            'notified_at' => now()->subDays(2),
        ]);

        Notice::query()->create([
            'title' => 'CS Department Project Review Guidelines',
            'body' => "### Submission Checklist\n- Synopsis in PDF format\n- Source code archive\n- Weekly lab log verification",
            'audience_type' => AudienceType::Department,
            'audience_ids' => [$csDept->id],
            'publish_at' => now()->subDay(),
            'is_pinned' => false,
            'created_by' => $hod->id,
            'notified_at' => now()->subDay(),
        ]);

        Notice::query()->create([
            'title' => 'BCA Sem 1 Div A Extra Lab Session',
            'body' => 'A practical doubt-clearing lab will be held in **Lab 2** this Friday at 02:00 PM.',
            'audience_type' => AudienceType::Division,
            'audience_ids' => [$divisionA->id],
            'publish_at' => now()->subHours(6),
            'is_pinned' => false,
            'created_by' => $facultyUser->id,
            'notified_at' => now()->subHours(6),
        ]);

        Notice::query()->create([
            'title' => 'Upcoming Annual Tech Fest Registrations (Scheduled)',
            'body' => 'Team registrations open next week at the Student Activity Center.',
            'audience_type' => AudienceType::All,
            'audience_ids' => [],
            'publish_at' => now()->addDays(3),
            'is_pinned' => false,
            'created_by' => $admin->id,
        ]);

        Notice::query()->create([
            'title' => 'Old Library Timings Archive',
            'body' => 'Summer vacation timings (expired notice).',
            'audience_type' => AudienceType::All,
            'audience_ids' => [],
            'publish_at' => now()->subDays(20),
            'expires_at' => now()->subDays(5),
            'is_pinned' => false,
            'created_by' => $admin->id,
            'notified_at' => now()->subDays(20),
        ]);

        // 2. Assignments & Study Materials for Demo Faculty's Allocation
        $facultyId = $facultyUser->faculty()->value('id');

        if ($facultyId === null) {
            return;
        }

        $allocation = SubjectAllocation::query()
            ->where('academic_year_id', $year->id)
            ->where('division_id', $divisionA->id)
            ->where('faculty_id', $facultyId)
            ->first();

        if ($allocation === null) {
            return;
        }

        $openAssignment = Assignment::query()->create([
            'subject_allocation_id' => $allocation->id,
            'title' => 'C Programming Lab — Arrays & Pointers',
            'description' => 'Solve exercises 1 to 5 from the lab manual and submit a single compiled **PDF** report with sample outputs.',
            'due_at' => now()->addDays(5),
            'max_marks' => 25,
            'allow_late' => true,
            'created_by' => $facultyUser->id,
        ]);

        $pastAssignment = Assignment::query()->create([
            'subject_allocation_id' => $allocation->id,
            'title' => 'Data Types & Control Flow Exercise',
            'description' => 'Write flowcharts and C programs demonstrating loops and switch-case branching.',
            'due_at' => now()->subDays(2),
            'max_marks' => 20,
            'allow_late' => true,
            'created_by' => $facultyUser->id,
        ]);

        $demoPdfStub = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $students = Student::query()
            ->where('division_id', $divisionA->id)
            ->orderBy('id')
            ->limit(3)
            ->get();

        foreach ($students as $index => $student) {
            $subUpload = $uploads->storeContents(
                $demoPdfStub,
                'submission-'.$student->enrollment_no.'.pdf',
                'application/pdf',
                'assignments/'.$pastAssignment->id.'/'.$student->id,
                null,
                $student->user_id,
            );

            $isGraded = $index === 1;

            AssignmentSubmission::query()->create([
                'assignment_id' => $pastAssignment->id,
                'student_id' => $student->id,
                'upload_id' => $subUpload->id,
                'submitted_at' => now()->subDays(3),
                'is_late' => false,
                'marks' => $isGraded ? '18.50' : null,
                'feedback' => $isGraded ? 'Clean flowchart and boundary tests.' : null,
                'graded_by' => $isGraded ? $facultyUser->id : null,
                'graded_at' => $isGraded ? now()->subDay() : null,
            ]);
        }

        $matUpload1 = $uploads->storeContents(
            $demoPdfStub,
            'unit-1-pointers-notes.pdf',
            'application/pdf',
            'materials/'.$year->id.'/'.$allocation->subject_id,
            null,
            $facultyUser->id,
        );

        StudyMaterial::query()->create([
            'subject_id' => $allocation->subject_id,
            'academic_year_id' => $year->id,
            'title' => 'Unit 1 — Pointers & Dynamic Memory Notes',
            'description' => 'Lecture handout covering pointer arithmetic, arrays, and malloc/free.',
            'upload_id' => $matUpload1->id,
            'uploaded_by' => $facultyUser->id,
        ]);

        $matUpload2 = $uploads->storeContents(
            $demoPdfStub,
            'unit-2-question-bank.pdf',
            'application/pdf',
            'materials/'.$year->id.'/'.$allocation->subject_id,
            null,
            $facultyUser->id,
        );

        StudyMaterial::query()->create([
            'subject_id' => $allocation->subject_id,
            'academic_year_id' => $year->id,
            'title' => 'Unit 2 — Practice Question Bank',
            'description' => 'Previous external exam short & long questions.',
            'upload_id' => $matUpload2->id,
            'uploaded_by' => $facultyUser->id,
        ]);
    }
}
