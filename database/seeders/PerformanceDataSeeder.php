<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Enums\AudienceType;
use App\Enums\EmploymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\FeeStatus;
use App\Enums\Gender;
use App\Enums\MarkStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptType;
use App\Enums\ResultStatus;
use App\Enums\RoleName;
use App\Enums\SessionStatus;
use App\Enums\StudentCategory;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserStatus;
use App\Enums\Weekday;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Faculty;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\MarkSheet;
use App\Models\Notice;
use App\Models\Period;
use App\Models\Semester;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Non-production benchmark / stress seeder (Phase 7C):
 * creates 500+ students, 6 weeks of submitted attendance, fee invoices/installments/payments,
 * and one published exam with marks & results using fast chunked inserts.
 */
final class PerformanceDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || Student::query()->where('enrollment_no', 'like', 'PERF-%')->exists()) {
            return;
        }

        $this->seedDataset(520);
    }

    /**
     * @return array{
     *     year: AcademicYear,
     *     departments: list<Department>,
     *     courses: list<Course>,
     *     divisions: list<Division>,
     *     admin: User,
     *     hod: User,
     *     faculty: User,
     *     accountant: User,
     *     sampleStudent: Student,
     *     exam: Exam,
     * }
     */
    public function seedDataset(int $studentCount = 520, int $weeks = 6, string $prefix = 'PERF'): array
    {
        $studentCount = max(4, $studentCount);

        if (! Role::query()->where('name', RoleName::Student->value)->exists()) {
            app()->call([app(RolePermissionSeeder::class), 'run']);
        }

        if (! DB::table('grade_scales')->exists()) {
            app()->call([app(GradeScaleSeeder::class), 'run']);
        }

        if (! FeeHead::query()->exists()) {
            app()->call([app(FeeHeadSeeder::class), 'run']);
        }

        if (! Period::query()->where('is_break', false)->exists()) {
            app()->call([app(PeriodSeeder::class), 'run']);
        }

        $year = AcademicYear::current();

        if ($year === null) {
            $year = AcademicYear::query()->firstOrCreate(
                ['name' => '2026-27'],
                ['start_date' => '2026-06-01', 'end_date' => '2027-05-31', 'is_active' => true],
            );
            $year->forceFill(['is_current' => true])->save();
        }

        $deptCs = Department::query()->firstOrCreate(['code' => "{$prefix}-CS"], ['name' => "{$prefix} Computer Science", 'is_active' => true]);
        $deptCom = Department::query()->firstOrCreate(['code' => "{$prefix}-COM"], ['name' => "{$prefix} Commerce", 'is_active' => true]);

        $bca = Course::query()->create([
            'department_id' => $deptCs->id,
            'code' => "{$prefix}-BCA",
            'name' => "{$prefix} BCA",
            'duration_years' => 3,
            'total_semesters' => 6,
            'is_active' => true,
        ]);
        $bcom = Course::query()->create([
            'department_id' => $deptCom->id,
            'code' => "{$prefix}-BCOM",
            'name' => "{$prefix} BCom",
            'duration_years' => 3,
            'total_semesters' => 6,
            'is_active' => true,
        ]);

        $bcaSem1 = Semester::query()->create(['course_id' => $bca->id, 'number' => 1, 'name' => 'Semester 1', 'is_active' => true]);
        $bcomSem1 = Semester::query()->create(['course_id' => $bcom->id, 'number' => 1, 'name' => 'Semester 1', 'is_active' => true]);

        $perDivCapacity = max(100, (int) ceil($studentCount / 2));

        $divBcaA = Division::query()->create(['course_id' => $bca->id, 'semester_id' => $bcaSem1->id, 'academic_year_id' => $year->id, 'name' => 'A', 'capacity' => $perDivCapacity, 'is_active' => true]);
        $divBcaB = Division::query()->create(['course_id' => $bca->id, 'semester_id' => $bcaSem1->id, 'academic_year_id' => $year->id, 'name' => 'B', 'capacity' => $perDivCapacity, 'is_active' => true]);
        $divBcomA = Division::query()->create(['course_id' => $bcom->id, 'semester_id' => $bcomSem1->id, 'academic_year_id' => $year->id, 'name' => 'A', 'capacity' => $perDivCapacity, 'is_active' => true]);
        $divBcomB = Division::query()->create(['course_id' => $bcom->id, 'semester_id' => $bcomSem1->id, 'academic_year_id' => $year->id, 'name' => 'B', 'capacity' => $perDivCapacity, 'is_active' => true]);
        $divisions = [$divBcaA, $divBcaB, $divBcomA, $divBcomB];

        $passwordHash = Hash::make('Password@123');
        $now = now()->toDateTimeString();

        $admin = $this->createStaffUser("{$prefix}-admin", RoleName::Admin, $passwordHash);
        $accountant = $this->createStaffUser("{$prefix}-accountant", RoleName::Accountant, $passwordHash);

        $hodUser = $this->createFacultyUser("{$prefix}-hod", $deptCs->id, RoleName::Hod, $passwordHash);
        $deptCs->forceFill(['hod_faculty_id' => $hodUser->faculty?->id])->save();

        $facUsers = [
            $hodUser,
            $this->createFacultyUser("{$prefix}-fac1", $deptCs->id, RoleName::Faculty, $passwordHash),
            $this->createFacultyUser("{$prefix}-fac2", $deptCom->id, RoleName::Faculty, $passwordHash),
            $this->createFacultyUser("{$prefix}-fac3", $deptCom->id, RoleName::Faculty, $passwordHash),
        ];
        $mainFaculty = $facUsers[1];

        $bcaSubjects = $this->createSubjects($bca->id, $bcaSem1->id, "{$prefix}CS");
        $bcomSubjects = $this->createSubjects($bcom->id, $bcomSem1->id, "{$prefix}CM");

        $periods = Period::query()->where('is_break', false)->orderBy('start_time')->limit(3)->get()->values();

        /** @var array<int, list<SubjectAllocation>> $allocationsByDiv */
        $allocationsByDiv = [];

        foreach ($divisions as $dIdx => $div) {
            $subjects = $dIdx < 2 ? $bcaSubjects : $bcomSubjects;
            $fac = $facUsers[$dIdx];
            $allocationsByDiv[$div->id] = [];

            foreach ($subjects as $sIdx => $subject) {
                $alloc = SubjectAllocation::query()->create([
                    'academic_year_id' => $year->id,
                    'subject_id' => $subject->id,
                    'division_id' => $div->id,
                    'faculty_id' => $fac->faculty?->id,
                ]);
                $allocationsByDiv[$div->id][] = $alloc;

                $period = $periods[$sIdx % $periods->count()];
                foreach ([Weekday::Monday, Weekday::Tuesday, Weekday::Wednesday, Weekday::Thursday, Weekday::Friday] as $day) {
                    TimetableEntry::query()->create([
                        'academic_year_id' => $year->id,
                        'semester_id' => $div->semester_id,
                        'division_id' => $div->id,
                        'subject_allocation_id' => $alloc->id,
                        'faculty_id' => $fac->faculty?->id,
                        'period_id' => $period->id,
                        'day_of_week' => $day,
                        'effective_from' => $year->start_date->toDateString(),
                    ]);
                }
            }
        }

        // Bulk insert Student Users -> model_has_roles -> Students -> StudentEnrollments.
        $studentRoleId = (int) Role::query()->where('name', RoleName::Student->value)->value('id');
        $userRows = [];

        for ($i = 1; $i <= $studentCount; $i++) {
            $code = str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $userRows[] = [
                'name' => "Perf Student {$code}",
                'email' => strtolower("{$prefix}-stu-{$code}@perf.test"),
                'login_id' => "{$prefix}-U{$code}",
                'password' => $passwordHash,
                'status' => UserStatus::Active->value,
                'must_change_password' => 0,
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($userRows, 250) as $chunk) {
            DB::table('users')->insert($chunk);
        }

        $userIds = DB::table('users')
            ->where('login_id', 'like', "{$prefix}-U%")
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        $roleRows = [];
        $studentRows = [];

        foreach ($userIds as $idx => $userId) {
            $i = $idx + 1;
            $code = str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $div = $divisions[$idx % count($divisions)];
            $status = $i % 25 === 0 ? StudentStatus::Detained->value : StudentStatus::Active->value;

            $roleRows[] = [
                'role_id' => $studentRoleId,
                'model_type' => User::class,
                'model_id' => $userId,
            ];

            $studentRows[] = [
                'user_id' => $userId,
                'enrollment_no' => "{$prefix}-{$code}",
                'course_id' => $div->course_id,
                'current_semester_id' => $div->semester_id,
                'division_id' => $div->id,
                'academic_year_id' => $year->id,
                'phone' => '98'.str_pad((string) (10000000 + $i), 8, '0', STR_PAD_LEFT),
                'dob' => '2007-05-15',
                'gender' => ($i % 2 === 0 ? Gender::Female : Gender::Male)->value,
                'category' => StudentCategory::General->value,
                'address_line' => "{$i} Campus Road",
                'city' => 'Surat',
                'state' => 'Gujarat',
                'pincode' => '395001',
                'status' => $status,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($roleRows, 500) as $chunk) {
            DB::table('model_has_roles')->insert($chunk);
        }

        foreach (array_chunk($studentRows, 250) as $chunk) {
            DB::table('students')->insert($chunk);
        }

        $students = Student::query()
            ->where('enrollment_no', 'like', "{$prefix}-%")
            ->orderBy('id')
            ->get(['id', 'user_id', 'enrollment_no', 'course_id', 'current_semester_id', 'division_id', 'status'])
            ->values();

        $enrollmentRows = [];
        /** @var array<int, list<int>> $studentIdsByDiv */
        $studentIdsByDiv = [];

        foreach ($students as $student) {
            $studentIdsByDiv[(int) $student->division_id][] = $student->id;
            $enrollmentRows[] = [
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'semester_id' => $student->current_semester_id,
                'division_id' => (int) $student->division_id,
                'status' => $student->status === StudentStatus::Detained ? EnrollmentStatus::Detained->value : EnrollmentStatus::Active->value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($enrollmentRows, 500) as $chunk) {
            DB::table('student_enrollments')->insert($chunk);
        }

        // 6 weeks of attendance sessions + records across all divisions.
        $this->seedAttendance($divisions, $allocationsByDiv, $periods, $studentIdsByDiv, $weeks, $now);

        // Fee structures, invoices, installments, payments, receipts.
        $this->seedFees($year, [$bca, $bcom], $students->all(), $accountant->id, $prefix, $now);

        // One published exam for BCA Sem 1 with marks, results, result_subjects, cgpa_snapshots.
        $bcaStudents = $students->filter(fn (Student $s): bool => $s->course_id === $bca->id)->values()->all();
        $exam = $this->seedPublishedExam($year, $bcaSem1, [$divBcaA, $divBcaB], $bcaSubjects, $bcaStudents, $admin->id, $hodUser->id, $mainFaculty->id, $now);

        // Notices + assignments + activity_log rows.
        $this->seedCommunicationAndAudit($divisions, $allocationsByDiv, $bcaStudents, $admin->id, $hodUser->id, $mainFaculty->id, $prefix, $now);

        return [
            'year' => $year,
            'departments' => [$deptCs, $deptCom],
            'courses' => [$bca, $bcom],
            'divisions' => $divisions,
            'admin' => $admin,
            'hod' => $hodUser,
            'faculty' => $mainFaculty,
            'accountant' => $accountant,
            'sampleStudent' => $students->firstOrFail(),
            'exam' => $exam,
        ];
    }

    private function createStaffUser(string $key, RoleName $role, string $passwordHash): User
    {
        $code = strtoupper($key);
        $user = User::query()->create([
            'name' => ucfirst($key),
            'email' => strtolower("{$key}@perf.test"),
            'login_id' => $code,
            'password' => $passwordHash,
            'status' => UserStatus::Active,
            'must_change_password' => false,
        ]);
        $user->assignRole($role->value);
        StaffProfile::query()->create([
            'user_id' => $user->id,
            'employee_code' => $code,
            'designation' => ucfirst($role->value),
            'joining_date' => '2024-06-01',
        ]);

        return $user->fresh() ?? $user;
    }

    private function createFacultyUser(string $key, int $departmentId, RoleName $role, string $passwordHash): User
    {
        $code = strtoupper($key);
        $user = User::query()->create([
            'name' => ucfirst($key),
            'email' => strtolower("{$key}@perf.test"),
            'login_id' => $code,
            'password' => $passwordHash,
            'status' => UserStatus::Active,
            'must_change_password' => false,
        ]);
        $user->assignRole($role === RoleName::Hod ? [RoleName::Faculty->value, RoleName::Hod->value] : [$role->value]);
        Faculty::query()->create([
            'user_id' => $user->id,
            'employee_code' => $code,
            'department_id' => $departmentId,
            'designation' => $role === RoleName::Hod ? 'Head of Department' : 'Assistant Professor',
            'joining_date' => '2023-07-01',
            'status' => EmploymentStatus::Active,
        ]);

        return $user->fresh() ?? $user;
    }

    /** @return list<Subject> */
    private function createSubjects(int $courseId, int $semesterId, string $codePrefix): array
    {
        $subjects = [];

        foreach ([101, 102, 103] as $num) {
            $subjects[] = Subject::query()->create([
                'course_id' => $courseId,
                'semester_id' => $semesterId,
                'code' => "{$codePrefix}-{$num}",
                'name' => "{$codePrefix} Subject {$num}",
                'type' => SubjectType::Theory,
                'credits' => 4,
                'internal_max' => 30,
                'external_max' => 70,
                'internal_pass' => 12,
                'external_pass' => 28,
                'total_pass' => 40,
                'is_active' => true,
            ]);
        }

        return $subjects;
    }

    /**
     * @param  list<Division>  $divisions
     * @param  array<int, list<SubjectAllocation>>  $allocationsByDiv
     * @param  Collection<int, Period>  $periods
     * @param  array<int, list<int>>  $studentIdsByDiv
     */
    private function seedAttendance(
        array $divisions,
        array $allocationsByDiv,
        Collection $periods,
        array $studentIdsByDiv,
        int $weeks,
        string $now,
    ): void {
        $dates = [];
        $cursor = today()->subDays($weeks * 7);

        while ($cursor->lt(today())) {
            if (! $cursor->isSunday()) {
                $dates[] = $cursor->toDateString();
            }
            $cursor = $cursor->copy()->addDay();
        }

        $sessionRows = [];
        $sessionMeta = [];

        foreach ($divisions as $div) {
            $allocs = $allocationsByDiv[$div->id] ?? [];

            foreach ($dates as $dIdx => $dateStr) {
                for ($slot = 0; $slot < min(2, count($allocs), $periods->count()); $slot++) {
                    $alloc = $allocs[($dIdx + $slot) % count($allocs)];
                    $period = $periods[$slot];
                    $sessionRows[] = [
                        'timetable_entry_id' => null,
                        'subject_allocation_id' => $alloc->id,
                        'division_id' => $div->id,
                        'batch_id' => null,
                        'date' => $dateStr,
                        'period_id' => $period->id,
                        'marked_by' => $alloc->faculty_id,
                        'status' => SessionStatus::Locked->value,
                        'submitted_at' => $dateStr.' 10:00:00',
                        'locked_at' => $dateStr.' 23:00:00',
                        'is_extra' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $sessionMeta[] = $div->id;
                }
            }
        }

        $startId = (int) (DB::table('attendance_sessions')->max('id') ?? 0);

        foreach (array_chunk($sessionRows, 250) as $chunk) {
            DB::table('attendance_sessions')->insert($chunk);
        }

        $insertedIds = DB::table('attendance_sessions')
            ->where('id', '>', $startId)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        $recordRows = [];

        foreach ($insertedIds as $idx => $sessionId) {
            $divId = $sessionMeta[$idx];
            $divStudents = $studentIdsByDiv[$divId] ?? [];

            foreach ($divStudents as $sPos => $studentId) {
                // Every 5th student has ~50% attendance (shortage band); others ~90%.
                $isLow = ($sPos % 5 === 0);
                $absent = $isLow ? (($idx + $sPos) % 2 === 0) : (($idx + $sPos) % 10 === 0);
                $status = $absent ? AttendanceStatus::Absent->value : AttendanceStatus::Present->value;

                $recordRows[] = [
                    'session_id' => $sessionId,
                    'student_id' => $studentId,
                    'status' => $status,
                    'via_qr' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($recordRows) >= 1500) {
                    DB::table('attendance_records')->insert($recordRows);
                    $recordRows = [];
                }
            }
        }

        if ($recordRows !== []) {
            DB::table('attendance_records')->insert($recordRows);
        }
    }

    /**
     * @param  list<Course>  $courses
     * @param  list<Student>  $students
     */
    private function seedFees(AcademicYear $year, array $courses, array $students, int $accountantId, string $prefix, string $now): void
    {
        $tuitionId = (int) FeeHead::query()->where('name', 'Tuition')->value('id');
        /** @var array<int, int> $structureByCourse */
        $structureByCourse = [];

        foreach ($courses as $course) {
            $structure = FeeStructure::query()->create([
                'academic_year_id' => $year->id,
                'course_id' => $course->id,
                'semester_id' => null,
                'category' => null,
                'name' => "{$course->code} Fees",
                'fine_per_day_paise' => 1000,
                'grace_days' => 3,
                'max_fine_paise' => 500000,
                'is_active' => true,
            ]);
            $structure->items()->create(['fee_head_id' => $tuitionId, 'amount_paise' => 2500000]);
            $structure->installments()->createMany([
                ['sequence' => 1, 'due_date' => '2026-07-01', 'percent_bp' => 5000],
                ['sequence' => 2, 'due_date' => '2027-01-01', 'percent_bp' => 5000],
            ]);
            $structureByCourse[$course->id] = $structure->id;
        }

        $feeRows = [];

        foreach ($students as $idx => $student) {
            $bucket = $idx % 4; // 0,1 = paid, 2 = overdue, 3 = partial
            $paid = match ($bucket) {
                0, 1 => 2500000,
                3 => 1250000,
                default => 0,
            };
            $status = match ($bucket) {
                0, 1 => FeeStatus::Paid->value,
                2 => FeeStatus::Overdue->value,
                default => FeeStatus::Partial->value,
            };

            $feeRows[] = [
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'fee_structure_id' => $structureByCourse[$student->course_id],
                'invoice_no' => "{$prefix}-INV-".str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                'gross_paise' => 2500000,
                'concession_paise' => 0,
                'net_paise' => 2500000,
                'paid_paise' => $paid,
                'status' => $status,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($feeRows, 250) as $chunk) {
            DB::table('student_fees')->insert($chunk);
        }

        $invoices = DB::table('student_fees')
            ->where('invoice_no', 'like', "{$prefix}-INV-%")
            ->orderBy('id')
            ->get(['id', 'student_id', 'paid_paise', 'status']);

        $feeItems = [];
        $installments = [];
        $payments = [];
        $pastDue = today()->subDays(45)->toDateString();
        $futureDue = today()->addDays(45)->toDateString();

        foreach ($invoices as $idx => $inv) {
            $feeItems[] = [
                'student_fee_id' => $inv->id,
                'fee_head_id' => $tuitionId,
                'amount_paise' => 2500000,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $paid = (int) $inv->paid_paise;
            $firstPaid = min(1250000, $paid);
            $secondPaid = max(0, $paid - 1250000);
            $isOverdue = $inv->status === FeeStatus::Overdue->value;

            $installments[] = [
                'student_fee_id' => $inv->id,
                'sequence' => 1,
                'due_date' => $pastDue,
                'amount_paise' => 1250000,
                'paid_paise' => $firstPaid,
                'fine_paise' => $isOverdue ? 25000 : 0,
                'fine_paid_paise' => 0,
                'status' => $firstPaid >= 1250000 ? FeeStatus::Paid->value : ($isOverdue ? FeeStatus::Overdue->value : FeeStatus::Pending->value),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $installments[] = [
                'student_fee_id' => $inv->id,
                'sequence' => 2,
                'due_date' => $futureDue,
                'amount_paise' => 1250000,
                'paid_paise' => $secondPaid,
                'fine_paise' => 0,
                'fine_paid_paise' => 0,
                'status' => $secondPaid >= 1250000 ? FeeStatus::Paid->value : FeeStatus::Pending->value,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($paid > 0) {
                $payments[] = [
                    'student_fee_id' => $inv->id,
                    'student_id' => $inv->student_id,
                    'mode' => ($idx % 2 === 0 ? PaymentMode::Cash : PaymentMode::Upi)->value,
                    'amount_paise' => $paid,
                    'refunded_paise' => 0,
                    'status' => PaymentStatus::Captured->value,
                    'reference_no' => "{$prefix}-PAY-".str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                    'collected_by' => $accountantId,
                    'paid_at' => now()->subDays($idx % 30)->toDateTimeString(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($feeItems, 500) as $chunk) {
            DB::table('student_fee_items')->insert($chunk);
        }

        foreach (array_chunk($installments, 500) as $chunk) {
            DB::table('fee_installments')->insert($chunk);
        }

        $paymentStartId = (int) (DB::table('payments')->max('id') ?? 0);

        foreach (array_chunk($payments, 250) as $chunk) {
            DB::table('payments')->insert($chunk);
        }

        $insertedPayments = DB::table('payments')
            ->where('id', '>', $paymentStartId)
            ->orderBy('id')
            ->get(['id', 'amount_paise', 'paid_at']);

        $receiptRows = [];

        foreach ($insertedPayments as $idx => $p) {
            $receiptRows[] = [
                'receipt_no' => "{$prefix}-REC-".str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                'type' => ReceiptType::Payment->value,
                'payment_id' => $p->id,
                'amount_paise' => $p->amount_paise,
                'issued_at' => $p->paid_at ?? $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($receiptRows, 250) as $chunk) {
            DB::table('receipts')->insert($chunk);
        }
    }

    /**
     * @param  list<Division>  $divisions
     * @param  list<Subject>  $subjects
     * @param  list<Student>  $students
     */
    private function seedPublishedExam(
        AcademicYear $year,
        Semester $semester,
        array $divisions,
        array $subjects,
        array $students,
        int $adminId,
        int $hodId,
        int $facultyId,
        string $now,
    ): Exam {
        $exam = Exam::query()->create([
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'name' => 'Perf Semester 1 External',
            'type' => ExamType::External,
            'start_date' => today()->subDays(20),
            'end_date' => today()->subDays(12),
            'status' => ExamStatus::Published,
            'created_by' => $adminId,
        ]);

        /** @var array<string, int> $sheetMap */
        $sheetMap = [];

        foreach ($subjects as $sIdx => $subject) {
            ExamSchedule::query()->create([
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'date' => today()->subDays(20 - $sIdx),
                'start_time' => '10:00:00',
                'end_time' => '13:00:00',
                'max_marks' => 100,
            ]);

            foreach ($divisions as $div) {
                $sheet = MarkSheet::query()->create([
                    'exam_id' => $exam->id,
                    'subject_id' => $subject->id,
                    'division_id' => $div->id,
                    'status' => MarkStatus::Verified,
                    'submitted_by' => $facultyId,
                    'submitted_at' => $now,
                    'verified_by' => $hodId,
                    'verified_at' => $now,
                ]);
                $sheetMap["{$subject->id}:{$div->id}"] = $sheet->id;
            }
        }

        $markRows = [];
        $resultRows = [];
        $snapshotRows = [];
        $publishedAt = now()->subDays(2)->toDateTimeString();

        foreach ($students as $idx => $student) {
            $failFirst = $idx % 10 === 0;
            $baseScore = 58 + ($idx % 36); // 58..93
            $totalMarks = 0;

            foreach ($subjects as $sIdx => $subject) {
                $int = 22 + ($idx % 7);
                $ext = ($failFirst && $sIdx === 0) ? 18 : max(28, min(68, $baseScore - $int));
                $total = $int + $ext;
                $totalMarks += $total;

                $markRows[] = [
                    'mark_sheet_id' => $sheetMap["{$subject->id}:{$student->division_id}"],
                    'exam_id' => $exam->id,
                    'subject_id' => $subject->id,
                    'student_id' => $student->id,
                    'internal_marks' => $int,
                    'external_marks' => $ext,
                    'is_absent' => 0,
                    'status' => MarkStatus::Verified->value,
                    'entered_by' => $facultyId,
                    'verified_by' => $hodId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $maxMarks = count($subjects) * 100;
            $percent = round(($totalMarks / $maxMarks) * 100, 2);
            $sgpa = $failFirst ? '0.00' : number_format(min(10.0, max(4.0, $percent / 10)), 2, '.', '');

            $resultRows[] = [
                'student_id' => $student->id,
                'exam_id' => $exam->id,
                'semester_id' => $semester->id,
                'total_marks' => number_format($totalMarks, 2, '.', ''),
                'max_marks' => $maxMarks,
                'percentage' => number_format($percent, 2, '.', ''),
                'sgpa' => $sgpa,
                'result_status' => ($failFirst ? ResultStatus::Fail : ResultStatus::Pass)->value,
                'backlog_count' => $failFirst ? 1 : 0,
                'computed_at' => $publishedAt,
                'published_at' => $publishedAt,
                'verification_id' => (string) Str::ulid(),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $snapshotRows[] = [
                'student_id' => $student->id,
                'semester_id' => $semester->id,
                'exam_id' => $exam->id,
                'total_credits' => count($subjects) * 4,
                'earned_credits' => $failFirst ? (count($subjects) - 1) * 4 : count($subjects) * 4,
                'cgpa' => $sgpa,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($markRows, 500) as $chunk) {
            DB::table('marks')->insert($chunk);
        }

        $resultStartId = (int) (DB::table('results')->max('id') ?? 0);

        foreach (array_chunk($resultRows, 250) as $chunk) {
            DB::table('results')->insert($chunk);
        }

        foreach (array_chunk($snapshotRows, 250) as $chunk) {
            DB::table('cgpa_snapshots')->insert($chunk);
        }

        $insertedResults = DB::table('results')
            ->where('id', '>', $resultStartId)
            ->orderBy('id')
            ->get(['id', 'student_id', 'result_status']);

        $resultSubjectRows = [];

        foreach ($insertedResults as $idx => $res) {
            $failFirst = $res->result_status === ResultStatus::Fail->value;
            $baseScore = 58 + ($idx % 36);

            foreach ($subjects as $sIdx => $subject) {
                $int = 22 + ($idx % 7);
                $ext = ($failFirst && $sIdx === 0) ? 18 : max(28, min(68, $baseScore - $int));
                $total = $int + $ext;
                $passed = ! ($failFirst && $sIdx === 0);

                $resultSubjectRows[] = [
                    'result_id' => $res->id,
                    'subject_id' => $subject->id,
                    'internal' => number_format($int, 2, '.', ''),
                    'external' => number_format($ext, 2, '.', ''),
                    'total' => number_format($total, 2, '.', ''),
                    'max_total' => 100,
                    'grade' => $passed ? ($total >= 80 ? 'A+' : 'A') : 'F',
                    'grade_point' => $passed ? '8.00' : '0.00',
                    'credits' => 4,
                    'credits_earned' => $passed ? 4 : 0,
                    'is_pass' => $passed ? 1 : 0,
                    'is_absent' => 0,
                    'attempt_no' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($resultSubjectRows, 500) as $chunk) {
            DB::table('result_subjects')->insert($chunk);
        }

        return $exam;
    }

    /**
     * @param  list<Division>  $divisions
     * @param  array<int, list<SubjectAllocation>>  $allocationsByDiv
     * @param  list<Student>  $bcaStudents
     */
    private function seedCommunicationAndAudit(
        array $divisions,
        array $allocationsByDiv,
        array $bcaStudents,
        int $adminId,
        int $hodId,
        int $facultyId,
        string $prefix,
        string $now,
    ): void {
        for ($n = 1; $n <= 12; $n++) {
            Notice::query()->create([
                'title' => "{$prefix} Notice {$n}",
                'body' => "Benchmark notice content #{$n}.",
                'audience_type' => $n % 3 === 0 ? AudienceType::Division : AudienceType::All,
                'audience_ids' => $n % 3 === 0 ? [$divisions[0]->id] : [],
                'publish_at' => now()->subDays(12 - $n),
                'expires_at' => now()->addMonths(2),
                'is_pinned' => $n === 1,
                'created_by' => $n % 2 === 0 ? $hodId : $adminId,
                'notified_at' => $now,
            ]);
        }

        $firstAlloc = $allocationsByDiv[$divisions[0]->id][0] ?? null;

        if ($firstAlloc !== null && $bcaStudents !== []) {
            $assignment = Assignment::query()->create([
                'subject_allocation_id' => $firstAlloc->id,
                'title' => "{$prefix} Lab Assignment",
                'description' => 'Benchmark assignment.',
                'due_at' => now()->subDays(2),
                'max_marks' => 20,
                'created_by' => $facultyId,
            ]);

            $upload = Upload::query()->create([
                'disk' => 'local',
                'path' => 'assignments/'.strtolower($prefix).'-perf-stub.pdf',
                'original_name' => 'perf.pdf',
                'mime' => 'application/pdf',
                'size' => 100,
                'uploaded_by' => $adminId,
            ]);

            $submissions = [];

            foreach (array_slice($bcaStudents, 0, (int) floor(count($bcaStudents) / 2)) as $student) {
                $submissions[] = [
                    'assignment_id' => $assignment->id,
                    'student_id' => $student->id,
                    'upload_id' => $upload->id,
                    'submitted_at' => $now,
                    'is_late' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($submissions, 250) as $chunk) {
                DB::table('assignment_submissions')->insert($chunk);
            }
        }

        $activityRows = [];

        for ($a = 1; $a <= 200; $a++) {
            $activityRows[] = [
                'log_name' => $a % 3 === 0 ? 'auth' : 'audit',
                'description' => "Benchmark event {$a}",
                'subject_type' => null,
                'subject_id' => null,
                'causer_type' => User::class,
                'causer_id' => $adminId,
                'properties' => '{}',
                'event' => $a % 2 === 0 ? 'updated' : 'created',
                'created_at' => now()->subMinutes($a)->toDateTimeString(),
                'updated_at' => $now,
            ];
        }

        DB::table('activity_log')->insert($activityRows);
    }
}
