<?php

declare(strict_types=1);

use App\Support\Money;

it('parses rupee strings into paise without float errors', function (string|int $input, int $paise) {
    expect(Money::fromRupees($input)->paise)->toBe($paise);
})->with([
    ['1234.50', 123450],
    ['1,234.5', 123450],
    ['₹ 10', 1000],
    ['0.1', 10],
    ['0.07', 7],
    ['-25.25', -2525],
    [42, 4200],
    ['19.99', 1999],
]);

it('rejects invalid rupee amounts', function (string $input) {
    Money::fromRupees($input);
})->throws(InvalidArgumentException::class)->with(['abc', '1.234', '', '1.2.3', '--5']);

it('does arithmetic immutably', function () {
    $a = Money::ofPaise(1000);
    $b = Money::ofPaise(250);

    expect($a->add($b)->paise)->toBe(1250)
        ->and($a->subtract($b)->paise)->toBe(750)
        ->and($a->multiply(3)->paise)->toBe(3000)
        ->and($a->paise)->toBe(1000)
        ->and($a->min($b))->toBe($b)
        ->and($a->max($b))->toBe($a);
});

it('rounds percentages half-up to the nearest paisa using basis points', function () {
    expect(Money::ofPaise(1000)->percentage(1050)->paise)->toBe(105)  // 10.50% of ₹10
        ->and(Money::ofPaise(333)->percentage(5000)->paise)->toBe(167) // 166.5 → 167
        ->and(Money::ofPaise(-333)->percentage(5000)->paise)->toBe(-167);
});

it('compares values', function () {
    $ten = Money::ofPaise(1000);

    expect($ten->equals(Money::fromRupees('10')))->toBeTrue()
        ->and($ten->greaterThan(Money::zero()))->toBeTrue()
        ->and(Money::zero()->lessThan($ten))->toBeTrue()
        ->and(Money::zero()->isZero())->toBeTrue()
        ->and($ten->isPositive())->toBeTrue()
        ->and(Money::ofPaise(-1)->isNegative())->toBeTrue();
});

it('formats with Indian digit grouping', function (int $paise, string $expected) {
    expect(Money::ofPaise($paise)->format())->toBe($expected);
})->with([
    [0, '₹0.00'],
    [5, '₹0.05'],
    [99900, '₹999.00'],
    [100000, '₹1,000.00'],
    [12345678, '₹1,23,456.78'],
    [123456789, '₹12,34,567.89'],
    [-12345678, '-₹1,23,456.78'],
]);

it('exposes decimal, string and json forms', function () {
    $money = Money::ofPaise(-505);

    expect($money->toDecimal())->toBe('-5.05')
        ->and(Money::ofPaise(123450)->format(false))->toBe('1,234.50')
        ->and((string) Money::ofPaise(100))->toBe('₹1.00')
        ->and(json_encode(['amount' => Money::ofPaise(100)]))->toBe('{"amount":100}');
});

it('formats through the money() helper', function () {
    expect(money(150000))->toBe('₹1,500.00')
        ->and(money(Money::ofPaise(1)))->toBe('₹0.01')
        ->and(money(null))->toBe('—');
});
