<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_to_signed_cents_accepts_valid_decimal_strings(): void
    {
        $cents = Money::toSignedCents('100.10');
        $this->assertSame('10010', $cents->toBase(10));
        $this->assertSame('100.10', Money::fromCents($cents));

        $negativeCents = Money::toSignedCents('-50.50');
        $this->assertSame('-5050', $negativeCents->toBase(10));
        $this->assertSame('-50.50', Money::fromCents($negativeCents));

        $zeroCents = Money::toSignedCents('-0.00');
        $this->assertSame('0', $zeroCents->toBase(10));
        $this->assertSame('0.00', Money::fromCents($zeroCents));
    }

    public function test_to_signed_cents_rejects_strings_with_more_than_two_decimals(): void
    {
        foreach (['100.123', '-100.123', '0.001', '-0.001'] as $invalid) {
            try {
                Money::toSignedCents($invalid);
                $this->fail("Expected InvalidArgumentException for {$invalid}");
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Invalid monetary amount.', $e->getMessage());
            }
        }
    }

    public function test_to_signed_cents_normalizes_safe_float_drift(): void
    {
        $driftOne = Money::toSignedCents(0.1 + 0.2);
        $this->assertSame('30', $driftOne->toBase(10));
        $this->assertSame('0.30', Money::fromCents($driftOne));

        $driftTwo = Money::toSignedCents(18000.30 - 15000.20);
        $this->assertSame('300010', $driftTwo->toBase(10));
        $this->assertSame('3000.10', Money::fromCents($driftTwo));
    }

    public function test_to_signed_cents_rejects_unsafe_inf_and_nan_floats(): void
    {
        $unsafeFloats = [
            Money::MAX_SAFE_FLOAT,
            -Money::MAX_SAFE_FLOAT,
            9999999999999.99,
            -9999999999999.99,
            INF,
            -INF,
            NAN,
        ];

        foreach ($unsafeFloats as $float) {
            try {
                Money::toSignedCents($float);
                $this->fail('Expected InvalidArgumentException for unsafe float.');
            } catch (InvalidArgumentException $e) {
                $this->assertSame(
                    'Floating-point monetary amount cannot guarantee precision.',
                    $e->getMessage()
                );
            }
        }
    }

    public function test_to_signed_cents_handles_null_empty_and_integers(): void
    {
        $this->assertSame('0.00', Money::fromCents(Money::toSignedCents(null)));
        $this->assertSame('0.00', Money::fromCents(Money::toSignedCents('')));
        $this->assertSame('0.00', Money::fromCents(Money::toSignedCents(0)));
        $this->assertSame('250.00', Money::fromCents(Money::toSignedCents(250)));
        $this->assertSame('-250.00', Money::fromCents(Money::toSignedCents(-250)));
    }

    public function test_to_signed_cents_preserves_maximum_decimal_15_2_strings(): void
    {
        $max = Money::toSignedCents('9999999999999.99');
        $this->assertSame('999999999999999', $max->toBase(10));
        $this->assertSame('9999999999999.99', Money::fromCents($max));

        $min = Money::toSignedCents('-9999999999999.99');
        $this->assertSame('-999999999999999', $min->toBase(10));
        $this->assertSame('-9999999999999.99', Money::fromCents($min));
    }
}
