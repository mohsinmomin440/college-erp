<?php

declare(strict_types=1);

use App\Contracts\FileScanner;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AssignmentException;
use App\Livewire\Assignments\MaterialIndex;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Assignments\StudyMaterialService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
});

it('scopes study materials to matching semester & academic year students and enforces upload/delete permissions', function () {
    $currentYear = AcademicYear::factory()->startingIn(2026)->current()->create();
    $prevYear = AcademicYear::factory()->startingIn(2025)->create(['is_current' => false]);

    $csDept = Department::factory()->create(['code' => 'CS']);
    $comDept = Department::factory()->create(['code' => 'COM']);
    $bca = Course::factory()->withSemesters()->create(['department_id' => $csDept->id, 'code' => 'BCA']);
    $sem1 = $bca->semesters()->where('number', 1)->firstOrFail();
    $sem2 = $bca->semesters()->where('number', 2)->firstOrFail();

    $divSem1Current = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'academic_year_id' => $currentYear->id, 'name' => 'A']);
    $divSem2Current = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem2->id, 'academic_year_id' => $currentYear->id, 'name' => 'A']);
    $divSem1Prev = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'academic_year_id' => $prevYear->id, 'name' => 'A']);

    $facultyOwner = facultyIn($csDept, ['name' => 'Prof Owner']);
    $facultyOther = facultyIn($csDept, ['name' => 'Prof Other']);
    $hodCs = hodOf($csDept);
    $hodCom = hodOf($comDept);
    $admin = userWithRole(RoleName::Admin);

    $subSem1 = Subject::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'code' => 'CS101', 'name' => 'Programming']);
    $subSem2 = Subject::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem2->id, 'code' => 'CS201', 'name' => 'DBMS']);

    SubjectAllocation::factory()->create([
        'academic_year_id' => $currentYear->id,
        'subject_id' => $subSem1->id,
        'division_id' => $divSem1Current->id,
        'faculty_id' => $facultyOwner->faculty->id,
    ]);

    $enrollStudent = function (Division $div, StudentStatus $status = StudentStatus::Active): Student {
        $student = Student::factory()->create([
            'course_id' => $div->course_id,
            'current_semester_id' => $div->semester_id,
            'division_id' => $div->id,
            'academic_year_id' => $div->academic_year_id,
            'status' => $status,
        ]);

        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $div->academic_year_id,
            'semester_id' => $div->semester_id,
            'division_id' => $div->id,
            'status' => EnrollmentStatus::Active,
            'enrolled_at' => '2026-06-15',
        ]);

        return $student;
    };

    $sem1Student = $enrollStudent($divSem1Current);
    $droppedSem1Student = $enrollStudent($divSem1Current, StudentStatus::Dropped);
    $sem2Student = $enrollStudent($divSem2Current);
    $prevYearStudent = $enrollStudent($divSem1Prev);

    $parent = userWithRole(RoleName::Parent);
    Guardian::factory()->create(['user_id' => $parent->id])->students()->attach($sem1Student->id, ['is_primary' => true]);

    $service = app(StudyMaterialService::class);

    // Unallocated subject upload rejected
    expect(fn () => $service->upload([
        'subject_id' => $subSem2->id,
        'title' => 'Unauthorized Notes',
    ], UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'), $facultyOwner))
        ->toThrow(AssignmentException::class);

    // Unallocated faculty upload rejected
    expect(fn () => $service->upload([
        'subject_id' => $subSem1->id,
        'title' => 'Other Faculty Notes',
    ], UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'), $facultyOther))
        ->toThrow(AssignmentException::class);

    // Oversized (> 20MB) or wrong extension/MIME rejected without leaving files
    $filesBefore = Storage::disk('local')->allFiles();
    expect(fn () => $service->upload([
        'subject_id' => $subSem1->id,
        'title' => 'Too Huge',
    ], UploadedFile::fake()->create('huge.pdf', 20481, 'application/pdf'), $facultyOwner))
        ->toThrow(AssignmentException::class)
        ->and(fn () => $service->upload([
            'subject_id' => $subSem1->id,
            'title' => 'Bad MIME',
        ], UploadedFile::fake()->create('bad.pdf', 50, 'text/plain'), $facultyOwner))
        ->toThrow(AssignmentException::class);
    expect(Storage::disk('local')->allFiles())->toBe($filesBefore);

    // Scanner false blocks upload and leaves no file on disk
    app()->instance(FileScanner::class, new class implements FileScanner
    {
        public function scan(UploadedFile $file): bool
        {
            return false;
        }
    });
    expect(fn () => app(StudyMaterialService::class)->upload([
        'subject_id' => $subSem1->id,
        'title' => 'Infected Notes',
    ], UploadedFile::fake()->create('bad.pdf', 50, 'application/pdf'), $facultyOwner))
        ->toThrow(AssignmentException::class);
    expect(Storage::disk('local')->allFiles())->toBe($filesBefore);

    app()->instance(FileScanner::class, new class implements FileScanner
    {
        public function scan(UploadedFile $file): bool
        {
            return true;
        }
    });

    // Faculty uploads via Livewire MaterialIndex
    Livewire::actingAs($facultyOwner)->test(MaterialIndex::class)
        ->call('create')
        ->set('form.subject_id', (string) $subSem1->id)
        ->set('form.title', 'Unit 1 C Pointers Deck')
        ->set('form.description', 'Lecture slides for week 1')
        ->set('form.file', UploadedFile::fake()->create('pointers.pdf', 200, 'application/pdf'))
        ->call('save')
        ->assertHasNoErrors();

    /** @var StudyMaterial $material */
    $material = StudyMaterial::query()->where('title', 'Unit 1 C Pointers Deck')->firstOrFail();

    // Enrolled Sem 1 current-year student sees and can download
    $this->actingAs($sem1Student->user)
        ->get(route('materials.me'))
        ->assertOk()
        ->assertSee('Unit 1 C Pointers Deck');
    $this->actingAs($sem1Student->user)->get(route('materials.download', $material))->assertOk();

    // Sem 2 student, prev-year student, dropped student cannot see or download; parent gets 403 on both
    $this->actingAs($sem2Student->user)->get(route('materials.me'))->assertOk()->assertDontSee('Unit 1 C Pointers Deck');
    $this->actingAs($sem2Student->user)->get(route('materials.download', $material))->assertForbidden();
    $this->actingAs($prevYearStudent->user)->get(route('materials.download', $material))->assertForbidden();
    $this->actingAs($droppedSem1Student->user)->get(route('materials.download', $material))->assertForbidden();
    $this->actingAs($parent)->get(route('materials.me'))->assertForbidden();
    $this->actingAs($parent)->get(route('materials.download', $material))->assertForbidden();

    // Delete rules: unrelated faculty & unrelated HOD blocked; same-dept HOD, uploader, and Admin allowed
    $this->actingAs($facultyOther)->get(route('materials.index'))->assertOk();
    Livewire::actingAs($facultyOther)->test(MaterialIndex::class)->call('delete', $material->id)->assertForbidden();
    Livewire::actingAs($hodCom)->test(MaterialIndex::class)->call('delete', $material->id)->assertForbidden();

    $secondMat = app(StudyMaterialService::class)->upload([
        'subject_id' => $subSem1->id,
        'title' => 'Unit 2 Arrays',
    ], UploadedFile::fake()->create('arrays.pptx', 120, 'application/vnd.openxmlformats-officedocument.presentationml.presentation'), $facultyOwner);

    Livewire::actingAs($hodCs)->test(MaterialIndex::class)->call('delete', $material->id)->assertHasNoErrors();
    expect(StudyMaterial::query()->find($material->id))->toBeNull();

    Livewire::actingAs($admin)->test(MaterialIndex::class)->call('delete', $secondMat->id)->assertHasNoErrors();
    expect(StudyMaterial::query()->find($secondMat->id))->toBeNull();
});
