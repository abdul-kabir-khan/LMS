<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public static function rupeeProvider(): array
    {
        return [
            'whole' => ['1250', 125000],
            'one decimal' => ['1250.5', 125050],
            'two decimals' => ['1250.50', 125050],
            'leading zero fraction' => ['0.05', 5],
            'zero' => ['0', 0],
            'negative' => ['-99.99', -9999],
        ];
    }

    #[DataProvider('rupeeProvider')]
    public function test_it_parses_rupee_strings_into_paisa(string $input, int $expected): void
    {
        $this->assertSame($expected, Money::fromRupees($input)->toPaisa());
    }

    public function test_it_rejects_malformed_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromRupees('12.345');
    }

    public function test_it_rejects_non_numeric_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromRupees('1,250');
    }

    public function test_addition_and_subtraction_are_exact(): void
    {
        $a = Money::fromRupees('0.10');
        $b = Money::fromRupees('0.20');

        $this->assertSame(30, $a->add($b)->toPaisa());
        $this->assertSame(10, $b->subtract($a)->toPaisa());
    }

    public function test_percentage_rounds_half_up_to_the_paisa(): void
    {
        // 1.01 PKR at 50% = 0.505 PKR = 50.5 paisa -> 51 paisa (half-up)
        $this->assertSame(51, Money::fromPaisa(101)->percentage('50')->toPaisa());

        // 999.99 at 12.5% = 124.99875 -> 125.00
        $this->assertSame(12500, Money::fromRupees('999.99')->percentage('12.5')->toPaisa());

        // Exactly half a paisa rounds up.
        $this->assertSame(1, Money::fromPaisa(1)->percentage('50')->toPaisa());
    }

    public function test_percentage_rejects_invalid_input(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromPaisa(100)->percentage('12.345');
    }

    public function test_it_formats_with_thousands_separators(): void
    {
        $this->assertSame('Rs 1,234.50', Money::fromRupees('1234.5')->format());
        $this->assertSame('-Rs 5.00', Money::fromRupees('-5')->format());
        $this->assertSame('Rs 0.05', Money::fromPaisa(5)->format());
    }

    public function test_decimal_string_never_uses_float_formatting(): void
    {
        $this->assertSame('1234.50', Money::fromRupees('1234.5')->toDecimalString());
        $this->assertSame('-0.07', Money::fromPaisa(-7)->toDecimalString());
    }

    public function test_comparisons_and_signs(): void
    {
        $zero = Money::zero();

        $this->assertTrue($zero->isZero());
        $this->assertTrue(Money::fromRupees('-1')->isNegative());
        $this->assertTrue(Money::fromRupees('1')->isPositive());
        $this->assertTrue(Money::fromRupees('10')->greaterThan(Money::fromRupees('9.99')));
        $this->assertTrue(Money::fromRupees('10')->lessThan(Money::fromRupees('10.01')));
        $this->assertTrue(Money::fromRupees('5')->equals(Money::fromPaisa(500)));
    }

    public function test_it_serialises_to_minor_units(): void
    {
        $this->assertSame(
            ['minor' => 123450, 'currency' => 'PKR'],
            Money::fromRupees('1234.50')->jsonSerialize(),
        );
    }
}
