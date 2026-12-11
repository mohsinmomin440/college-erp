<?php

declare(strict_types=1);

use App\Models\NumberSequence;
use App\Services\Core\NumberSequenceService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->sequences = app(NumberSequenceService::class));

it('starts at 1 and increments without gaps', function () {
    expect($this->sequences->next('enrollment', 'ENR-2026-CS'))->toBe(1)
        ->and($this->sequences->next('enrollment', 'ENR-2026-CS'))->toBe(2)
        ->and($this->sequences->next('enrollment', 'ENR-2026-CS'))->toBe(3)
        ->and($this->sequences->current('enrollment', 'ENR-2026-CS'))->toBe(3);
});

it('keeps separate counters per key and scope', function () {
    $this->sequences->next('enrollment', 'ENR-2026-CS');
    $this->sequences->next('enrollment', 'ENR-2026-CS');

    expect($this->sequences->next('enrollment', 'ENR-2026-IT'))->toBe(1)
        ->and($this->sequences->next('receipt', 'ENR-2026-CS'))->toBe(1)
        ->and(NumberSequence::query()->count())->toBe(3);
});

it('formats numbers with the scope prefix and padding', function () {
    expect($this->sequences->nextFormatted('receipt', 'RCPT-2026'))->toBe('RCPT-2026-0001')
        ->and($this->sequences->nextFormatted('receipt', 'RCPT-2026', 6))->toBe('RCPT-2026-000002');
});

it('returns 0 as current for an unused sequence', function () {
    expect($this->sequences->current('certificate', 'CERT-2026'))->toBe(0);
});

it('rolls the number back when the surrounding transaction fails', function () {
    $this->sequences->next('receipt', 'RCPT-2026');

    try {
        DB::transaction(function () {
            $this->sequences->next('receipt', 'RCPT-2026');
            throw new RuntimeException('payment failed');
        });
    } catch (RuntimeException) {
        // expected
    }

    expect($this->sequences->next('receipt', 'RCPT-2026'))->toBe(2);
});

it('enforces one row per key and scope at the database level', function () {
    NumberSequence::query()->create(['key' => 'k', 'scope' => 's', 'last_number' => 0]);
    NumberSequence::query()->create(['key' => 'k', 'scope' => 's', 'last_number' => 0]);
})->throws(UniqueConstraintViolationException::class);

it('requires a key and a scope', function () {
    $this->sequences->next('', 'x');
})->throws(InvalidArgumentException::class);
