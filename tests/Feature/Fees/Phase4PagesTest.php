<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\FeeStructure;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Fees\FeeReportService;
use Database\Seeders\AcademicDemoSeeder;
use Database\Seeders\DemoUserSeeder;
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
    $this->travelTo(Carbon::parse('2026-12-11 11:00:00'));
    $this->seed([DemoUserSeeder::class, GradeScaleSeeder::class, FeeHeadSeeder::class, PeriodSeeder::class, AcademicDemoSeeder::class, StudentDemoSeeder::class, FeeDemoSeeder::class]);
});

it('seeds structures, invoices and a mix of payments, once', function (): void {
    $this->seed([FeeHeadSeeder::class, FeeDemoSeeder::class]);

    expect(FeeStructure::query()->count())->toBe(5)
        ->and(StudentFee::query()->count())->toBe(Student::query()->count())
        ->and(Payment::query()->count())->toBeGreaterThan(2)
        ->and(Receipt::query()->count())->toBe(Payment::query()->count())
        ->and(app(FeeReportService::class)->reconciliation(today(), today())['matches'])->toBeTrue();
});

it('renders every fee page for a super admin', function (): void {
    $admin = userWithRole(RoleName::SuperAdmin);
    $invoice = StudentFee::query()->firstOrFail();

    foreach ([
        route('fees.invoices'), route('fees.heads'), route('fees.structures'), route('fees.structures.create'),
        route('fees.structures.edit', FeeStructure::query()->firstOrFail()), route('fees.student', $invoice->student_id),
        route('fees.approvals'), route('fees.receipt', Receipt::query()->firstOrFail()),
        route('fees.reports'), route('fees.reports', ['tab' => 'defaulters']), route('fees.reports', ['tab' => 'heads']),
        route('fees.reports', ['tab' => 'forecast']), route('fees.reports', ['tab' => 'reconciliation']),
    ] as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }
});

it('renders the demo accountant, student and parent fee pages', function (): void {
    $accountant = userWithRole(RoleName::Accountant); // the demo accountant must first set up 2FA
    $student = User::query()->where('email', 'student@demo.test')->sole();
    $parent = User::query()->where('email', 'parent@demo.test')->sole();

    $this->actingAs($accountant)->followingRedirects()->get(route('fees.index'))->assertOk()->assertSee('INV/');
    $this->actingAs($accountant)->get(route('fees.reports'))->assertOk();
    $this->flushSession();

    $this->actingAs($student)->followingRedirects()->get(route('fees.index'))->assertOk()->assertSee('Outstanding');
    $this->actingAs($student)->get(route('fees.invoices'))->assertForbidden();
    $this->flushSession();

    $this->actingAs($parent)->followingRedirects()->get(route('fees.index'))->assertOk()->assertSee('Outstanding');
    $this->actingAs($parent)->get(route('students.show', $student->student))->assertOk()->assertSee('Fees');
});
