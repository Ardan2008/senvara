<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

class Money
{
    /**
     * Maksimum DECIMAL(15,2), dalam satuan sen.
     */
    public const MAX_CENTS = '999999999999999';

    /**
     * Batas aman untuk input float agar tidak terkena
     * pembulatan presisi default PHP (precision=14).
     */
    public const MAX_SAFE_FLOAT = 100000000000.0;

    /**
     * Mengubah nominal desimal menjadi integer sen
     * tanpa menggunakan floating point.
     */
    public static function toCents(string|int|float $amount): BigInteger
    {
        if (is_float($amount)) {
            if (! is_finite($amount) || abs($amount) >= self::MAX_SAFE_FLOAT) {
                throw new InvalidArgumentException(
                    'Floating-point monetary amount cannot guarantee precision.'
                );
            }
        }

        $amount = (string) $amount;

        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw new InvalidArgumentException('Invalid monetary amount.');
        }

        $whole = ltrim($matches[1], '0');
        $whole = $whole === '' ? '0' : $whole;

        $fraction = str_pad($matches[2] ?? '', 2, '0');

        return BigInteger::of($whole.$fraction);
    }

    /**
     * Memformat integer sen menjadi nominal desimal.
     */
    public static function fromCents(BigInteger $cents): string
    {
        $value = $cents->toBase(10);

        $negative = str_starts_with($value, '-');

        if ($negative) {
            $value = substr($value, 1);
        }

        $value = ltrim($value, '0');
        $value = $value === '' ? '0' : $value;
        $value = str_pad($value, 3, '0', STR_PAD_LEFT);

        $whole = substr($value, 0, -2);
        $fraction = substr($value, -2);

        return ($negative && $value !== '000' ? '-' : '')
            .$whole.'.'.$fraction;
    }

    /**
     * Mengubah nominal bertanda (khusus hasil agregat SUM dari database)
     * menjadi integer sen menggunakan BigDecimal tanpa operasi float.
     *
     * - String harus memiliki paling banyak 2 angka desimal (tanpa pembulatan diam-diam).
     * - Float dibatasi MAX_SAFE_FLOAT dan boleh dinormalisasi ke 2 desimal
     *   untuk membersihkan floating-point drift dari agregat SQLite.
     */
    public static function toSignedCents(string|int|float|null $amount): BigInteger
    {
        if ($amount === null || $amount === '') {
            return BigInteger::of('0');
        }

        if (is_int($amount)) {
            return BigInteger::of($amount)->multipliedBy(100);
        }

        if (is_float($amount)) {
            if (! is_finite($amount) || abs($amount) >= self::MAX_SAFE_FLOAT) {
                throw new InvalidArgumentException(
                    'Floating-point monetary amount cannot guarantee precision.'
                );
            }

            return BigDecimal::of((string) $amount)
                ->toScale(2, RoundingMode::HALF_UP)
                ->multipliedBy(100)
                ->toBigInteger();
        }

        if (! preg_match('/^-?\d+(?:\.\d{1,2})?$/', $amount)) {
            throw new InvalidArgumentException('Invalid monetary amount.');
        }

        return BigDecimal::of($amount)
            ->toScale(2, RoundingMode::UNNECESSARY)
            ->multipliedBy(100)
            ->toBigInteger();
    }

    /**
     * Memastikan nominal tidak melebihi DECIMAL(15,2).
     */
    public static function exceedsMaximum(BigInteger $cents): bool
    {
        return $cents->abs()->compareTo(
            BigInteger::of(self::MAX_CENTS)
        ) > 0;
    }
}
