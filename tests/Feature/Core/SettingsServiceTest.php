<?php

declare(strict_types=1);

use App\Models\Setting;
use App\Services\Core\SettingsService;

beforeEach(fn () => $this->settings = app(SettingsService::class));

it('falls back to config/erp.php defaults', function () {
    expect($this->settings->get('attendance.min_percent'))->toBe(75)
        ->and(setting('fees.grace_days'))->toBe(3)
        ->and($this->settings->get('does.not_exist', 'fallback'))->toBe('fallback')
        ->and($this->settings->has('attendance.min_percent'))->toBeTrue()
        ->and($this->settings->has('does.not_exist'))->toBeFalse();
});

it('lets a database override win over the default', function () {
    $this->settings->set('attendance.min_percent', 80);

    expect($this->settings->get('attendance.min_percent'))->toBe(80)
        ->and(setting('attendance.min_percent'))->toBe(80)
        ->and(Setting::query()->where('key', 'attendance.min_percent')->value('group'))->toBe('attendance');
});

it('stores structured values as json', function () {
    $this->settings->set('ui.per_page_options', [5, 10]);

    expect(app(SettingsService::class)->get('ui.per_page_options'))->toBe([5, 10]);
});

it('refreshes the cache after a change and after forget', function () {
    expect($this->settings->get('fees.grace_days'))->toBe(3);

    $this->settings->set('fees.grace_days', 5);
    expect($this->settings->get('fees.grace_days'))->toBe(5);

    $this->settings->forget('fees.grace_days');
    expect($this->settings->get('fees.grace_days'))->toBe(3);
});

it('casts with typed readers', function () {
    $this->settings->set('attendance.min_percent', '70');
    $this->settings->set('exams.block_hall_ticket_if_defaulter', 'false');

    expect($this->settings->int('attendance.min_percent'))->toBe(70)
        ->and($this->settings->int('does.not_exist', 9))->toBe(9)
        ->and($this->settings->bool('exams.block_hall_ticket_if_defaulter'))->toBeFalse()
        ->and($this->settings->bool('attendance.leave_counts_as_present'))->toBeTrue();
});

it('requires dotted keys', function () {
    $this->settings->set('nodot', 1);
})->throws(InvalidArgumentException::class);
