<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\CertificateRequest;
use App\Models\Exam;
use App\Models\HallTicket;
use App\Models\MarkSheet;
use App\Models\Result;
use App\Models\User;
use Database\Seeders\AcademicDemoSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\ExamDemoSeeder;
use Database\Seeders\FeeDemoSeeder;
use Database\Seeders\FeeHeadSeeder;
use Database\Seeders\GradeScaleSeeder;
use Database\Seeders\PeriodSeeder;
use Database\Seeders\StudentDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-12-12 10:00:00'));
    $this->seed([
        DemoUserSeeder::class,
        GradeScaleSeeder::class,
        FeeHeadSeeder::class,
        PeriodSeeder::class,
        AcademicDemoSeeder::class,
        StudentDemoSeeder::class,
        FeeDemoSeeder::class,
        ExamDemoSeeder::class,
    ]);
});

it('seeds an external exam with hall tickets, verified marks, published results and a pending certificate, idempotently', function (): void {
    $this->seed(ExamDemoSeeder::class);

    expect(Exam::query()->count())->toBe(1)
        ->and(HallTicket::query()->count())->toBe(120)
        ->and(Result::query()->whereNotNull('published_at')->count())->toBe(120)
        ->and(CertificateRequest::query()->count())->toBe(1);
});

it('renders every Phase 5 page for super admin, faculty, HOD, student and parent', function (): void {
    $admin = userWithRole(RoleName::SuperAdmin);
    $exam = Exam::query()->firstOrFail();
    $sheet = MarkSheet::query()->firstOrFail();
    $result = Result::query()->whereNotNull('published_at')->firstOrFail();
    $ticket = HallTicket::query()->whereNotNull('issued_at')->firstOrFail();
    $facultyUser = User::query()->where('email', 'faculty@demo.test')->sole();
    $hodUser = User::query()->where('email', 'hod@demo.test')->sole();
    $studentUser = User::query()->where('email', 'student@demo.test')->sole();
    $parentUser = User::query()->where('email', 'parent@demo.test')->sole();

    foreach ([
        route('exams.index'),
        route('exams.show', $exam),
        route('exams.show', ['exam' => $exam, 'tab' => 'hall-tickets']),
        route('exams.show', ['exam' => $exam, 'tab' => 'mark-sheets']),
        route('exams.show', ['exam' => $exam, 'tab' => 'results']),
        route('marks.sheet', $sheet),
        route('results.marksheet', $result),
        route('exams.hall-tickets.download', $ticket),
        route('results.reports'),
        route('results.reports', ['tab' => 'subjects']),
        route('revaluations.index'),
        route('certificates.index'),
        route('students.show', $studentUser->student),
    ] as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }

    $this->flushSession();
    $this->actingAs($facultyUser)->get(route('marks.index'))->assertOk()->assertSee('BCA-101');
    $this->actingAs($facultyUser)->get(route('results.reports'))->assertForbidden();

    $this->flushSession();
    $this->actingAs($hodUser)->get(route('marks.verify', ['status' => 'published']))->assertOk()->assertSee('BCA-101');
    $this->actingAs($hodUser)->get(route('results.reports'))->assertOk()->assertSee('Rank');

    $this->flushSession();
    $this->actingAs($studentUser)->get(route('results.me'))->assertOk()->assertSee('SGPA');
    $this->actingAs($studentUser)->get(route('certificates.index'))->assertOk()->assertSee('Bonafide');
    $this->actingAs($studentUser)->get(route('students.show', $studentUser->student))->assertOk()->assertSee('Results')->assertSee('Certificates');

    $this->flushSession();
    $this->actingAs($parentUser)->get(route('results.me'))->assertOk()->assertSee('SGPA');
    $this->actingAs($parentUser)->get(route('certificates.index'))->assertOk()->assertSee('Bonafide');
});
