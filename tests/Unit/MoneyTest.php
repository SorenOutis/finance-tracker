<?php

namespace Tests\Unit;

use App\Services\Finance\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_string_amounts_round_half_up_without_float_error(): void
    {
        $this->assertSame(101, Money::toCents('1.005'));
        $this->assertSame(100, Money::toCents('1.004'));
        $this->assertSame(123, Money::toCents('1.234'));
        $this->assertSame(124, Money::toCents('1.235'));
    }

    public function test_cent_arithmetic_avoids_classic_float_drift(): void
    {
        $this->assertSame(30, Money::toCents(0.1) + Money::toCents(0.2));
        $this->assertSame(30, Money::toCents('0.1') + Money::toCents('0.2'));
        $this->assertSame(Money::toCents('0.3'), Money::toCents('0.1') + Money::toCents('0.2'));
    }

    public function test_negative_amounts_round_away_from_zero(): void
    {
        $this->assertSame(-101, Money::toCents('-1.005'));
        $this->assertSame(-150, Money::toCents('-1.5'));
    }

    public function test_large_amounts_stay_exact(): void
    {
        $this->assertSame(9999999999999, Money::toCents('99999999999.99'));
        $this->assertSame(9999999999999, Money::toCents(99999999999.99));
        $this->assertEqualsWithDelta(
            99999999999.99,
            Money::fromCents(9999999999999),
            0.0001,
        );
    }

    public function test_thousand_separators_and_blank_values(): void
    {
        $this->assertSame(123456789, Money::toCents('1,234,567.89'));
        $this->assertSame(0, Money::toCents(null));
        $this->assertSame(0, Money::toCents(''));
        $this->assertSame(0, Money::toCents('0'));
    }

    public function test_zero_decimal_currencies_format_without_minor_units(): void
    {
        $this->assertSame(0, Money::decimals('JPY'));
        $this->assertSame(2, Money::decimals('PHP'));
        $this->assertSame('¥1,235', Money::formatIn(1235, 'JPY'));
        $this->assertSame('₱1,234.50', Money::formatIn(1234.5, 'PHP'));
    }
}
