<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\NotificationCategory;
use App\Enums\RoleName;
use App\Mail\TestMail;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\User;
use App\Notifications\FeeDueReminderNotification;
use App\Notifications\LeaveDecidedNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => seedRoles());

it('switches locale cleanly for authenticated users and guests while rejecting invalid locales', function (): void {
    $user = userWithRole(RoleName::Admin);

    expect($user->preferredLocale())->toBe('en');

    $this->actingAs($user)
        ->from(route('admin.dashboard'))
        ->post(route('locale.switch'), ['locale' => 'gu'])
        ->assertRedirect(route('admin.dashboard'));

    expect($user->fresh()->locale)->toBe('gu')
        ->and($user->fresh()->preferredLocale())->toBe('gu');

    $this->actingAs($user)
        ->from(route('admin.dashboard'))
        ->post(route('locale.switch'), ['locale' => 'fr'])
        ->assertSessionHasErrors('locale');

    expect($user->fresh()->locale)->toBe('gu');

    auth()->guard('web')->logout();

    $this->post(route('locale.switch'), ['locale' => 'gu'])
        ->assertSessionHas('locale', 'gu');

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('લોગ ઇન કરો')
        ->assertSee('પાસવર્ડ');
});

it('renders Gujarati sidebar navigation and dashboard headings when locale is gu', function (): void {
    $setup = admissionSetup();
    $studentUser = User::factory()->role(RoleName::Student)->create([
        'locale' => 'gu',
        'must_change_password' => false,
    ]);
    Student::factory()->create([
        'user_id' => $studentUser->id,
        'course_id' => $setup->course->id,
        'current_semester_id' => $setup->semester->id,
        'division_id' => $setup->division->id,
        'academic_year_id' => $setup->year->id,
    ]);

    $this->actingAs($studentUser)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('વિદ્યાર્થી ડેશબોર્ડ')
        ->assertSee('કુલ હાજરી')
        ->assertSee('ડેશબોર્ડ')
        ->assertSee('સૂચનાઓ');

    $admin = userWithRole(RoleName::Admin, ['locale' => 'gu']);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('વહીવટકર્તા ડેશબોર્ડ')
        ->assertSee('સક્રિય વિદ્યાર્થીઓ')
        ->assertSee('બાકી મંજૂરીઓની કતાર');
});

it('returns Gujarati validation and auth errors on gu web requests', function (): void {
    $this->withSession(['locale' => 'gu'])
        ->from(route('login'))
        ->post(route('login.store'), ['login' => '', 'password' => ''])
        ->assertSessionHasErrors(['login', 'password']);

    $errors = session('errors');
    expect($errors->first('login'))->toContain('ફરજિયાત છે')
        ->and($errors->first('password'))->toContain('ફરજિયાત છે');

    $this->withSession(['locale' => 'gu'])
        ->from(route('login'))
        ->post(route('login.store'), ['login' => 'nobody@demo.test', 'password' => 'WrongPassword@1'])
        ->assertSessionHasErrors('login');

    expect(session('errors')->first('login'))->toContain('મેળ ખાતી નથી');
});

it('localizes mails and notifications using recipient preferredLocale', function (): void {
    Mail::fake();

    $setup = feeSetup();
    $student = $setup->student;
    $student->user->forceFill(['locale' => 'gu'])->save();
    $recipient = $student->user->fresh();

    Mail::to($recipient)->send(new TestMail('System Admin', 'College ERP', '12-12-2026'));

    Mail::assertQueued(TestMail::class, function (TestMail $mail) use ($recipient): bool {
        $mail->assertTo($recipient->email);
        $mail->assertHasSubject('[College ERP] પરીક્ષણ ઈમેઈલ સેટઅપ');
        $mail->assertSeeInHtml('આ સિસ્ટમ સેટિંગ્સમાંથી');

        return $mail->locale === 'gu';
    });

    $leave = LeaveRequest::query()->create([
        'student_id' => $student->id,
        'from_date' => '2026-12-10',
        'to_date' => '2026-12-11',
        'type' => LeaveType::Medical,
        'reason' => 'Medical checkup',
        'status' => LeaveStatus::Approved,
    ]);

    Notification::sendNow($recipient, new LeaveDecidedNotification($leave));

    $dbNotification = $recipient->notifications()->latest()->first();
    expect($dbNotification)->not->toBeNull()
        ->and($dbNotification->data['title'])->toBe('રજા મંજૂર');

    $previousLocale = app()->getLocale();
    app()->setLocale($recipient->preferredLocale());
    try {
        $mailMessage = (new FeeDueReminderNotification($setup->invoice->installments->first()))->toMail($recipient);
        expect($mailMessage->subject)->toContain('ના રોજ ફી બાકી છે');
        expect(AttendanceStatus::Present->label())->toBe('હાજર')
            ->and(NotificationCategory::Fees->label())->toBe('ફી');
    } finally {
        app()->setLocale($previousLocale);
    }
});

it('keeps REST API responses in English even when the user prefers Gujarati', function (): void {
    $student = Student::factory()->create();
    $student->user->forceFill(['locale' => 'gu', 'email' => 'api-gu@demo.test'])->save();
    $student->user->assignRole(RoleName::Student->value);

    $this->postJson(route('api.v1.auth.login'), [
        'login' => 'api-gu@demo.test',
        'password' => 'wrong-pass',
        'device_name' => 'android',
    ])->assertStatus(422)
        ->assertJsonPath('message', 'These credentials do not match our records.');
});

it('has a non-empty Gujarati translation with matching placeholders for every translated UI and enum key', function (): void {
    $root = base_path();

    $files = array_merge(
        glob($root.'/resources/views/layouts/*.blade.php') ?: [],
        glob($root.'/resources/views/components/layout/*.blade.php') ?: [],
        glob($root.'/resources/views/components/ui/*.blade.php') ?: [],
        glob($root.'/resources/views/components/form/*.blade.php') ?: [],
        glob($root.'/resources/views/auth/*.blade.php') ?: [],
        glob($root.'/resources/views/account/*.blade.php') ?: [],
        glob($root.'/resources/views/dashboards/*.blade.php') ?: [],
        glob($root.'/resources/views/emails/*.blade.php') ?: [],
        [$root.'/resources/views/fees/children.blade.php'],
        glob($root.'/resources/views/livewire/account/*.blade.php') ?: [],
        glob($root.'/resources/views/livewire/dashboards/*.blade.php') ?: [],
        glob($root.'/resources/views/livewire/notices/*.blade.php') ?: [],
        [$root.'/resources/views/livewire/base/data-table.blade.php'],
        [
            $root.'/resources/views/livewire/students/show.blade.php',
            $root.'/resources/views/livewire/students/_personal-fields.blade.php',
            $root.'/resources/views/livewire/attendance/scan.blade.php',
            $root.'/resources/views/livewire/attendance/student.blade.php',
            $root.'/resources/views/livewire/attendance/_percent.blade.php',
            $root.'/resources/views/livewire/leave/mine.blade.php',
            $root.'/resources/views/livewire/fees/ledger.blade.php',
            $root.'/resources/views/livewire/fees/pay.blade.php',
            $root.'/resources/views/livewire/exams/my-results.blade.php',
            $root.'/resources/views/livewire/exams/certificates.blade.php',
            $root.'/resources/views/livewire/assignments/me.blade.php',
            $root.'/resources/views/livewire/assignments/my-materials.blade.php',
            $root.'/resources/views/livewire/assignments/show.blade.php',
            $root.'/resources/views/livewire/timetable/view.blade.php',
            $root.'/resources/views/livewire/timetable/_grid.blade.php',
        ],
        glob($root.'/app/Enums/*.php') ?: [],
        glob($root.'/app/Notifications/*.php') ?: [],
        glob($root.'/app/Mail/*.php') ?: [],
        glob($root.'/app/Http/Controllers/Auth/*.php') ?: [],
        glob($root.'/app/Http/Controllers/Account/*.php') ?: [],
        glob($root.'/app/Livewire/Account/*.php') ?: [],
        glob($root.'/app/Livewire/Dashboards/*.php') ?: [],
        glob($root.'/app/Livewire/Notices/*.php') ?: [],
        [
            $root.'/app/Livewire/Students/StudentShow.php',
            $root.'/app/Livewire/Attendance/ScanQr.php',
            $root.'/app/Livewire/Attendance/StudentAttendance.php',
            $root.'/app/Livewire/Leave/MyLeave.php',
            $root.'/app/Livewire/Fees/PayOnline.php',
            $root.'/app/Livewire/Fees/StudentLedger.php',
            $root.'/app/Livewire/Exams/MyResults.php',
            $root.'/app/Livewire/Exams/CertificateIndex.php',
            $root.'/app/Livewire/Assignments/MyAssignments.php',
            $root.'/app/Livewire/Assignments/MyMaterials.php',
            $root.'/app/Livewire/Assignments/AssignmentShow.php',
            $root.'/app/Livewire/Timetable/TimetableView.php',
            $root.'/app/Models/Notice.php',
            $root.'/app/Services/Dashboard/AdminDashboardService.php',
            $root.'/app/Services/Dashboard/HodDashboardService.php',
            $root.'/app/Services/Dashboard/FacultyDashboardService.php',
            $root.'/app/Services/Dashboard/AccountantDashboardService.php',
            $root.'/app/Services/Dashboard/StudentDashboardService.php',
            $root.'/app/Services/Attendance/AttendanceService.php',
            $root.'/app/Services/Attendance/QrAttendanceService.php',
            $root.'/app/Services/Attendance/LeaveService.php',
            $root.'/app/Services/Auth/LoginService.php',
            $root.'/app/Services/Auth/PasswordResetService.php',
            $root.'/app/Http/Requests/Account/ConfirmTwoFactorRequest.php',
            $root.'/app/Http/Requests/Auth/LoginRequest.php',
        ],
    );

    $keys = [];
    foreach (array_unique($files) as $file) {
        expect(is_file($file))->toBeTrue("Missing file: {$file}");
        $src = file_get_contents($file);
        if (preg_match_all('/(?<![\w$])(?:__|@lang|trans)\(\s*(\'(?:\\\\.|[^\'])*\'|"(?:\\\\.|[^"])*")/u', (string) $src, $matches)) {
            foreach ($matches[1] as $raw) {
                $val = $raw[0] === "'"
                    ? str_replace(["\\'", '\\\\'], ["'", '\\'], substr($raw, 1, -1))
                    : stripcslashes(substr($raw, 1, -1));
                $keys[$val] = true;
            }
        }
    }

    /** @var list<array{group: ?string, items: list<array{label: string}>}> $nav */
    $nav = require $root.'/config/navigation.php';
    foreach ($nav as $group) {
        if ($group['group'] !== null) {
            $keys[$group['group']] = true;
        }
        foreach ($group['items'] as $item) {
            $keys[$item['label']] = true;
        }
    }

    /** @var array<string, string> $en */
    $en = json_decode((string) file_get_contents($root.'/lang/en.json'), true, 512, JSON_THROW_ON_ERROR);
    /** @var array<string, string> $gu */
    $gu = json_decode((string) file_get_contents($root.'/lang/gu.json'), true, 512, JSON_THROW_ON_ERROR);

    foreach (array_keys($keys) as $key) {
        if (in_array($key, ['auth.failed', 'auth.throttle'], true)) {
            continue;
        }

        expect(array_key_exists($key, $en))->toBeTrue("Missing key in en.json: {$key}");
        expect(array_key_exists($key, $gu))->toBeTrue("Missing key in gu.json: {$key}");
        expect(trim($gu[$key]))->not->toBe('', "Empty Gujarati translation for: {$key}");

        preg_match_all('/:[a-zA-Z_]+/', $key, $expectedPlaceholders);
        preg_match_all('/:[a-zA-Z_]+/', $gu[$key], $actualPlaceholders);
        $a = $expectedPlaceholders[0];
        $b = $actualPlaceholders[0];
        sort($a);
        sort($b);
        expect($b)->toBe($a, "Placeholder mismatch for: {$key}");
    }

    foreach (['auth', 'pagination', 'passwords', 'validation'] as $phpFile) {
        expect(is_file($root.'/lang/gu/'.$phpFile.'.php'))->toBeTrue();
    }
});
