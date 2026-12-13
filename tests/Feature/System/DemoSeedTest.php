<?php

declare(strict_types=1);

use App\Enums\FeeStatus;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Exam;
use App\Models\Faculty;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\Result;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\Subject;
use App\Models\TimetableEntry;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

it('seeds the full Phase 7E demo dataset idempotently with expected counts and logins', function (): void {
    Storage::fake('local');

    $this->seed(DatabaseSeeder::class);

    $snapshot = fn (): array => [
        'years' => AcademicYear::query()->count(),
        'departments' => Department::query()->count(),
        'courses' => Course::query()->count(),
        'subjects' => Subject::query()->count(),
        'divisions' => Division::query()->count(),
        'faculty' => Faculty::query()->count(),
        'staff' => StaffProfile::query()->count(),
        'students' => Student::query()->count(),
        'guardians' => Guardian::query()->count(),
        'timetable' => TimetableEntry::query()->count(),
        'sessions' => AttendanceSession::query()->count(),
        'records' => AttendanceRecord::query()->count(),
        'structures' => FeeStructure::query()->count(),
        'invoices' => StudentFee::query()->count(),
        'payments' => Payment::query()->count(),
        'exams' => Exam::query()->count(),
        'results' => Result::query()->whereNotNull('published_at')->count(),
        'notices' => Notice::query()->count(),
        'assignments' => Assignment::query()->count(),
    ];

    $first = $snapshot();

    expect($first['years'])->toBe(1)
        ->and($first['departments'])->toBe(3)
        ->and($first['courses'])->toBe(5)
        ->and($first['subjects'])->toBe(40)
        ->and($first['divisions'])->toBe(4)
        ->and($first['faculty'])->toBe(12)
        ->and($first['staff'])->toBe(2) // Admin + Accountant
        ->and($first['students'])->toBe(240)
        ->and($first['guardians'])->toBe(240)
        ->and($first['timetable'])->toBeGreaterThanOrEqual(12)
        ->and($first['sessions'])->toBeGreaterThanOrEqual(40)
        ->and($first['records'])->toBeGreaterThanOrEqual(2000)
        ->and($first['structures'])->toBe(5)
        ->and($first['invoices'])->toBe(240)
        ->and($first['payments'])->toBeGreaterThanOrEqual(150)
        ->and($first['exams'])->toBe(1)
        ->and($first['results'])->toBe(120)
        ->and($first['notices'])->toBeGreaterThanOrEqual(5)
        ->and($first['assignments'])->toBeGreaterThanOrEqual(2);

    // Paid, partial, and overdue fee statuses all exist cleanly.
    expect(StudentFee::query()->where('status', FeeStatus::Paid)->exists())->toBeTrue()
        ->and(StudentFee::query()->where('status', FeeStatus::Partial)->exists())->toBeTrue()
        ->and(StudentFee::query()->where('status', FeeStatus::Overdue)->exists())->toBeTrue();

    // Realistic attendance variance: at least some students below 75%.
    $lowAttendanceCount = DB::table('attendance_records as ar')
        ->join('attendance_sessions as s', 's.id', '=', 'ar.session_id')
        ->whereNotNull('s.submitted_at')
        ->select('ar.student_id')
        ->groupBy('ar.student_id')
        ->havingRaw('100.0 * SUM(CASE WHEN ar.status IN ("present", "late", "leave") THEN 1 ELSE 0 END) / COUNT(*) < 75')
        ->get()
        ->count();
    expect($lowAttendanceCount)->toBeGreaterThan(10);

    // Every core demo login works with DemoUserSeeder::PASSWORD.
    foreach ([
        'superadmin@demo.test',
        'admin@demo.test',
        'accountant@demo.test',
        'hod@demo.test',
        'faculty@demo.test',
        'student@demo.test',
        'parent@demo.test',
    ] as $email) {
        $user = User::query()->where('email', $email)->first();
        expect($user)->not->toBeNull("Missing demo login: {$email}")
            ->and(Hash::check(DemoUserSeeder::PASSWORD, (string) $user->password))->toBeTrue();
    }

    // Running DatabaseSeeder a second time is strictly idempotent.
    $this->seed(DatabaseSeeder::class);
    expect($snapshot())->toBe($first);
});
