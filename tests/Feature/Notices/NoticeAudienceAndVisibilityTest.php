<?php

declare(strict_types=1);

use App\Enums\AudienceType;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Guardian;
use App\Models\Notice;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Notices\NoticeAudience;
use App\Services\Students\StudentService;

beforeEach(fn () => seedRoles());

function audienceFixture(): object
{
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $csDept = Department::factory()->create(['code' => 'CS']);
    $comDept = Department::factory()->create(['code' => 'COM']);

    $bca = Course::factory()->withSemesters()->create(['department_id' => $csDept->id, 'code' => 'BCA']);
    $bcom = Course::factory()->withSemesters()->create(['department_id' => $comDept->id, 'code' => 'BCOM']);

    $bcaSem1 = $bca->semesters()->where('number', 1)->firstOrFail();
    $bcomSem1 = $bcom->semesters()->where('number', 1)->firstOrFail();

    $divA = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $bcaSem1->id, 'academic_year_id' => $year->id, 'name' => 'A']);
    $divB = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $bcaSem1->id, 'academic_year_id' => $year->id, 'name' => 'B']);
    $divCom = Division::factory()->create(['course_id' => $bcom->id, 'semester_id' => $bcomSem1->id, 'academic_year_id' => $year->id, 'name' => 'A']);

    $csFaculty = facultyIn($csDept);
    $comFaculty = facultyIn($comDept);
    $subject = Subject::factory()->create(['course_id' => $bca->id, 'semester_id' => $bcaSem1->id, 'code' => 'BCA101']);
    SubjectAllocation::factory()->create([
        'academic_year_id' => $year->id,
        'subject_id' => $subject->id,
        'division_id' => $divA->id,
        'faculty_id' => $csFaculty->faculty->id,
    ]);

    $studentA = Student::factory()->create(['division_id' => $divA->id, 'course_id' => $bca->id, 'current_semester_id' => $bcaSem1->id, 'academic_year_id' => $year->id]);
    $studentB = Student::factory()->create(['division_id' => $divB->id, 'course_id' => $bca->id, 'current_semester_id' => $bcaSem1->id, 'academic_year_id' => $year->id]);
    $studentCom = Student::factory()->create(['division_id' => $divCom->id, 'course_id' => $bcom->id, 'current_semester_id' => $bcomSem1->id, 'academic_year_id' => $year->id]);

    $parentA = userWithRole(RoleName::Parent);
    $guardianA = Guardian::factory()->create(['user_id' => $parentA->id]);
    $guardianA->students()->attach($studentA->id, ['is_primary' => true]);

    $droppedStudent = Student::factory()->create([
        'division_id' => $divA->id, 'course_id' => $bca->id, 'current_semester_id' => $bcaSem1->id,
        'academic_year_id' => $year->id, 'status' => StudentStatus::Dropped,
    ]);
    $passedOutStudent = Student::factory()->create([
        'division_id' => $divA->id, 'course_id' => $bca->id, 'current_semester_id' => $bcaSem1->id,
        'academic_year_id' => $year->id, 'status' => StudentStatus::PassedOut,
    ]);
    $tcStudent = Student::factory()->create([
        'division_id' => $divA->id, 'course_id' => $bca->id, 'current_semester_id' => $bcaSem1->id,
        'academic_year_id' => $year->id, 'status' => StudentStatus::TcIssued,
    ]);
    $inactiveFaculty = facultyIn($csDept);
    $inactiveFaculty->forceFill(['status' => UserStatus::Inactive])->save();

    $admin = userWithRole(RoleName::Admin);

    return (object) compact(
        'year', 'csDept', 'comDept', 'bca', 'bcom', 'bcaSem1', 'divA', 'divB', 'divCom',
        'csFaculty', 'comFaculty', 'studentA', 'studentB', 'studentCom', 'parentA',
        'droppedStudent', 'passedOutStudent', 'tcStudent', 'inactiveFaculty', 'admin',
    );
}

it('enforces the audience matrix across all types and excludes dropped, passed out, tc_issued, and inactive users', function () {
    $f = audienceFixture();

    $assertAudience = function (Notice $notice, array $expectedIn, array $expectedOut): void {
        $recipientIds = NoticeAudience::users($notice)->pluck('id')->all();

        foreach ($expectedIn as $user) {
            expect($recipientIds)->toContain($user->id)
                ->and(Notice::query()->visibleTo($user)->whereKey($notice->id)->exists())->toBeTrue();
        }

        foreach ($expectedOut as $user) {
            expect($recipientIds)->not->toContain($user->id)
                ->and(Notice::query()->visibleTo($user)->whereKey($notice->id)->exists())->toBeFalse();
        }
    };

    // 1. All
    $all = Notice::factory()->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $f->admin->id]);
    $assertAudience(
        $all,
        [$f->csFaculty, $f->studentA->user, $f->studentCom->user, $f->parentA],
        [$f->droppedStudent->user, $f->passedOutStudent->user, $f->tcStudent->user, $f->inactiveFaculty],
    );

    // 2. Role
    $roleNotice = Notice::factory()->create(['audience_type' => AudienceType::Role, 'audience_ids' => [RoleName::Faculty->value], 'created_by' => $f->admin->id]);
    $assertAudience(
        $roleNotice,
        [$f->csFaculty, $f->comFaculty],
        [$f->studentA->user, $f->parentA, $f->inactiveFaculty],
    );

    // 3. Department (staff in dept + students in dept's courses + parents via child)
    $deptNotice = Notice::factory()->create(['audience_type' => AudienceType::Department, 'audience_ids' => [$f->csDept->id], 'created_by' => $f->admin->id]);
    $assertAudience(
        $deptNotice,
        [$f->csFaculty, $f->studentA->user, $f->studentB->user, $f->parentA],
        [$f->comFaculty, $f->studentCom->user, $f->droppedStudent->user, $f->passedOutStudent->user, $f->inactiveFaculty],
    );

    // 4. Course (students of course + parents via child; not faculty unless they happen to be student/parent)
    $courseNotice = Notice::factory()->create(['audience_type' => AudienceType::Course, 'audience_ids' => [$f->bca->id], 'created_by' => $f->admin->id]);
    $assertAudience(
        $courseNotice,
        [$f->studentA->user, $f->studentB->user, $f->parentA],
        [$f->csFaculty, $f->studentCom->user, $f->droppedStudent->user],
    );

    // 5. Division (current division students + parents + allocated faculty in current year)
    $divNotice = Notice::factory()->create(['audience_type' => AudienceType::Division, 'audience_ids' => [$f->divA->id], 'created_by' => $f->admin->id]);
    $assertAudience(
        $divNotice,
        [$f->studentA->user, $f->parentA, $f->csFaculty],
        [$f->studentB->user, $f->studentCom->user, $f->comFaculty, $f->droppedStudent->user],
    );
});

it('updates division notice visibility immediately when a student changes division', function () {
    $f = audienceFixture();

    $noticeA = Notice::factory()->create(['audience_type' => AudienceType::Division, 'audience_ids' => [$f->divA->id], 'created_by' => $f->admin->id]);
    $noticeB = Notice::factory()->create(['audience_type' => AudienceType::Division, 'audience_ids' => [$f->divB->id], 'created_by' => $f->admin->id]);

    // Give studentA an active enrollment so StudentService::moveToDivision can move them.
    StudentEnrollment::query()->create([
        'student_id' => $f->studentA->id,
        'academic_year_id' => $f->year->id,
        'semester_id' => $f->bcaSem1->id,
        'division_id' => $f->divA->id,
        'status' => EnrollmentStatus::Active,
    ]);

    expect(Notice::query()->visibleTo($f->studentA->user)->pluck('id')->all())
        ->toContain($noticeA->id)
        ->not->toContain($noticeB->id);

    app(StudentService::class)->moveToDivision($f->studentA, $f->divB);

    expect(Notice::query()->visibleTo($f->studentA->user)->pluck('id')->all())
        ->toContain($noticeB->id)
        ->not->toContain($noticeA->id)
        ->and(NoticeAudience::users($noticeB)->pluck('id')->all())->toContain($f->studentA->user->id)
        ->and(NoticeAudience::users($noticeA)->pluck('id')->all())->not->toContain($f->studentA->user->id);
});

it('orders pinned notices first then newest publish_at descending', function () {
    $admin = userWithRole(RoleName::Admin);
    $student = Student::factory()->create();

    $olderPinned = Notice::factory()->pinned()->create(['publish_at' => now()->subDays(2), 'created_by' => $admin->id]);
    $newestUnpinned = Notice::factory()->create(['publish_at' => now()->subHour(), 'created_by' => $admin->id]);
    $olderUnpinned = Notice::factory()->create(['publish_at' => now()->subDays(1), 'created_by' => $admin->id]);

    $ids = Notice::query()->live()->visibleTo($student->user)->ordered()->pluck('id')->all();

    expect($ids)->toBe([$olderPinned->id, $newestUnpinned->id, $olderUnpinned->id]);
});
