<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable money value object (ADR-011).
 *
 * All amounts are integer minor units (paisa). PHP floats never touch money:
 * `1 PKR = 100 paisa`, and every operation stays in integer space.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    public const CURRENCY = 'PKR';

    private const MINOR_PER_UNIT = 100;

    /** Basis-point denominator: 100% === 10_000 bps. */
    private const BPS_DENOMINATOR = 10_000;

    private function __construct(public int $minor) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromPaisa(int $paisa): self
    {
        return new self($paisa);
    }

    /**
     * Parse a decimal rupee string such as "1250", "1250.5" or "1250.50".
     * Strings are required for anything user-supplied: floats cannot represent
     * paisa exactly and must never reach this class.
     */
    public static function fromRupees(string|int $rupees): self
    {
        $value = trim((string) $rupees);

        if (preg_match('/^(-)?(\d{1,15})(?:\.(\d{1,2}))?$/', $value, $m) !== 1) {
            throw new InvalidArgumentException("Invalid money amount: {$value}");
        }

        $sign = $m[1] === '-' ? -1 : 1;
        $whole = (int) $m[2];
        $fraction = str_pad($m[3] ?? '0', 2, '0');

        return new self($sign * (($whole * self::MINOR_PER_UNIT) + (int) $fraction));
    }

    public function add(self $other): self
    {
        return new self($this->minor + $other->minor);
    }

    public function subtract(self $other): self
    {
        return new self($this->minor - $other->minor);
    }

    public function multiply(int $factor): self
    {
        return new self($this->minor * $factor);
    }

    /**
     * Apply a percentage, rounded half-up to the nearest paisa.
     * Percentages accept up to two decimals ("7.5", "12.25").
     */
    public function percentage(string|int $percent): self
    {
        $value = trim((string) $percent);

        if (preg_match('/^(-)?(\d{1,3})(?:\.(\d{1,2}))?$/', $value, $m) !== 1) {
            throw new InvalidArgumentException("Invalid percentage: {$value}");
        }

        $sign = $m[1] === '-' ? -1 : 1;
        $basisPoints = ((int) $m[2] * 100) + (int) str_pad($m[3] ?? '0', 2, '0');

        return new self($sign * self::roundHalfUp($this->minor * $basisPoints, self::BPS_DENOMINATOR));
    }

    public function divide(int $divisor): self
    {
        if ($divisor === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }

        $product = $this->minor;
        $sign = ($product < 0) !== ($divisor < 0) ? -1 : 1;

        return new self($sign * self::roundHalfUp(abs($product), abs($divisor)));
    }

    public function abs(): self
    {
        return new self(abs($this->minor));
    }

    public function negate(): self
    {
        return new self(-$this->minor);
    }

    public function equals(self $other): bool
    {
        return $this->minor === $other->minor;
    }

    public function greaterThan(self $other): bool
    {
        return $this->minor > $other->minor;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->minor >= $other->minor;
    }

    public function lessThan(self $other): bool
    {
        return $this->minor < $other->minor;
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    public function isPositive(): bool
    {
        return $this->minor > 0;
    }

    public function toPaisa(): int
    {
        return $this->minor;
    }

    /** Decimal string without separators, e.g. "1250.50". Never a float. */
    public function toDecimalString(): string
    {
        $sign = $this->minor < 0 ? '-' : '';
        $abs = abs($this->minor);
        $fraction = str_pad((string) ($abs % self::MINOR_PER_UNIT), 2, '0', STR_PAD_LEFT);

        return $sign.intdiv($abs, self::MINOR_PER_UNIT).'.'.$fraction;
    }

    /** Presentation format, e.g. "Rs 1,234.50". */
    public function format(string $symbol = 'Rs'): string
    {
        $sign = $this->minor < 0 ? '-' : '';
        $abs = abs($this->minor);
        $whole = number_format(intdiv($abs, self::MINOR_PER_UNIT));
        $fraction = str_pad((string) ($abs % self::MINOR_PER_UNIT), 2, '0', STR_PAD_LEFT);

        return "{$sign}{$symbol} {$whole}.{$fraction}";
    }

    public function __toString(): string
    {
        return $this->format();
    }

    /** @return array{minor: int, currency: string} */
    public function jsonSerialize(): array
    {
        return ['minor' => $this->minor, 'currency' => self::CURRENCY];
    }

    private static function roundHalfUp(int $numerator, int $divisor): int
    {
        $quotient = intdiv($numerator, $divisor);
        $remainder = $numerator % $divisor;

        return $remainder * 2 >= $divisor ? $quotient + 1 : $quotient;
    }
}
