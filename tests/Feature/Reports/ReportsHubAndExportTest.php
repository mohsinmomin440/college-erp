<?php

declare(strict_types=1);

use App\Enums\AdmissionStatus;
use App\Enums\AttendanceStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\FeeStatus;
use App\Enums\ReportCategory;
use App\Enums\RoleName;
use App\Enums\StudentCategory;
use App\Exceptions\Domain\ReportException;
use App\Jobs\ExportReportJob;
use App\Livewire\Reports\ReportShow;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\CgpaSnapshot;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Exam;
use App\Models\Period;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\ReportReadyNotification;
use App\Reports\Contracts\Report;
use App\Reports\ReportRegistry;
use App\Services\Admissions\AdmissionReportService;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Exams\ResultReportService;
use App\Services\Reports\ReportExportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
});

it('enforces role visibility and export permissions across Reports Hub', function () {
    $admin = userWithRole(RoleName::Admin);
    $hod = hodOf(Department::factory()->create());
    $accountant = userWithRole(RoleName::Accountant);
    $faculty = facultyIn();
    $student = Student::factory()->create();

    $registry = app(ReportRegistry::class);

    expect(count($registry->forUser($admin)))->toBe(15)
        ->and(count($registry->forUser($hod)))->toBe(8)
        ->and(count($registry->forUser($accountant)))->toBe(5)
        ->and(count($registry->forUser($faculty)))->toBe(2)
        ->and($registry->forUser($student->user))->toBe([]);

    $this->actingAs($admin)->get(route('reports.index'))->assertOk();
    $this->actingAs($hod)->get(route('reports.show', 'attendance.shortages'))->assertOk();
    $this->actingAs($hod)->get(route('reports.show', 'fees.collection'))->assertForbidden();
    $this->actingAs($hod)->get(route('reports.show', 'admissions.funnel'))->assertForbidden();

    $this->actingAs($accountant)->get(route('reports.show', 'fees.defaulters'))->assertOk();
    $this->actingAs($accountant)->get(route('reports.show', 'attendance.shortages'))->assertForbidden();
    $this->actingAs($accountant)->get(route('reports.show', 'exams.rank-list'))->assertForbidden();
    $this->actingAs($accountant)->get(route('reports.at-risk'))->assertForbidden();

    $this->actingAs($faculty)->get(route('reports.show', 'attendance.subject-wise'))->assertOk();
    $this->actingAs($faculty)->get(route('reports.show', 'attendance.compliance'))->assertForbidden();
    Livewire::actingAs($faculty)->test(ReportShow::class, ['key' => 'attendance.subject-wise'])
        ->assertDontSee('Export Excel')
        ->call('export', 'xlsx')
        ->assertForbidden();

    $this->actingAs($student->user)->get(route('reports.index'))->assertForbidden();

    // Legacy report pages carry links pointing cleanly into the Hub
    $this->actingAs($admin)->get(route('attendance.reports'))->assertOk()->assertSee('Subject-wise summary');
    $this->actingAs($admin)->get(route('fees.reports'))->assertOk()->assertSee('Reports Hub');
    $this->actingAs($admin)->get(route('results.reports'))->assertOk()->assertSee('CGPA distribution');
});

it('matches raw SQL for attendance subject/month, CGPA distribution, and admissions funnel/category reports', function () {
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $dept = Department::factory()->create(['code' => 'CS']);
    $bca = Course::factory()->withSemesters()->create(['department_id' => $dept->id, 'code' => 'BCA']);
    $bcom = Course::factory()->withSemesters()->create(['department_id' => $dept->id, 'code' => 'BCOM']);
    $sem1 = $bca->semesters()->where('number', 1)->firstOrFail();
    $sem2 = $bca->semesters()->where('number', 2)->firstOrFail();
    $div = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'academic_year_id' => $year->id, 'name' => 'A']);

    $faculty = facultyIn($dept);
    $subject = Subject::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'code' => 'CS101']);
    $alloc = SubjectAllocation::factory()->create(['academic_year_id' => $year->id, 'subject_id' => $subject->id, 'division_id' => $div->id, 'faculty_id' => $faculty->faculty->id]);
    $period = Period::factory()->create();

    $s1 = Student::factory()->create(['course_id' => $bca->id, 'current_semester_id' => $sem1->id, 'division_id' => $div->id, 'academic_year_id' => $year->id]);
    $s2 = Student::factory()->create(['course_id' => $bca->id, 'current_semester_id' => $sem1->id, 'division_id' => $div->id, 'academic_year_id' => $year->id]);

    // Submitted sessions across July & August + 1 unsubmitted QR draft session (must be excluded)
    $julSession = AttendanceSession::query()->create(['subject_allocation_id' => $alloc->id, 'division_id' => $div->id, 'period_id' => $period->id, 'date' => '2026-07-10', 'marked_by' => $faculty->faculty->id]);
    $julSession->forceFill(['submitted_at' => now()])->save();
    AttendanceRecord::query()->create(['session_id' => $julSession->id, 'student_id' => $s1->id, 'status' => AttendanceStatus::Present]);
    AttendanceRecord::query()->create(['session_id' => $julSession->id, 'student_id' => $s2->id, 'status' => AttendanceStatus::Absent]);

    $augSession = AttendanceSession::query()->create(['subject_allocation_id' => $alloc->id, 'division_id' => $div->id, 'period_id' => $period->id, 'date' => '2026-08-05', 'marked_by' => $faculty->faculty->id]);
    $augSession->forceFill(['submitted_at' => now()])->save();
    AttendanceRecord::query()->create(['session_id' => $augSession->id, 'student_id' => $s1->id, 'status' => AttendanceStatus::Present]);
    AttendanceRecord::query()->create(['session_id' => $augSession->id, 'student_id' => $s2->id, 'status' => AttendanceStatus::Present]);

    $draftSession = AttendanceSession::query()->create(['subject_allocation_id' => $alloc->id, 'division_id' => $div->id, 'period_id' => $period->id, 'date' => '2026-08-06', 'marked_by' => $faculty->faculty->id]);
    AttendanceRecord::query()->create(['session_id' => $draftSession->id, 'student_id' => $s1->id, 'status' => AttendanceStatus::Absent]);

    $attService = app(AttendanceReportService::class);
    $subjectWise = $attService->subjectWise($year->id);
    $monthWise = $attService->monthWise($year->id);

    $rawTotalMarks = (int) DB::table('attendance_records as r')
        ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
        ->whereNotNull('s.submitted_at')
        ->count();
    $rawPresentMarks = (int) DB::table('attendance_records as r')
        ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
        ->whereNotNull('s.submitted_at')
        ->where('r.status', 'present')
        ->count();

    expect($subjectWise)->toHaveCount(1)
        ->and($subjectWise[0]['sessions_held'])->toBe(2)
        ->and($subjectWise[0]['total_marks'])->toBe($rawTotalMarks)
        ->and($subjectWise[0]['attended'])->toBe($rawPresentMarks)
        ->and($subjectWise[0]['percent'])->toBe(round($rawPresentMarks / $rawTotalMarks * 100, 2))
        ->and(collect($monthWise)->pluck('month_key')->all())->toBe(['2026-07', '2026-08'])
        ->and($monthWise[0]['percent'])->toBe(50.0)
        ->and($monthWise[1]['percent'])->toBe(100.0);

    // CGPA distribution counts each student once using latest published snapshot; excludes draft exams
    $exam1 = Exam::factory()->create(['academic_year_id' => $year->id, 'semester_id' => $sem1->id, 'type' => ExamType::External, 'status' => ExamStatus::Published]);
    $exam2 = Exam::factory()->create(['academic_year_id' => $year->id, 'semester_id' => $sem2->id, 'type' => ExamType::External, 'status' => ExamStatus::Published]);
    $draftExam = Exam::factory()->create(['academic_year_id' => $year->id, 'semester_id' => $sem2->id, 'type' => ExamType::External, 'status' => ExamStatus::MarksEntry]);

    CgpaSnapshot::query()->create(['student_id' => $s1->id, 'semester_id' => $sem1->id, 'exam_id' => $exam1->id, 'cgpa' => '6.50', 'total_credits' => 20, 'earned_credits' => 20]);
    CgpaSnapshot::query()->create(['student_id' => $s1->id, 'semester_id' => $sem2->id, 'exam_id' => $exam2->id, 'cgpa' => '9.20', 'total_credits' => 40, 'earned_credits' => 40]);
    CgpaSnapshot::query()->create(['student_id' => $s2->id, 'semester_id' => $sem1->id, 'exam_id' => $exam1->id, 'cgpa' => '7.50', 'total_credits' => 20, 'earned_credits' => 20]);
    // Unpublished snapshot must not enter distribution
    $s3 = Student::factory()->create(['course_id' => $bca->id, 'current_semester_id' => $sem2->id, 'division_id' => $div->id, 'academic_year_id' => $year->id]);
    CgpaSnapshot::query()->create(['student_id' => $s3->id, 'semester_id' => $sem2->id, 'exam_id' => $draftExam->id, 'cgpa' => '5.00', 'total_credits' => 20, 'earned_credits' => 20]);

    $dist = app(ResultReportService::class)->cgpaDistribution($year->id, $bca->id);
    $bucketsByKey = collect($dist['buckets'])->keyBy('band');

    expect($dist['total'])->toBe(2)
        ->and($dist['average_cgpa'])->toBe('8.35')
        ->and($bucketsByKey->get('9.00-10.00')['count'])->toBe(1)
        ->and($bucketsByKey->get('7.00-7.99')['count'])->toBe(1)
        ->and($bucketsByKey->get('6.00-6.99')['count'])->toBe(0);

    // Admissions funnel & category counts match raw DB
    Admission::factory()->count(2)->create(['academic_year_id' => $year->id, 'course_id' => $bca->id, 'status' => AdmissionStatus::Approved, 'category' => StudentCategory::Obc]);
    Admission::factory()->create(['academic_year_id' => $year->id, 'course_id' => $bca->id, 'status' => AdmissionStatus::Submitted, 'category' => StudentCategory::General]);
    Admission::factory()->create(['academic_year_id' => $year->id, 'course_id' => $bcom->id, 'status' => AdmissionStatus::Rejected, 'category' => StudentCategory::Sc]);

    $adm = app(AdmissionReportService::class);
    $funnel = $adm->funnel($year->id);
    $bcaRow = collect($funnel['rows'])->firstWhere('course_id', $bca->id);
    $rawApprovedBca = DB::table('admissions')->where('academic_year_id', $year->id)->where('course_id', $bca->id)->where('status', 'approved')->count();

    expect($bcaRow['total'])->toBe(3)
        ->and($bcaRow['approved'])->toBe($rawApprovedBca)
        ->and($bcaRow['conversion_percent'])->toBe(66.7)
        ->and($funnel['totals']['total'])->toBe(4);

    $catApprovedOnly = $adm->categoryWise($year->id, null, approvedOnly: true);
    $bcaCat = collect($catApprovedOnly['rows'])->firstWhere('course_id', $bca->id);
    expect($bcaCat['obc'])->toBe(2)
        ->and($bcaCat['general'])->toBe(0);
});

it('exports valid readable Excel & %PDF files, queues >2000 rows, enforces ownership, and prunes after 7 days', function () {
    // 1. Setup fee defaulters + verified %PDF + readable XLSX via Excel::toArray
    $setup = feeSetup(1);
    $firstInst = $setup->invoice->installments()->orderBy('sequence')->firstOrFail();
    $firstInst->forceFill(['due_date' => today()->subDays(12)->toDateString(), 'status' => FeeStatus::Overdue])->save();
    $setup->invoice->forceFill(['status' => FeeStatus::Overdue])->save();

    $admin = $setup->admin;
    $otherAdmin = userWithRole(RoleName::Admin);

    $registry = app(ReportRegistry::class);
    $exports = app(ReportExportService::class);

    $defaultersReport = $registry->findOrFail('fees.defaulters');
    $built = $defaultersReport->build([], $admin);
    expect($built['rows'])->toHaveCount(1);

    // Sync Excel file is genuinely readable by PhpSpreadsheet
    $download = $exports->downloadSync($defaultersReport, $built['headings'], $built['rows'], 'xlsx', $admin, $built['summary'] ?? []);
    $sheets = Excel::toArray(new class implements Import {}, $download->getFile()->getPathname());
    expect($sheets[0][0])->toBe($built['headings'])
        ->and($sheets[0][1][0])->toBe($setup->student->enrollment_no);

    // Sync PDF begins cleanly with %PDF
    $pdfBytes = $exports->pdfBytesSync($defaultersReport, $built['headings'], $built['rows'], $admin, $built['summary'] ?? []);
    expect(substr($pdfBytes, 0, 4))->toBe('%PDF');

    // Sync > 5,000 rows PDF check rejects cleanly
    $tooManyForPdf = array_fill(0, 5001, ['A', 'B', 'C']);
    expect(fn () => $exports->pdfBytesSync($defaultersReport, ['H1', 'H2', 'H3'], $tooManyForPdf, $admin))
        ->toThrow(ReportException::class);

    // 2. Queued export for > 2,000 rows dispatches ExportReportJob & stores file + notification
    $bigReport = new class implements Report
    {
        public function key(): string
        {
            return 'test.bulk';
        }

        public function title(): string
        {
            return 'Bulk Test Report';
        }

        public function description(): string
        {
            return 'Synthetic 2050-row report.';
        }

        public function category(): ReportCategory
        {
            return ReportCategory::Analytics;
        }

        public function legacyRoute(): ?string
        {
            return null;
        }

        public function allowedFor(User $user): bool
        {
            return $user->can('reports.view');
        }

        public function filterSchema(User $actor): array
        {
            return [];
        }

        public function build(array $filters, User $actor): array
        {
            $rows = [];

            for ($i = 1; $i <= 2050; $i++) {
                $rows[] = [$i, 'Student '.$i];
            }

            return ['headings' => ['Seq', 'Name'], 'rows' => $rows];
        }
    };

    $customRegistry = new class($bigReport) extends stdClass {};
    unset($customRegistry);

    expect($exports->shouldQueue(2000))->toBeFalse()
        ->and($exports->shouldQueue(2001))->toBeTrue();

    Queue::fake();
    $exports->queueExport($bigReport, [], 'xlsx', $admin);
    Queue::assertPushed(ExportReportJob::class, fn (ExportReportJob $job): bool => $job->reportKey === 'test.bulk' && $job->userId === $admin->id);

    // Run queued export builder directly to verify file bytes & ReportReadyNotification & ownership
    $upload = $exports->generateQueuedExport($bigReport, [], 'xlsx', $admin);
    Storage::disk('local')->assertExists($upload->path);

    $xlsxPath = Storage::disk('local')->path($upload->path);
    $parsedLarge = Excel::toArray(new class implements Import {}, $xlsxPath);
    expect(count($parsedLarge[0]))->toBe(2051); // 1 header + 2050 rows

    expect($admin->fresh()->notifications()->where('type', ReportReadyNotification::class)->count())->toBe(1);

    // Ownership: creator downloads 200; other Admin gets 403
    $this->actingAs($admin)->get(route('reports.exports.download', $upload))->assertOk();
    $this->actingAs($otherAdmin)->get(route('reports.exports.download', $upload))->assertForbidden();

    // 3. exports:prune removes files older than 7 days and keeps recent ones
    $oldUpload = Upload::query()->create([
        'disk' => 'local',
        'path' => 'exports/'.$admin->id.'/old.xlsx',
        'original_name' => 'old.xlsx',
        'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'size' => 10,
        'uploaded_by' => $admin->id,
    ]);
    Upload::query()->whereKey($oldUpload->id)->update(['created_at' => now()->subDays(8)]);
    Storage::disk('local')->put($oldUpload->path, 'old');

    $this->artisan('exports:prune')->assertExitCode(0);

    Storage::disk('local')->assertMissing($oldUpload->path);
    expect(Upload::query()->find($oldUpload->id))->toBeNull();
    Storage::disk('local')->assertExists($upload->path);
    expect(Upload::query()->find($upload->id))->not->toBeNull();
});
