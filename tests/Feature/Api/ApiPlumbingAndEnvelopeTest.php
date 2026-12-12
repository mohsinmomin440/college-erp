<?php

declare(strict_types=1);

use App\Enums\AudienceType;
use App\Enums\RoleName;
use App\Models\Notice;
use App\Models\Student;
use Illuminate\Support\Facades\Route;

beforeEach(fn () => seedRoles());

it('forces json responses on /api/* routes even without Accept header', function () {
    $response = $this->get('/api/v1/me', ['Accept' => 'text/html']);

    $response->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('success', false)
        ->assertJsonPath('data', null)
        ->assertJsonPath('message', 'Unauthenticated.');
});

it('formats 401, 403, 404, 422, and paginated envelopes consistently', function () {
    $setup = admissionSetup();
    $student = Student::factory()->create(['division_id' => $setup->division->id]);
    $token = $student->user->createToken('test', ['student:read'])->plainTextToken;

    // 404 for unknown route / model
    $this->withToken($token)->getJson('/api/v1/notices/999999')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('data', null);

    // 403 when missing ability
    $this->withToken($token)->getJson('/api/v1/faculty/lectures/today')
        ->assertForbidden()
        ->assertJsonPath('success', false)
        ->assertJsonPath('data', null);

    // 422 validation envelope
    $this->postJson('/api/v1/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('data', null)
        ->assertJsonStructure(['success', 'data', 'message', 'errors' => ['login', 'password', 'device_name']]);

    // Paginated envelope with default per_page 20 and max 100
    $admin = userWithRole(RoleName::Admin);
    Notice::factory()->count(3)->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id]);

    $this->withToken($token)->getJson('/api/v1/notices')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.per_page', 20)
        ->assertJsonPath('meta.total', 3)
        ->assertJsonStructure(['success', 'data', 'message', 'meta' => ['current_page', 'per_page', 'total', 'last_page'], 'links' => ['next', 'prev']]);

    $this->withToken($token)->getJson('/api/v1/notices?per_page=250')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);
});

it('enforces the 60/min api rate limiter and returns 429 with Retry-After header', function () {
    $user = facultyIn();
    $token = $user->createToken('test', ['faculty:read', 'faculty:attendance'])->plainTextToken;

    foreach (range(1, 60) as $i) {
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
    }

    $throttled = $this->withToken($token)->getJson('/api/v1/me');
    $throttled->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('success', false)
        ->assertJsonPath('data', null);
});

it('hides stack traces on 500 when APP_DEBUG is false', function () {
    Route::get('/api/v1/_test-boom', function (): void {
        throw new RuntimeException('Sensitive database secret');
    })->middleware('api');

    config()->set('app.debug', false);

    $res = $this->getJson('/api/v1/_test-boom');
    $res->assertStatus(500)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'message' => 'An unexpected error occurred.',
        ]);
});
