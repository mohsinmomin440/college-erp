<?php

declare(strict_types=1);

use App\Actions\Fees\RecordPaymentAction;
use App\Contracts\FileScanner;
use App\Enums\PaymentMode;
use App\Enums\RoleName;
use App\Exceptions\Domain\SettingsException;
use App\Livewire\System\AuditLogIndex;
use App\Livewire\System\SettingsPage;
use App\Mail\TestMail;
use App\Models\Department;
use App\Models\Upload;
use App\Models\User;
use App\Services\Core\PdfService;
use App\Services\Core\SettingsManager;
use App\Services\Core\SettingsService;
use App\Services\Fees\ReceiptService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
    app(SettingsService::class)->flush();
});

it('restricts settings to SuperAdmin and persists changes, resets, and test mail cleanly', function () {
    $superAdmin = userWithRole(RoleName::SuperAdmin);
    $admin = userWithRole(RoleName::Admin);
    $hod = hodOf(Department::factory()->create());
    $faculty = facultyIn();

    $this->actingAs($admin)->get(route('settings.index'))->assertForbidden();
    $this->actingAs($hod)->get(route('settings.index'))->assertForbidden();
    $this->actingAs($faculty)->get(route('settings.index'))->assertForbidden();
    $this->actingAs($superAdmin)->get(route('settings.index'))->assertOk();

    expect(fn () => app(SettingsManager::class)->saveTab('fees', [
        'fees.fine_per_day_paise' => 2000,
        'fees.grace_days' => 5,
        'fees.max_fine_paise' => 500000,
        'fees.reminder_days_before' => 3,
        'fees.online_expiry_minutes' => 30,
    ], $admin))->toThrow(SettingsException::class);

    // Save attendance & fees via Livewire
    Livewire::actingAs($superAdmin)->test(SettingsPage::class)
        ->set('attendance.min_percent', '80')
        ->call('saveAttendance')
        ->assertHasNoErrors()
        ->set('fees.grace_days', '5')
        ->set('fees.fine_per_day', '25.50')
        ->call('saveFees')
        ->assertHasNoErrors();

    $settings = app(SettingsService::class);
    expect($settings->int('attendance.min_percent'))->toBe(80)
        ->and($settings->int('fees.grace_days'))->toBe(5)
        ->and($settings->int('fees.fine_per_day_paise'))->toBe(2550)
        ->and(setting('attendance.min_percent'))->toBe(80);

    // Validation catches invalid risk weight sum and inverted thresholds
    expect(fn () => app(SettingsManager::class)->saveTab('risk', [
        'risk.attendance' => 50,
        'risk.failed_subject' => 50,
        'risk.fee_overdue' => 10,
        'risk.pending_assignments' => 0,
        'risk.high' => 50,
        'risk.medium' => 30,
    ], $superAdmin))->toThrow(SettingsException::class)
        ->and(fn () => app(SettingsManager::class)->saveTab('risk', [
            'risk.attendance' => 40,
            'risk.failed_subject' => 30,
            'risk.fee_overdue' => 20,
            'risk.pending_assignments' => 10,
            'risk.high' => 25,
            'risk.medium' => 30,
        ], $superAdmin))->toThrow(SettingsException::class);

    // Reset reverts attendance.min_percent back to config default (75)
    Livewire::actingAs($superAdmin)->test(SettingsPage::class)
        ->call('resetSection', 'attendance');

    expect(setting('attendance.min_percent'))->toBe(75);

    // Test email queues TestMail cleanly and never leaks SMTP secrets
    Mail::fake();
    config()->set('mail.mailers.smtp.password', 'super-secret-smtp-token-999');

    Livewire::actingAs($superAdmin)->test(SettingsPage::class, ['tab' => 'mail'])
        ->assertDontSee('super-secret-smtp-token-999')
        ->set('testEmail', 'verify@college.edu.in')
        ->call('sendTestEmail')
        ->assertHasNoErrors();

    Mail::assertQueued(TestMail::class, fn (TestMail $mail): bool => $mail->hasTo('verify@college.edu.in'));
});

it('uploads, replaces, removes college logo and renders it cleanly in PDF headers', function () {
    $superAdmin = userWithRole(RoleName::SuperAdmin);
    $manager = app(SettingsManager::class);

    // Oversized (> 1 MB), bad MIME, and scanner failure rejected cleanly
    $before = Storage::disk('local')->allFiles();
    expect(fn () => $manager->updateLogo(UploadedFile::fake()->create('huge.png', 1025, 'image/png'), $superAdmin))
        ->toThrow(SettingsException::class)
        ->and(fn () => $manager->updateLogo(UploadedFile::fake()->create('bad.png', 20, 'text/plain'), $superAdmin))
        ->toThrow(SettingsException::class);
    expect(Storage::disk('local')->allFiles())->toBe($before);

    app()->instance(FileScanner::class, new class implements FileScanner
    {
        public function scan(UploadedFile $file): bool
        {
            return false;
        }
    });
    expect(fn () => app(SettingsManager::class)->updateLogo(UploadedFile::fake()->image('logo.png', 64, 64), $superAdmin))
        ->toThrow(SettingsException::class);
    app()->instance(FileScanner::class, new class implements FileScanner
    {
        public function scan(UploadedFile $file): bool
        {
            return true;
        }
    });

    // Upload valid logo and set college name/address via Livewire
    Livewire::actingAs($superAdmin)->test(SettingsPage::class)
        ->set('college.name', 'Sardar Patel Institute')
        ->set('college.short_name', 'SPI')
        ->set('college.address', 'Ahmedabad, Gujarat')
        ->set('college.logo', UploadedFile::fake()->image('crest.png', 80, 80))
        ->call('saveCollege')
        ->assertHasNoErrors();

    $logoId = app(SettingsService::class)->int('college.logo_upload_id');
    expect($logoId)->toBeGreaterThan(0);
    $logoUpload = Upload::query()->findOrFail($logoId);
    Storage::disk('local')->assertExists($logoUpload->path);

    // Replacing logo deletes old file
    $newUpload = app(SettingsManager::class)->updateLogo(UploadedFile::fake()->image('crest2.png', 80, 80), $superAdmin);
    Storage::disk('local')->assertMissing($logoUpload->path);
    Storage::disk('local')->assertExists($newUpload->path);

    // Receipt PDF header receives updated college name + embedded logo data URI & renders valid %PDF bytes
    $setup = feeSetup(1);
    $firstInst = $setup->invoice->installments()->orderBy('sequence')->firstOrFail();
    $payment = app(RecordPaymentAction::class)->counter(
        $setup->invoice,
        $firstInst->amount_paise,
        PaymentMode::Cash,
        null,
        'REF-LOGO-1',
        $setup->accountant,
    );
    $receipt = $payment->receipt;
    $pdfService = app(PdfService::class);
    $logoUri = $pdfService->collegeLogoDataUri();

    expect($logoUri)->toStartWith('data:image/png;base64,');

    $html = view('pdf.receipt', [
        'receipt' => $receipt->load([
            'payment.student.user:id,name',
            'payment.student.course:id,code,name',
            'payment.student.division.semester:id,number',
            'payment.invoice.academicYear:id,name',
            'payment.collector:id,name',
            'refund',
            'payment.allocations' => fn ($q) => $q->whereNull('refund_id')->with('installment:id,sequence,due_date'),
        ]),
        'payment' => $payment,
        'college' => (string) setting('college.name'),
        'address' => (string) setting('college.address'),
        'collegeLogo' => $logoUri,
        'qr' => $pdfService->qrDataUri('test', 80),
    ])->render();

    expect($html)->toContain('Sardar Patel Institute')
        ->toContain('data:image/png;base64,');

    $pdfBytes = app(ReceiptService::class)->content($receipt);
    expect(substr($pdfBytes, 0, 4))->toBe('%PDF');

    // Removing logo cleans up disk and clears data URI
    Livewire::actingAs($superAdmin)->test(SettingsPage::class)->call('removeLogo');
    Storage::disk('local')->assertMissing($newUpload->path);
    expect(app(PdfService::class)->collegeLogoDataUri())->toBeNull();
});

it('displays audit logs with old to new diffs, enforces permissions, filters, and gates Excel export', function () {
    $superAdmin = userWithRole(RoleName::SuperAdmin);
    $admin = userWithRole(RoleName::Admin);
    $hod = hodOf(Department::factory()->create());

    $this->actingAs($hod)->get(route('audit.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('audit.index'))->assertOk();

    // Generate real model update audit trail + setting change audit entry
    $dept = Department::factory()->create(['name' => 'Old Department Name']);
    $this->actingAs($admin);
    $dept->update(['name' => 'New Department Name']);

    app(SettingsManager::class)->saveTab('attendance', [
        'attendance.min_percent' => 82,
        'attendance.warn_buffer' => 5,
        'attendance.edit_window_hours' => 48,
        'attendance.leave_counts_as_present' => true,
        'attendance.late_counts_as_present' => true,
        'attendance.alert_cooldown_days' => 7,
        'attendance.allow_sunday' => false,
        'attendance.qr_token_ttl_seconds' => 60,
        'attendance.qr_window_minutes' => 15,
    ], $superAdmin);

    $deptUpdated = Activity::query()
        ->where('subject_type', Department::class)
        ->where('subject_id', $dept->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    $settingUpdated = Activity::query()
        ->where('log_name', 'audit')
        ->where('event', 'updated')
        ->where('description', 'Updated setting attendance.min_percent')
        ->latest('id')
        ->firstOrFail();

    // Diff modal displays old -> new cleanly for both Eloquent HasAuditTrail & SettingsManager
    Livewire::actingAs($admin)->test(AuditLogIndex::class)
        ->call('inspect', $deptUpdated->id)
        ->assertSee('Old Department Name')
        ->assertSee('New Department Name')
        ->call('inspect', $settingUpdated->id)
        ->assertSee('attendance.min_percent')
        ->assertSee('75')
        ->assertSee('82')
        ->set('filters.causer_id', (string) $superAdmin->id)
        ->assertSee('Updated setting attendance.min_percent')
        ->assertDontSee('Department #'.$dept->id);

    // Export succeeds for Admin with reports.export + audit.view
    $exportComponent = Livewire::actingAs($admin)->test(AuditLogIndex::class)
        ->call('export')
        ->assertFileDownloaded();

    // Verify user holding audit.view WITHOUT reports.export gets 403 on export
    $auditorRole = Role::findOrCreate('auditor-only', 'web');
    $auditorRole->syncPermissions(['audit.view']);
    $auditor = User::factory()->create();
    $auditor->assignRole($auditorRole);

    $this->actingAs($auditor)->get(route('audit.index'))->assertOk();
    Livewire::actingAs($auditor)->test(AuditLogIndex::class)
        ->assertDontSee('Export')
        ->call('export')
        ->assertForbidden();
});
