<?php

declare(strict_types=1);

namespace App\Services\Fees;

use App\Exceptions\Domain\FeeException;
use App\Support\Money;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Pure fee arithmetic in integer paise (unit-tested, no database):
 * splitting by weights, fine calculation and payment allocation.
 */
final class FeeMath
{
    /**
     * Split $total by $weights with the largest-remainder method: shares are
     * proportional, never negative, and always add up to exactly $total.
     *
     * @param  array<int|string, int>  $weights
     * @return array<int|string, int> same keys
     */
    public static function split(int $total, array $weights): array
    {
        $sum = array_sum($weights);

        if ($total < 0 || $sum <= 0 || min($weights) < 0) {
            throw new InvalidArgumentException('Split needs a non-negative total and positive weights.');
        }

        $shares = [];
        $remainders = [];

        foreach ($weights as $key => $weight) {
            $shares[$key] = intdiv($total * $weight, $sum);
            $remainders[$key] = ($total * $weight) % $sum;
        }

        $left = $total - array_sum($shares);
        arsort($remainders); // stable for equal remainders: earlier keys first

        foreach (array_keys($remainders) as $key) {
            if ($left-- <= 0) {
                break;
            }

            $shares[$key]++;
        }

        return $shares;
    }

    /**
     * Late fine for one installment (Module 9): min(max, max(0, days overdue − grace) × per day).
     * Paying on the due date is not overdue.
     */
    public static function fine(int $perDayPaise, int $graceDays, int $maxPaise, Carbon $dueDate, Carbon $today): int
    {
        $daysOverdue = (int) $dueDate->copy()->startOfDay()->diffInDays($today->copy()->startOfDay(), false);
        $fine = max(0, $daysOverdue - $graceDays) * $perDayPaise;

        return $maxPaise > 0 ? min($maxPaise, $fine) : $fine;
    }

    /**
     * Allocate a payment oldest installment first; within each, fine first and
     * then principal (Module 9, Appendix D). Rejects ≤ 0 and overpayment.
     *
     * @param  list<array{id: int, principal: int, fine: int}>  $dues  in due-date order
     * @return list<array{id: int, principal: int, fine: int}> only installments that receive something
     *
     * @throws FeeException
     */
    public static function allocate(array $dues, int $amount): array
    {
        $outstanding = array_sum(array_map(fn (array $d): int => $d['principal'] + $d['fine'], $dues));

        if ($amount <= 0) {
            throw new FeeException('The amount must be more than zero.');
        }

        if ($amount > $outstanding) {
            throw new FeeException('The amount is more than the outstanding '.Money::ofPaise($outstanding)->format().'.');
        }

        $result = [];

        foreach ($dues as $due) {
            if ($amount === 0) {
                break;
            }

            $fine = min($amount, $due['fine']);
            $amount -= $fine;
            $principal = min($amount, $due['principal']);
            $amount -= $principal;

            if ($fine + $principal > 0) {
                $result[] = ['id' => $due['id'], 'principal' => $principal, 'fine' => $fine];
            }
        }

        return $result;
    }
}
