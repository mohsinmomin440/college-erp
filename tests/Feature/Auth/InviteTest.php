<?php

declare(strict_types=1);

use App\DTOs\StaffData;
use App\Enums\RoleName;
use App\Enums\StaffType;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\User;
use App\Notifications\StaffInviteNotification;
use App\Services\Accounts\AccountService;
use App\Services\Accounts\UserProvisioningService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    seedRoles();
    Notification::fake();
});

/** Create a faculty through the real service and return [user, invite url]. */
function inviteFaculty(string $email = 'new.faculty@college.test'): array
{
    $user = app(UserProvisioningService::class)->createStaff(new StaffData(
        name: 'New Faculty', email: $email, phone: null, type: StaffType::Faculty,
        designation: 'Lecturer', departmentId: Department::factory()->create()->id,
    ));

    return [$user, lastInviteUrl($user)];
}

function lastInviteUrl(User $user): string
{
    $url = null;
    Notification::assertSentTo($user, StaffInviteNotification::class, function (StaffInviteNotification $n) use (&$url) {
        $url = $n->url;

        return true;
    });

    return $url;
}

it('emails a signed set-password link and never a password', function () {
    [$user, $url] = inviteFaculty();

    expect($user->status)->toBe(UserStatus::Invited)
        ->and($url)->toContain('signature=')->toContain('expires=');

    Notification::assertSentTo($user, StaffInviteNotification::class, function (StaffInviteNotification $n) use ($user) {
        $mail = implode(' ', array_merge($n->toMail($user)->introLines, $n->toMail($user)->outroLines));

        return str_contains($mail, $user->login_id) && ! preg_match('/password\s*[:=]/i', $mail);
    });
});

it('lets the invited user set a password, which activates the account', function () {
    [$user, $url] = inviteFaculty();

    $this->get($url)->assertOk()->assertSee($user->login_id);

    $this->post($url, ['password' => 'Brand@New12345', 'password_confirmation' => 'Brand@New12345'])
        ->assertRedirect(route('login'));

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Active)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->invite_token)->toBeNull();

    $this->post(route('login.store'), ['login' => $user->login_id, 'password' => 'Brand@New12345'])
        ->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertRedirect(route('faculty.dashboard'));
    $this->get(route('faculty.dashboard'))->assertOk()->assertSee('Faculty dashboard');
    $this->get(route('admin.dashboard'))->assertForbidden();
});

it('validates the new password', function () {
    [, $url] = inviteFaculty();

    $this->post($url, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    $this->post($url, ['password' => 'Brand@New12345', 'password_confirmation' => 'Different@123'])->assertSessionHasErrors('password');
});

it('rejects an expired link', function () {
    [$user, $url] = inviteFaculty();

    $this->travel(49)->hours();

    $this->get($url)->assertStatus(410)->assertSee('Link not valid');
    $this->post($url, ['password' => 'Brand@New12345', 'password_confirmation' => 'Brand@New12345'])->assertStatus(410);
    expect($user->fresh()->status)->toBe(UserStatus::Invited);
});

it('rejects a link that was already used (second tab)', function () {
    [, $url] = inviteFaculty();

    $this->post($url, ['password' => 'Brand@New12345', 'password_confirmation' => 'Brand@New12345'])->assertRedirect(route('login'));

    $this->get($url)->assertStatus(410);
    $this->post($url, ['password' => 'Other@New12345', 'password_confirmation' => 'Other@New12345'])->assertStatus(410);
});

it('rejects a tampered link', function () {
    [$user, $url] = inviteFaculty();

    $this->get(str_replace('/invite/'.$user->id.'/', '/invite/'.($user->id + 1).'/', $url))->assertStatus(410);
    $this->get(preg_replace('/signature=[^&]+/', 'signature=abc', $url))->assertStatus(410);
});

it('invalidates the old link when the invite is resent', function () {
    [$user, $oldUrl] = inviteFaculty();
    $admin = userWithRole(RoleName::Admin);

    app(AccountService::class)->resendInvite($user, $admin);

    $urls = [];
    Notification::assertSentTo($user, StaffInviteNotification::class, function (StaffInviteNotification $n) use (&$urls) {
        $urls[] = $n->url;

        return true;
    });

    expect($urls)->toHaveCount(2);
    $this->get($oldUrl)->assertStatus(410);
    $this->get($urls[1])->assertOk();
});
