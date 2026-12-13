<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Database\Factories\UserFactory;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;

beforeEach(fn () => seedRoles());

function apiLogin(string $login, string $password = UserFactory::PASSWORD, string $device = 'Android App', ?string $otp = null, string $ip = '10.0.0.1')
{
    app('auth')->forgetGuards();

    $payload = array_filter([
        'login' => $login,
        'password' => $password,
        'device_name' => $device,
        'otp' => $otp,
    ], fn ($v) => $v !== null);

    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/v1/auth/login', $payload, ['Authorization' => '']);
}

it('issues tokens with role abilities for student, parent, faculty, and multi-role users', function () {
    $setup = admissionSetup();
    $student = Student::factory()->create(['division_id' => $setup->division->id]);
    $student->user->forceFill(['email' => 'stu.api@demo.test'])->save();

    $parentUser = userWithRole(RoleName::Parent, ['login_id' => '9876543210']);
    $guardian = Guardian::factory()->create(['user_id' => $parentUser->id, 'phone' => '9876543210']);
    $guardian->students()->attach($student->id, ['is_primary' => true]);

    $faculty = facultyIn($setup->department, ['login_id' => 'EMP-26-101']);
    $hod = hodOf($setup->department);
    $dual = facultyIn($setup->department, ['login_id' => 'EMP-26-202']);
    $dual->assignRole(RoleName::Parent->value);

    // Student by email
    $stuRes = apiLogin('STU.API@demo.test')->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.abilities', ['student:read'])
        ->assertJsonPath('data.user.login_id', $student->user->login_id);
    expect($stuRes->json('data.expires_at'))->toMatch('/\+05:30$/');

    // Parent by phone login_id
    apiLogin('9876543210')->assertOk()
        ->assertJsonPath('data.abilities', ['parent:read']);

    // Faculty
    apiLogin('EMP-26-101')->assertOk()
        ->assertJsonPath('data.abilities', ['faculty:read', 'faculty:attendance']);

    // HOD + Faculty gets faculty abilities only
    apiLogin($hod->login_id)->assertOk()
        ->assertJsonPath('data.abilities', ['faculty:read', 'faculty:attendance']);

    // Faculty + Parent gets union
    apiLogin('EMP-26-202')->assertOk()
        ->assertJsonPath('data.abilities', ['parent:read', 'faculty:read', 'faculty:attendance']);

    $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'event' => 'login', 'subject_id' => $student->user->id]);
});

it('rejects non-API roles with 403', function (RoleName $role) {
    $user = userWithRole($role);

    apiLogin($user->login_id)
        ->assertStatus(403)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'API access is not available for this role.');

    expect($user->tokens()->count())->toBe(0);
})->with([
    'super-admin' => RoleName::SuperAdmin,
    'admin' => RoleName::Admin,
    'accountant' => RoleName::Accountant,
]);

it('rejects HOD-only users without the faculty role with 403', function () {
    $user = User::factory()->role(RoleName::Hod)->create();

    apiLogin($user->login_id)
        ->assertStatus(403)
        ->assertJsonPath('message', 'API access is not available for this role.');
});

it('gives generic 422 for wrong password and inactive/invited/suspended users and locks out after 10 failures', function () {
    $active = facultyIn(null, ['login_id' => 'FAC-001']);
    $inactive = User::factory()->role(RoleName::Faculty)->inactive()->create(['password' => UserFactory::PASSWORD]);
    $invited = User::factory()->role(RoleName::Faculty)->invited()->create(['password' => UserFactory::PASSWORD]);
    $suspended = User::factory()->role(RoleName::Faculty)->suspended()->create(['password' => UserFactory::PASSWORD]);

    $wrongMsg = apiLogin('FAC-001', 'Wrong@Pass123')->assertUnprocessable()->json('message');
    expect($wrongMsg)->toBe(__('auth.failed'));

    foreach ([$inactive, $invited, $suspended] as $u) {
        apiLogin($u->login_id)->assertUnprocessable()->assertJsonPath('message', $wrongMsg);
    }

    foreach (range(1, 10) as $i) {
        apiLogin('FAC-001', 'Wrong@Pass123', ip: '10.1.0.'.$i);
    }

    // Locked out even from a fresh IP with the right password
    apiLogin('FAC-001', UserFactory::PASSWORD, ip: '10.9.9.9')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('login');

    $this->travel(16)->minutes();

    apiLogin('FAC-001', UserFactory::PASSWORD, ip: '10.9.9.9')->assertOk();
});

it('enforces 2FA on API login with replay guard and recovery codes', function () {
    $g2fa = new Google2FA;
    $secret = $g2fa->generateSecretKey();
    $user = facultyIn(null, ['login_id' => 'FAC-2FA']);
    $user->forceFill([
        'two_factor_secret' => $secret,
        'two_factor_recovery_codes' => ['AAAAA-BBBBB'],
        'two_factor_confirmed_at' => now(),
    ])->save();

    // Missing OTP -> 422 errors.otp
    apiLogin('FAC-2FA')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    // Invalid OTP -> 422 errors.otp
    apiLogin('FAC-2FA', otp: '000000')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    // Valid TOTP -> token issued; replay rejected
    $code = $g2fa->getCurrentOtp($secret);
    apiLogin('FAC-2FA', otp: $code)->assertOk();
    apiLogin('FAC-2FA', otp: $code)->assertUnprocessable()->assertJsonValidationErrors('otp');

    // Recovery code -> token issued and consumed
    apiLogin('FAC-2FA', otp: 'AAAAA-BBBBB')->assertOk();
    apiLogin('FAC-2FA', otp: 'AAAAA-BBBBB')->assertUnprocessable()->assertJsonValidationErrors('otp');
});

it('keeps at most 5 tokens per user by deleting the oldest on the 6th login', function () {
    $user = facultyIn(null, ['login_id' => 'FAC-MAX5']);

    $tokens = [];
    foreach (range(1, 6) as $i) {
        $tokens[$i] = apiLogin('FAC-MAX5', device: 'Device '.$i, ip: '10.0.0.'.$i)
            ->assertOk()
            ->json('data.token');
    }

    expect($user->tokens()->count())->toBe(5);

    // 1st token is deleted; 2nd..6th still work
    app('auth')->forgetGuards();
    $this->withToken($tokens[1])->getJson('/api/v1/me')->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($tokens[2])->getJson('/api/v1/me')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($tokens[6])->getJson('/api/v1/me')->assertOk();
});

it('blocks must_change_password users on API with 403 and exact message', function () {
    $user = facultyIn(null, ['must_change_password' => true]);
    $token = apiLogin($user->login_id)->assertOk()->json('data.token');

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertStatus(403)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Change your password on the website first.');
});

it('logs out only the current token and immediately kills tokens on user deactivation or expiry', function () {
    $admin = userWithRole(RoleName::Admin);
    $user = facultyIn();

    $tokenA = apiLogin($user->login_id, device: 'Phone A', ip: '10.0.0.10')->assertOk()->json('data.token');
    $tokenB = apiLogin($user->login_id, device: 'Phone B', ip: '10.0.0.11')->assertOk()->json('data.token');

    // Logout with tokenA deletes only tokenA
    $this->withToken($tokenA)->postJson('/api/v1/auth/logout')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($tokenA)->getJson('/api/v1/me')->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($tokenB)->getJson('/api/v1/me')->assertOk();

    // Deactivation via AccountService kills remaining tokens immediately (mandatory test 13)
    app(AccountService::class)->deactivate($user->fresh(), $admin);
    app('auth')->forgetGuards();
    $this->withToken($tokenB)->getJson('/api/v1/me')->assertUnauthorized();

    // Direct status change without revoking token row is still blocked immediately by EnsureActiveUser
    $user2 = facultyIn();
    $token2 = apiLogin($user2->login_id, ip: '10.0.0.12')->assertOk()->json('data.token');
    $user2->forceFill(['status' => UserStatus::Inactive])->save();
    app('auth')->forgetGuards();
    $this->withToken($token2)->getJson('/api/v1/me')->assertUnauthorized();

    // Expired token -> 401
    $user3 = facultyIn();
    $token3 = apiLogin($user3->login_id, ip: '10.0.0.13')->assertOk()->json('data.token');
    PersonalAccessToken::query()->where('tokenable_id', $user3->id)->update([
        'created_at' => now()->subDays(31),
        'expires_at' => now()->subDay(),
    ]);
    app('auth')->forgetGuards();
    $this->withToken($token3)->getJson('/api/v1/me')->assertUnauthorized();
});

it('returns student summary and parent children list from /api/v1/me', function () {
    $setup = admissionSetup();
    $student = Student::factory()->create(['division_id' => $setup->division->id]);
    $parentUser = userWithRole(RoleName::Parent);
    $guardian = Guardian::factory()->create(['user_id' => $parentUser->id]);
    $guardian->students()->attach($student->id, ['is_primary' => true]);

    $stuToken = apiLogin($student->user->login_id)->assertOk()->json('data.token');
    $this->withToken($stuToken)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.student.id', $student->id)
        ->assertJsonPath('data.student.enrollment_no', $student->enrollment_no)
        ->assertJsonPath('data.student.course.code', 'BCA')
        ->assertJsonPath('data.student.division.name', 'A');

    app('auth')->forgetGuards();
    $parToken = apiLogin($parentUser->login_id)->assertOk()->json('data.token');
    app('auth')->forgetGuards();
    $this->withToken($parToken)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonCount(1, 'data.children')
        ->assertJsonPath('data.children.0.id', $student->id)
        ->assertJsonPath('data.children.0.enrollment_no', $student->enrollment_no);
});
