<?php

use Brick\Math\BigInteger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sale_items', 'discount_amount')) {
            Schema::table('sale_items', function (Blueprint $table) {
                $table->decimal('discount_amount', 15, 2)
                    ->default(0)
                    ->after('subtotal');
            });
        }

        // Perbaiki alokasi diskon untuk transaksi yang sudah ada.
        $sales = DB::table('sales')
            ->where('discount', '>', 0)
            ->orderBy('id')
            ->select('id')
            ->selectRaw('CAST(discount AS CHAR) AS discount_decimal')
            ->cursor();

        foreach ($sales as $sale) {
            $discountCents = $this->toCents($sale->discount_decimal);

            if ($discountCents->compareTo(self::maximumCents()) > 0) {
                throw new InvalidArgumentException('Backfill discount exceeds DECIMAL(15,2).');
            }

            $itemsQuery = DB::table('sale_items')
                ->where('sale_id', $sale->id)
                ->orderBy('id')
                ->select('id')
                ->selectRaw('CAST(subtotal AS CHAR) AS subtotal_decimal')
                ->selectRaw('CAST(total_cost AS CHAR) AS total_cost_decimal');

            $items = [];
            $totalSubtotalCents = BigInteger::of(0);

            foreach ($itemsQuery->cursor() as $item) {
                $subtotalCents = $this->toCents($item->subtotal_decimal);
                $costCents = $this->toCents($item->total_cost_decimal);

                if (
                    $subtotalCents->compareTo(self::maximumCents()) > 0 ||
                    $costCents->compareTo(self::maximumCents()) > 0
                ) {
                    throw new InvalidArgumentException('Backfill item amount exceeds DECIMAL(15,2).');
                }

                $items[] = [
                    'id' => $item->id,
                    'subtotal' => $subtotalCents,
                    'cost' => $costCents,
                ];
                $totalSubtotalCents = $totalSubtotalCents->plus($subtotalCents);
            }

            if ($items === []) {
                continue;
            }

            if ($totalSubtotalCents->compareTo(0) <= 0) {
                throw new InvalidArgumentException('Backfill sale has a discount but no positive item subtotal.');
            }

            $allocations = [];
            $allocatedCents = BigInteger::of(0);

            if ($discountCents->compareTo($totalSubtotalCents) > 0) {
                throw new InvalidArgumentException('Backfill discount exceeds sale item subtotal.');
            }

            foreach ($items as $index => $item) {
                $numerator = $discountCents->multipliedBy($item['subtotal']);
                $baseShare = $numerator->quotient($totalSubtotalCents);
                $remainder = $numerator->remainder($totalSubtotalCents);

                $allocations[] = [
                    'id' => $item['id'],
                    'discount' => $baseShare,
                    'remainder' => $remainder,
                    'subtotal' => $item['subtotal'],
                    'cost' => $item['cost'],
                    'index' => $index,
                ];

                $allocatedCents = $allocatedCents->plus($baseShare);
            }

            // Bagikan sisa pembulatan berdasarkan pecahan terbesar.
            usort($allocations, function ($a, $b) {
                $comparison = $b['remainder']->compareTo($a['remainder']);

                return $comparison !== 0
                    ? $comparison
                    : $a['index'] <=> $b['index'];
            });

            $remainingCents = $discountCents->minus($allocatedCents);

            if (
                $remainingCents->compareTo(0) < 0 ||
                $remainingCents->compareTo(count($allocations)) >= 0
            ) {
                throw new InvalidArgumentException('Backfill discount remainder is invalid.');
            }

            for ($i = 0; $i < $remainingCents->toInt(); $i++) {
                $allocations[$i]['discount'] = $allocations[$i]['discount']->plus(1);
            }

            foreach ($allocations as $allocation) {
                $discount = $allocation['discount'];
                $grossProfit = $allocation['subtotal']
                    ->minus($discount)
                    ->minus($allocation['cost']);

                DB::table('sale_items')
                    ->where('id', $allocation['id'])
                    ->update([
                        'discount_amount' => $this->formatCents($discount),
                        'gross_profit' => $this->formatCents($grossProfit),
                    ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('discount_amount');
        });
    }

    private function toCents(mixed $amount): BigInteger
    {
        if (! is_string($amount) && ! is_int($amount)) {
            throw new InvalidArgumentException('Backfill encountered an invalid decimal value.');
        }

        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/D', (string) $amount, $matches)) {
            throw new InvalidArgumentException('Backfill encountered an invalid decimal value.');
        }

        $whole = BigInteger::of($matches[1]);
        $fraction = BigInteger::of(str_pad($matches[2] ?? '', 2, '0'));

        return $whole->multipliedBy(100)->plus($fraction);
    }

    private function formatCents(BigInteger $cents): string
    {
        $negative = $cents->compareTo(0) < 0;
        $absolute = $cents->abs();
        $whole = $absolute->quotient(100)->toBase(10);
        $fraction = str_pad($absolute->remainder(100)->toBase(10), 2, '0', STR_PAD_LEFT);

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }

    private static function maximumCents(): BigInteger
    {
        return BigInteger::of('999999999999999');
    }
};
