<?php

declare(strict_types=1);

use App\Actions\Fees\GenerateInvoicesAction;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\FeeStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Exceptions\Domain\ExamException;
use App\Livewire\Exams\ExamIndex;
use App\Livewire\Exams\ExamShow;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Exam;
use App\Models\FeeStructure;
use App\Models\HallTicket;
use App\Models\Period;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Core\SettingsService;
use App\Services\Exams\ExamScheduleService;
use App\Services\Exams\ExamService;
use App\Services\Exams\HallTicketService;
use App\Support\VerificationToken;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    seedRoles();
    $this->travelTo(Carbon::parse('2026-10-15 10:00:00'));
    $this->setup = admissionSetup();
    $this->admin = userWithRole(RoleName::Admin);
    $this->hod = hodOf($this->setup->department);
    $this->s1 = Subject::factory()->create([
        'course_id' => $this->setup->course->id,
        'semester_id' => $this->setup->semester->id,
        'code' => 'BCA-101',
        'name' => 'C Programming',
        'internal_max' => 30,
        'external_max' => 70,
    ]);
    $this->s2 = Subject::factory()->create([
        'course_id' => $this->setup->course->id,
        'semester_id' => $this->setup->semester->id,
        'code' => 'BCA-102',
        'name' => 'Mathematics',
        'internal_max' => 30,
        'external_max' => 70,
    ]);
    $this->room = Room::factory()->create(['name' => 'Room 101', 'capacity' => 60]);
    $this->students = Student::factory()->count(2)->sequence(
        fn ($s) => ['enrollment_no' => 'EX'.str_pad((string) ($s->index + 1), 3, '0', STR_PAD_LEFT)],
    )->create(['division_id' => $this->setup->division->id]);

    foreach ($this->students as $student) {
        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $this->setup->year->id,
            'semester_id' => $this->setup->semester->id,
            'division_id' => $this->setup->division->id,
            'status' => EnrollmentStatus::Active,
        ]);
    }
});

it('creates, edits and deletes draft exams with date validation', function (): void {
    $exams = app(ExamService::class);

    expect(fn () => $exams->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'Outside Year',
        'type' => ExamType::External->value,
        'start_date' => '2025-01-10',
        'end_date' => '2025-01-20',
    ], $this->admin))->toThrow(ExamException::class, 'inside academic year');

    $exam = $exams->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'Sem 1 External',
        'type' => ExamType::External->value,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-20',
    ], $this->admin);

    expect($exam->status)->toBe(ExamStatus::Draft);

    $updated = $exams->save($exam, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'Sem 1 End Exam',
        'type' => ExamType::External->value,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-22',
    ], $this->admin);

    expect($updated->name)->toBe('Sem 1 End Exam');

    $exams->delete($updated);
    expect(Exam::query()->count())->toBe(0);
});

it('enforces all 4 schedule clash rules, allows touching times, and locks schedule after Draft', function (): void {
    $exams = app(ExamService::class);
    $schedules = app(ExamScheduleService::class);

    $exam = $exams->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'Sem 1 External',
        'type' => ExamType::External->value,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-20',
    ], $this->admin);

    $first = $schedules->save($exam, null, [
        'subject_id' => $this->s1->id,
        'date' => '2026-11-12',
        'start_time' => '10:00',
        'end_time' => '12:00',
        'room_id' => $this->room->id,
    ]);
    expect($first->max_marks)->toBe(70);

    // Clash 1: same exam overlapping time
    expect(fn () => $schedules->save($exam, null, [
        'subject_id' => $this->s2->id,
        'date' => '2026-11-12',
        'start_time' => '11:00',
        'end_time' => '13:00',
    ]))->toThrow(ExamException::class, 'this same exam');

    // Clash 2: another exam of the same semester and academic year overlapping time
    $otherSameSem = $exams->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'Sem 1 Internal',
        'type' => ExamType::Internal->value,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-20',
    ], $this->admin);
    expect(fn () => $schedules->save($otherSameSem, null, [
        'subject_id' => $this->s2->id,
        'date' => '2026-11-12',
        'start_time' => '11:30',
        'end_time' => '12:30',
    ]))->toThrow(ExamException::class, 'same semester and year');

    // Clash 3: same room used by an exam of a DIFFERENT course/semester at overlapping time
    $otherCourse = Course::factory()->withSemesters()->create(['department_id' => $this->setup->department->id, 'code' => 'MCA']);
    $otherSem = $otherCourse->semesters()->where('number', 1)->firstOrFail();
    $otherSubject = Subject::factory()->create(['course_id' => $otherCourse->id, 'semester_id' => $otherSem->id, 'code' => 'MCA-101']);
    $otherCourseExam = $exams->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $otherSem->id,
        'name' => 'MCA Sem 1',
        'type' => ExamType::External->value,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-20',
    ], $this->admin);
    expect(fn () => $schedules->save($otherCourseExam, null, [
        'subject_id' => $otherSubject->id,
        'date' => '2026-11-12',
        'start_time' => '10:30',
        'end_time' => '12:30',
        'room_id' => $this->room->id,
    ]))->toThrow(ExamException::class, 'already booked');

    // Clash 4: room capacity < enrolled students (2 enrolled, room capacity 1)
    $tinyRoom = Room::factory()->create(['name' => 'Tiny Room', 'capacity' => 1]);
    expect(fn () => $schedules->save($exam, null, [
        'subject_id' => $this->s2->id,
        'date' => '2026-11-12',
        'start_time' => '14:00',
        'end_time' => '16:00',
        'room_id' => $tinyRoom->id,
    ]))->toThrow(ExamException::class, 'capacity');

    // Touching ends (12:00–14:00 right after 10:00–12:00) are allowed, and Internal defaults to internal_max
    $touching = $schedules->save($exam, null, [
        'subject_id' => $this->s2->id,
        'date' => '2026-11-12',
        'start_time' => '12:00',
        'end_time' => '14:00',
        'room_id' => $this->room->id,
    ]);
    expect($touching->timeWindow())->toBe('12:00–14:00');

    // Cannot delete Draft exam once it has schedules
    expect(fn () => $exams->delete($exam))->toThrow(ExamException::class, 'scheduled papers');

    // Schedule locked after leaving Draft
    $exams->transition($exam, ExamStatus::Scheduled, $this->admin);
    expect(fn () => $schedules->delete($first))->toThrow(ExamException::class, 'locked');
});

it('rejects invalid status jumps and blocks HOD of another department with 403', function (): void {
    $exams = app(ExamService::class);
    $exam = $exams->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'Sem 1 External',
        'type' => ExamType::External->value,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-20',
    ], $this->admin);

    // Cannot transition Draft -> Scheduled without at least 1 scheduled paper
    expect(fn () => $exams->transition($exam, ExamStatus::Scheduled, $this->admin))->toThrow(ExamException::class, 'at least one subject');
    // Cannot jump Draft -> MarksEntry or Draft -> Published
    expect(fn () => $exams->transition($exam, ExamStatus::MarksEntry, $this->admin))->toThrow(ExamException::class, 'cannot transition');
    expect(fn () => $exams->transition($exam, ExamStatus::Published, $this->admin))->toThrow(ExamException::class, 'publishing results');

    app(ExamScheduleService::class)->save($exam, null, [
        'subject_id' => $this->s1->id,
        'date' => '2026-11-12',
        'start_time' => '10:00',
        'end_time' => '13:00',
    ]);

    // Own HOD can open and transition
    Livewire::actingAs($this->hod)->test(ExamShow::class, ['exam' => $exam])->assertOk();

    // Another department's HOD gets 403
    $otherDept = Department::factory()->create(['code' => 'COM']);
    $otherHod = hodOf($otherDept);
    $this->actingAs($otherHod)->get(route('exams.show', $exam))->assertForbidden();
    Livewire::actingAs($otherHod)->test(ExamIndex::class)->call('edit', $exam->id)->assertForbidden();
});

it('generates idempotent hall tickets, blocks defaulters and short attendance when enabled, allows Admin override, and restricts downloads', function (): void {
    $exams = app(ExamService::class);
    $schedules = app(ExamScheduleService::class);
    $tickets = app(HallTicketService::class);

    $exam = $exams->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'Sem 1 External',
        'type' => ExamType::External->value,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-20',
    ], $this->admin);
    $schedules->save($exam, null, [
        'subject_id' => $this->s1->id,
        'date' => '2026-11-12',
        'start_time' => '10:00',
        'end_time' => '13:00',
        'room_id' => $this->room->id,
    ]);

    // Cannot generate while Draft
    expect(fn () => $tickets->generate($exam))->toThrow(ExamException::class);

    $exams->transition($exam, ExamStatus::Scheduled, $this->admin);

    [$studentA, $studentB] = $this->students->all();

    // Make studentA a fee defaulter (overdue installment in this year)
    $structure = FeeStructure::factory()->withPlan([100000], ['2026-07-01' => 10000])->create([
        'academic_year_id' => $this->setup->year->id,
        'course_id' => $this->setup->course->id,
    ]);
    $invoice = app(GenerateInvoicesAction::class)->forStudent($studentA, $structure);
    $invoice->installments()->update(['status' => FeeStatus::Overdue->value]);

    // Make studentB short attendance (1 session, absent → 0% < 75%)
    $faculty = facultyIn($this->setup->department);
    $allocation = SubjectAllocation::factory()->create([
        'academic_year_id' => $this->setup->year->id,
        'subject_id' => $this->s1->id,
        'division_id' => $this->setup->division->id,
        'faculty_id' => $faculty->faculty->id,
    ]);
    $period = Period::factory()->create(['start_time' => '09:00', 'end_time' => '10:00']);
    $session = AttendanceSession::factory()->create([
        'subject_allocation_id' => $allocation->id,
        'division_id' => $this->setup->division->id,
        'period_id' => $period->id,
        'date' => '2026-09-01',
        'marked_by' => $faculty->faculty->id,
        'submitted_at' => now(),
    ]);
    AttendanceRecord::query()->create(['session_id' => $session->id, 'student_id' => $studentB->id, 'status' => AttendanceStatus::Absent]);
    // Student C has NO attendance sessions (null %) and no overdue fees → NOT blocked
    $studentC = Student::factory()->create(['division_id' => $this->setup->division->id, 'enrollment_no' => 'EX003']);
    StudentEnrollment::query()->create([
        'student_id' => $studentC->id,
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'division_id' => $this->setup->division->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $firstRun = $tickets->generate($exam);
    $secondRun = $tickets->generate($exam); // idempotent!

    expect($firstRun)->toBe(['created' => 3, 'blocked' => 2, 'skipped' => 0])
        ->and($secondRun)->toBe(['created' => 0, 'blocked' => 0, 'skipped' => 3])
        ->and(HallTicket::query()->where('exam_id', $exam->id)->count())->toBe(3);

    $ticketA = HallTicket::query()->where('exam_id', $exam->id)->where('student_id', $studentA->id)->firstOrFail();
    $ticketB = HallTicket::query()->where('exam_id', $exam->id)->where('student_id', $studentB->id)->firstOrFail();
    $ticketC = HallTicket::query()->where('exam_id', $exam->id)->where('student_id', $studentC->id)->firstOrFail();

    expect($ticketA->ticket_no)->toBe("HT/{$exam->id}/0001")
        ->and($ticketA->isBlocked())->toBeTrue()
        ->and($ticketA->blocked_reasons[0])->toContain('Overdue fee')
        ->and($ticketB->isBlocked())->toBeTrue()
        ->and($ticketB->blocked_reasons[0])->toContain('attendance')
        ->and($ticketC->isIssued())->toBeTrue();

    // Blocked ticket cannot be downloaded or publicly verified
    $studentA->user->forceFill(['status' => UserStatus::Active])->save();
    $studentC->user->forceFill(['status' => UserStatus::Active])->save();
    $this->actingAs($studentA->user)->get(route('exams.hall-tickets.download', $ticketA))->assertForbidden();
    $this->get(VerificationToken::url(VerificationToken::PURPOSE_HALL_TICKET, $ticketA->verification_id))->assertNotFound();

    // Student C can download own issued ticket, NOT Student A's; public verify works for C
    $this->flushSession();
    $this->actingAs($studentC->user)->get(route('exams.hall-tickets.download', $ticketC))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($tickets->content($ticketC))->toStartWith('%PDF');

    $this->get(VerificationToken::url(VerificationToken::PURPOSE_HALL_TICKET, $ticketC->verification_id))
        ->assertOk()->assertSee($ticketC->ticket_no)->assertSee($studentC->enrollment_no);
    $this->get('/verify/hall-ticket/invalid-token')->assertNotFound();

    // Another student cannot download C's ticket
    $this->flushSession();
    $this->actingAs($studentA->user)->get(route('exams.hall-tickets.download', $ticketC))->assertForbidden();

    // Override needs a reason, HOD gets 403, Admin succeeds + audit log
    expect(fn () => $tickets->override($ticketA, 'no', $this->admin))->toThrow(ExamException::class, 'reason');
    Livewire::actingAs($this->hod)->test(ExamShow::class, ['exam' => $exam])->call('startOverride', $ticketA->id)->assertForbidden();

    $tickets->override($ticketA, 'Parent promised payment by Friday', $this->admin);
    expect($ticketA->fresh()->isIssued())->toBeTrue()
        ->and(Activity::query()->where('subject_type', HallTicket::class)->where('subject_id', $ticketA->id)->where('event', 'hall_ticket_override')->exists())->toBeTrue();

    // When setting exams.block_hall_ticket_if_defaulter is false, defaulter is NOT blocked
    Setting::query()->updateOrCreate(['key' => 'exams.block_hall_ticket_if_defaulter'], ['value' => false, 'group' => 'exams']);
    app(SettingsService::class)->flush();
    $studentD = Student::factory()->create(['division_id' => $this->setup->division->id, 'enrollment_no' => 'EX004']);
    StudentEnrollment::query()->create([
        'student_id' => $studentD->id,
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'division_id' => $this->setup->division->id,
        'status' => EnrollmentStatus::Active,
    ]);
    $invD = app(GenerateInvoicesAction::class)->forStudent($studentD, $structure);
    $invD->installments()->update(['status' => FeeStatus::Overdue->value]);

    $tickets->generate($exam);
    $ticketD = HallTicket::query()->where('exam_id', $exam->id)->where('student_id', $studentD->id)->firstOrFail();
    expect($ticketD->isIssued())->toBeTrue()->and($ticketD->blocked_reasons)->toBeNull();
});
