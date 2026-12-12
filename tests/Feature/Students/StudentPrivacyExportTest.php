<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\RoleName;
use App\Enums\SessionStatus;
use App\Jobs\ExportStudentDataJob;
use App\Livewire\Students\StudentShow;
use App\Models\AttendanceSession;
use App\Models\Guardian;
use App\Models\Upload;
use App\Notifications\ReportReadyNotification;
use App\Services\Core\UploadService;
use App\Services\Students\StudentPrivacyExportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => seedRoles());

it('restricts student personal data export to Admin and Super Admin only', function (): void {
    $setup = attendanceSetup(1);
    $student = $setup->students->first();

    $hod = hodOf($setup->department);
    $faculty = $setup->teacher;
    $accountant = userWithRole(RoleName::Accountant);
    $parentUser = userWithRole(RoleName::Parent);
    $guardian = Guardian::factory()->create(['user_id' => $parentUser->id]);
    $guardian->students()->attach($student->id, ['is_primary' => true]);
    $admin = userWithRole(RoleName::Admin);
    $superAdmin = userWithRole(RoleName::SuperAdmin);

    foreach ([$hod, $faculty, $accountant, $student->user, $parentUser] as $actor) {
        $this->actingAs($actor)
            ->get(route('students.export', $student))
            ->assertForbidden();
    }

    $this->actingAs($hod);
    Livewire::test(StudentShow::class, ['student' => $student])
        ->assertDontSee('Export data (ZIP)');

    $this->actingAs($admin);
    Livewire::test(StudentShow::class, ['student' => $student])
        ->assertSee('Export data (ZIP)');

    $this->actingAs($admin)
        ->get(route('students.export', $student))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/zip');

    $this->actingAs($superAdmin)
        ->get(route('students.export', $student))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/zip');
});

it('exports only the target student data and uploaded documents inside a ZIP and logs an audit entry', function (): void {
    Storage::fake('local');

    $setup = feeSetup(2);
    $studentA = $setup->students->get(0);
    $studentB = $setup->students->get(1);

    $studentA->user->forceFill(['email' => 'alpha.student@college.edu'])->save();
    $studentB->user->forceFill(['email' => 'beta.student@college.edu'])->save();

    $guardian = Guardian::factory()->create(['name' => 'Kiran Patel', 'phone' => '9898011223']);
    $guardian->students()->attach($studentA->id, ['is_primary' => true]);

    $photo = app(UploadService::class)->storeContents('fake-png-bytes', 'avatar.png', 'image/png', 'students', $studentA);
    $studentA->forceFill(['photo_upload_id' => $photo->id])->save();

    $response = $this->actingAs($setup->admin)
        ->get(route('students.export', $studentA))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/zip');

    $tmp = tempnam(sys_get_temp_dir(), 'erp_test_zip_');
    expect($tmp)->not->toBeFalse();
    file_put_contents((string) $tmp, (string) $response->getContent());

    $zip = new ZipArchive;
    expect($zip->open((string) $tmp))->toBeTrue();

    $json = $zip->getFromName('student-data.json');
    expect($json)->toBeString()
        ->and($json)->toContain($studentA->enrollment_no)
        ->and($json)->toContain('alpha.student@college.edu')
        ->and($json)->toContain($setup->invoice->invoice_no)
        ->and($json)->toContain('Kiran Patel')
        ->and($json)->not->toContain($studentB->enrollment_no)
        ->and($json)->not->toContain('beta.student@college.edu');

    /** @var array<string, mixed> $decoded */
    $decoded = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
    expect($decoded['uploaded_documents'])->toHaveCount(1);
    $entryName = $decoded['uploaded_documents'][0]['zip_entry'];
    expect($zip->getFromName($entryName))->toBe('fake-png-bytes');

    $zip->close();
    @unlink((string) $tmp);

    expect(DB::table('activity_log')
        ->where('event', 'privacy_export')
        ->where('subject_id', $studentA->id)
        ->where('causer_id', $setup->admin->id)
        ->count())->toBe(1);
});

it('queues large student data exports and delivers a private notification download', function (): void {
    Storage::fake('local');

    $att = attendanceSetup(1);
    $student = $att->students->first();
    $admin = userWithRole(RoleName::Admin);
    $otherAdmin = userWithRole(RoleName::Admin);

    $now = now()->toDateTimeString();
    $sessionRows = [];
    $start = Carbon::parse('2025-01-01');

    for ($i = 0; $i < 501; $i++) {
        $sessionRows[] = [
            'timetable_entry_id' => null,
            'subject_allocation_id' => $att->allocation->id,
            'division_id' => $att->division->id,
            'batch_id' => null,
            'date' => $start->copy()->addDays($i)->toDateString(),
            'period_id' => $att->period->id,
            'marked_by' => $att->teacher->faculty->id,
            'status' => SessionStatus::Open->value,
            'submitted_at' => $now,
            'locked_at' => null,
            'is_extra' => 0,
            'topic' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    DB::table('attendance_sessions')->insert($sessionRows);
    $sessionIds = AttendanceSession::query()->pluck('id')->all();

    $recordRows = array_map(fn (int $sessionId): array => [
        'session_id' => $sessionId,
        'student_id' => $student->id,
        'status' => AttendanceStatus::Present->value,
        'remarks' => null,
        'via_qr' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ], $sessionIds);

    DB::table('attendance_records')->insert($recordRows);

    Queue::fake();

    $this->actingAs($admin)
        ->get(route('students.export', $student))
        ->assertRedirect(route('students.show', $student));

    Queue::assertPushed(ExportStudentDataJob::class, fn (ExportStudentDataJob $job): bool => $job->studentId === $student->id && $job->actorId === $admin->id);

    $job = new ExportStudentDataJob($student->id, $admin->id);
    $job->handle(app(StudentPrivacyExportService::class));

    $notification = $admin->notifications()->where('type', ReportReadyNotification::class)->first();
    expect($notification)->not->toBeNull();

    $upload = Upload::query()->where('uploaded_by', $admin->id)->latest('id')->first();
    expect($upload)->not->toBeNull();

    $this->actingAs($otherAdmin)
        ->get(route('reports.exports.download', $upload))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('reports.exports.download', $upload))
        ->assertOk();
});
