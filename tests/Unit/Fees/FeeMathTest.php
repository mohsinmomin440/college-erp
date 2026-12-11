<?php

declare(strict_types=1);

use App\Exceptions\Domain\FeeException;
use App\Services\Fees\FeeMath;
use App\Services\Fees\ReceiptService;
use Illuminate\Support\Carbon;

it('allocates fine first, then the oldest installment, then the next (Appendix D golden)', function (): void {
    $dues = [
        ['id' => 1, 'principal' => 2500000, 'fine' => 50000],
        ['id' => 2, 'principal' => 2500000, 'fine' => 0],
    ];

    expect(FeeMath::allocate($dues, 2600000))->toBe([
        ['id' => 1, 'principal' => 2500000, 'fine' => 50000],
        ['id' => 2, 'principal' => 50000, 'fine' => 0],
    ]);
});

it('rejects an overpayment, zero and negative amounts', function (int $amount, string $message): void {
    $dues = [['id' => 1, 'principal' => 2500000, 'fine' => 50000], ['id' => 2, 'principal' => 2500000, 'fine' => 0]];

    expect(fn () => FeeMath::allocate($dues, $amount))->toThrow(FeeException::class, $message);
})->with([
    'over the ₹50,500 outstanding' => [6000000, 'more than the outstanding ₹50,500.00'],
    'zero' => [0, 'more than zero'],
    'negative' => [-100, 'more than zero'],
]);

it('takes a part payment against the fine before principal', function (): void {
    expect(FeeMath::allocate([['id' => 7, 'principal' => 1000, 'fine' => 300]], 500))->toBe([['id' => 7, 'principal' => 200, 'fine' => 300]]);
});

it('computes the late fine with grace, a cap, and none on the due date', function (string $today, int $expected): void {
    expect(FeeMath::fine(1000, 3, 500000, Carbon::parse('2026-07-01'), Carbon::parse($today)))->toBe($expected);
})->with([
    'on the due date' => ['2026-07-01', 0],
    'inside grace' => ['2026-07-04', 0],
    'one day after grace' => ['2026-07-05', 1000],
    '50 days after grace' => ['2026-08-23', 50000],
    'capped' => ['2028-01-01', 500000],
    'before due' => ['2026-06-20', 0],
]);

it('splits without losing a paisa', function (): void {
    expect(FeeMath::split(100, [1, 1, 1]))->toBe([34, 33, 33])
        ->and(FeeMath::split(5000001, [5000, 5000]))->toBe([2500001, 2500000])
        ->and(array_sum(FeeMath::split(999_999, ['a' => 3333, 'b' => 3333, 'c' => 3334])))->toBe(999_999)
        ->and(FeeMath::split(0, [1, 2]))->toBe([0, 0]);
});

it('names Indian financial years April to March', function (): void {
    expect(ReceiptService::financialYear(Carbon::parse('2026-04-01')))->toBe('2026-27')
        ->and(ReceiptService::financialYear(Carbon::parse('2027-03-31')))->toBe('2026-27')
        ->and(ReceiptService::financialYear(Carbon::parse('2026-12-11')))->toBe('2026-27')
        ->and(ReceiptService::financialYear(Carbon::parse('2027-01-05')))->toBe('2026-27');
});
