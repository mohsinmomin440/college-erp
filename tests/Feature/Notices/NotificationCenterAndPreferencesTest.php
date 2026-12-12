<?php

declare(strict_types=1);

use App\Actions\Fees\RecordPaymentAction;
use App\Enums\AudienceType;
use App\Enums\NotificationCategory;
use App\Enums\PaymentMode;
use App\Enums\RoleName;
use App\Livewire\Account\NotificationBell;
use App\Livewire\Account\NotificationPreferences;
use App\Livewire\Account\Notifications;
use App\Models\Notice;
use App\Models\Student;
use App\Notifications\NoticePostedNotification;
use App\Notifications\PaymentReceivedNotification;
use App\Notifications\StaffInviteNotification;
use App\Support\Money;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(fn () => seedRoles());

it('polls and marks unread notices and database notifications in the top-bar bell', function () {
    $admin = userWithRole(RoleName::Admin);
    $student = Student::factory()->create();

    Notice::factory()->create(['title' => 'Campus Notice', 'audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id]);

    DatabaseNotification::query()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\LeaveDecidedNotification',
        'notifiable_type' => $student->user->getMorphClass(),
        'notifiable_id' => $student->user->id,
        'data' => ['title' => 'Leave approved', 'message' => 'Your leave was approved.', 'url' => route('leave.index')],
        'read_at' => null,
    ]);

    Livewire::actingAs($student->user)->test(NotificationBell::class)
        ->assertSeeHtml('wire:poll.30s')
        ->assertViewHas('unreadCount', 2)
        ->assertSee('Campus Notice')
        ->assertSee('Leave approved')
        ->call('markAllRead')
        ->assertViewHas('unreadCount', 0);
});

it('filters and marks notifications read on the notifications center page', function () {
    $student = Student::factory()->create();

    $unreadId = (string) Str::uuid();
    $readId = (string) Str::uuid();

    DatabaseNotification::query()->create([
        'id' => $unreadId,
        'type' => 'App\\Notifications\\LeaveDecidedNotification',
        'notifiable_type' => $student->user->getMorphClass(),
        'notifiable_id' => $student->user->id,
        'data' => ['title' => 'Unread Item', 'message' => 'Unread body'],
        'read_at' => null,
    ]);
    DatabaseNotification::query()->create([
        'id' => $readId,
        'type' => 'App\\Notifications\\LeaveDecidedNotification',
        'notifiable_type' => $student->user->getMorphClass(),
        'notifiable_id' => $student->user->id,
        'data' => ['title' => 'Read Item', 'message' => 'Read body'],
        'read_at' => now(),
    ]);

    Livewire::actingAs($student->user)->test(Notifications::class)
        ->set('filter', 'unread')
        ->assertSee('Unread Item')
        ->assertDontSee('Read Item')
        ->call('markRead', $unreadId)
        ->assertDontSee('Unread Item')
        ->set('filter', 'read')
        ->assertSee('Unread Item')
        ->assertSee('Read Item');
});

it('respects mail preferences per category while keeping database and security emails', function () {
    $setup = feeSetup();
    $student = $setup->student;
    $user = $student->user;
    $user->forceFill(['email' => 'student-pref@example.test'])->save();

    $payment = app(RecordPaymentAction::class)->counter(
        $setup->invoice,
        Money::ofPaise(10000),
        PaymentMode::Cash,
        null,
        (string) Str::uuid(),
        $setup->accountant,
    );
    $receipt = $payment->receipt()->firstOrFail();
    $paymentNotification = new PaymentReceivedNotification($receipt);
    $noticeNotification = new NoticePostedNotification(Notice::factory()->create());

    // Defaults: notices mail is OFF, fees mail is ON
    expect($paymentNotification->via($user))->toBe(['mail', 'database'])
        ->and($noticeNotification->via($user))->toBe(['database']);

    // Turn off fees mail via preferences Livewire component
    Livewire::actingAs($user)->test(NotificationPreferences::class)
        ->set('mail.'.NotificationCategory::Fees->value, false)
        ->set('mail.'.NotificationCategory::Notices->value, true)
        ->call('save');

    $user->refresh();

    expect($paymentNotification->via($user))->toBe(['database'])
        ->and($noticeNotification->via($user))->toBe(['mail', 'database']);

    // Security notification ignores notification_settings
    $invite = new StaffInviteNotification('https://example.test/invite', now()->addHour(), 'EMP-1');
    expect($invite->via($user))->toBe(['mail']);
});

it('enforces route permissions on 6A pages', function () {
    $admin = userWithRole(RoleName::Admin);
    $accountant = userWithRole(RoleName::Accountant);
    $student = Student::factory()->create();
    $notice = Notice::factory()->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id]);

    $this->actingAs($admin)->get(route('notices.index'))->assertOk();
    $this->actingAs($admin)->get(route('notices.manage'))->assertOk();
    $this->actingAs($admin)->get(route('notices.show', $notice))->assertOk();
    $this->actingAs($admin)->get(route('notifications'))->assertOk();
    $this->actingAs($admin)->get(route('account.notifications.preferences'))->assertOk();

    $this->actingAs($student->user)->get(route('notices.index'))->assertOk();
    $this->actingAs($student->user)->get(route('notices.show', $notice))->assertOk();
    $this->actingAs($student->user)->get(route('notices.manage'))->assertForbidden();

    $this->actingAs($accountant)->get(route('notices.index'))->assertForbidden();
    $this->actingAs($accountant)->get(route('account.notifications.preferences'))->assertOk();
});
