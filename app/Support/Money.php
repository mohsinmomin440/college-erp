<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable money value in integer paise (INR). Never use floats for money.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    private function __construct(public int $paise) {}

    public static function ofPaise(int $paise): self
    {
        return new self($paise);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Parse a rupee amount such as "1,234.5", "1234.50" or 1234 without float math.
     */
    public static function fromRupees(string|int $rupees): self
    {
        if (is_int($rupees)) {
            return new self($rupees * 100);
        }

        $value = str_replace([',', ' ', '₹'], '', trim($rupees));

        if (preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $value, $m) !== 1) {
            throw new InvalidArgumentException("Invalid rupee amount [{$rupees}].");
        }

        $paise = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return new self($m[1] === '-' ? -$paise : $paise);
    }

    public function add(self $other): self
    {
        return new self($this->paise + $other->paise);
    }

    public function subtract(self $other): self
    {
        return new self($this->paise - $other->paise);
    }

    public function multiply(int $factor): self
    {
        return new self($this->paise * $factor);
    }

    /**
     * Percentage of this amount, rounded half-up to the nearest paisa.
     * Basis points avoid floats: 1050 = 10.50%.
     */
    public function percentage(int $basisPoints): self
    {
        $raw = $this->paise * $basisPoints;
        $result = intdiv(abs($raw) + 5000, 10000);

        return new self($raw < 0 ? -$result : $result);
    }

    public function min(self $other): self
    {
        return $this->paise <= $other->paise ? $this : $other;
    }

    public function max(self $other): self
    {
        return $this->paise >= $other->paise ? $this : $other;
    }

    public function isZero(): bool
    {
        return $this->paise === 0;
    }

    public function isPositive(): bool
    {
        return $this->paise > 0;
    }

    public function isNegative(): bool
    {
        return $this->paise < 0;
    }

    public function equals(self $other): bool
    {
        return $this->paise === $other->paise;
    }

    public function greaterThan(self $other): bool
    {
        return $this->paise > $other->paise;
    }

    public function lessThan(self $other): bool
    {
        return $this->paise < $other->paise;
    }

    /** Plain decimal rupee string, e.g. "1234.50" (for forms, gateways, exports). */
    public function toDecimal(): string
    {
        $abs = abs($this->paise);

        return ($this->paise < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Indian grouping with symbol, e.g. "₹12,34,567.89". */
    public function format(bool $withSymbol = true): string
    {
        $abs = abs($this->paise);
        $rupees = (string) intdiv($abs, 100);
        $decimals = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        if (strlen($rupees) > 3) {
            $lastThree = substr($rupees, -3);
            $rest = substr($rupees, 0, -3);
            $rest = (string) preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $rupees = $rest.','.$lastThree;
        }

        $symbol = $withSymbol ? (string) config('erp.formats.currency_symbol', '₹') : '';

        return ($this->paise < 0 ? '-' : '').$symbol.$rupees.'.'.$decimals;
    }

    public function jsonSerialize(): int
    {
        return $this->paise;
    }

    public function __toString(): string
    {
        return $this->format();
    }
}
