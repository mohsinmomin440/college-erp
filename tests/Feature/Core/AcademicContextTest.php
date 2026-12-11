<?php

declare(strict_types=1);

use App\Services\Core\SettingsService;
use App\Support\AcademicContext;

it('is empty until a current academic year is configured', function () {
    $context = app(AcademicContext::class);

    expect($context->yearId())->toBeNull()
        ->and($context->semesterId())->toBeNull()
        ->and($context->hasYear())->toBeFalse();
});

it('uses the college-wide default from settings', function () {
    app(SettingsService::class)->set('academic.current_year_id', 3);
    app(SettingsService::class)->set('academic.current_semester_id', 5);

    $context = app(AcademicContext::class);

    expect($context->yearId())->toBe(3)
        ->and($context->semesterId())->toBe(5)
        ->and($context->isOverridden())->toBeFalse();
});

it('lets a session switch the year without changing the default', function () {
    app(SettingsService::class)->set('academic.current_year_id', 3);
    $context = app(AcademicContext::class);

    $context->switchTo(2, 4);
    expect($context->yearId())->toBe(2)
        ->and($context->semesterId())->toBe(4)
        ->and($context->isOverridden())->toBeTrue()
        ->and(setting('academic.current_year_id'))->toBe(3);

    $context->switchTo(1);
    expect($context->semesterId())->toBeNull();

    $context->reset();
    expect($context->yearId())->toBe(3)
        ->and($context->isOverridden())->toBeFalse();
});
