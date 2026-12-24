<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class DiscountBackfillMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_matches_sale_controller_integer_allocation_and_is_repeatable(): void
    {
        $owner = User::factory()->create();
        $cases = [
            // Tanpa diskon: gross profit lama harus tetap utuh.
            [
                'prices' => ['100.00'],
                'costs' => ['40.00'],
                'discount' => null,
            ],
            // Diskon terbagi rata secara proporsional.
            [
                'prices' => ['100.00', '200.00'],
                'costs' => ['50.00', '100.00'],
                'discount' => '30.00',
            ],
            // Pembagian menyisakan satu sen; item kedua punya remainder terbesar.
            [
                'prices' => ['0.01', '0.02'],
                'costs' => ['0.00', '0.00'],
                'discount' => '0.01',
            ],
            // Remainder sama: urutan item pertama menjadi tie-break.
            [
                'prices' => ['0.01', '0.01', '0.01'],
                'costs' => ['0.00', '0.00', '0.00'],
                'discount' => '0.01',
            ],
        ];

        $expected = [];

        foreach ($cases as $caseIndex => $case) {
            $items = [];

            foreach ($case['prices'] as $itemIndex => $price) {
                $product = $owner->products()->create([
                    'name' => "Backfill {$caseIndex}-{$itemIndex}",
                    'sku' => "BACKFILL-{$caseIndex}-{$itemIndex}",
                    'description' => 'Backfill regression fixture.',
                    'cost_price' => $case['costs'][$itemIndex],
                    'selling_price' => $price,
                    'stock' => 1,
                    'minimum_stock' => 0,
                    'unit' => 'pcs',
                    'is_active' => true,
                ]);
                $items[] = ['product_id' => $product->id, 'quantity' => 1];
            }

            $payload = ['items' => $items];
            if ($case['discount'] !== null) {
                $payload['discount'] = $case['discount'];
            }

            $response = $this->withToken(JWTAuth::fromUser($owner))
                ->postJson('/api/sales', $payload)
                ->assertCreated();

            $sale = $response->json('data');
            $expected[$sale['id']] = [
                'discount' => $sale['discount'],
                'items' => collect($sale['items'])->mapWithKeys(fn ($item) => [
                    $item['id'] => [
                        'discount_amount' => $item['discount_amount'],
                        'gross_profit' => $item['gross_profit'],
                    ],
                ])->all(),
            ];
        }

        // SQLite numeric affinity tidak merepresentasikan nilai ini sebagai decimal
        // string. Seed baris historis langsung agar backfill tetap diuji pada batas
        // DECIMAL tanpa melewati parser transaksi API.
        $timestamp = now();
        $largeSaleId = DB::table('sales')->insertGetId([
            'user_id' => $owner->id,
            'invoice_number' => 'BACKFILL-LARGE',
            'sold_at' => $timestamp,
            'subtotal' => '9999999999999.00',
            'discount' => '9999999999999.00',
            'total' => '0.00',
            'total_cost' => '0.00',
            'gross_profit' => '0.00',
            'payment_method' => 'cash',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $largeItemId = DB::table('sale_items')->insertGetId([
            'sale_id' => $largeSaleId,
            'product_id' => null,
            'product_name' => 'Maximum value fixture',
            'sku' => null,
            'cost_price' => '0.00',
            'selling_price' => '9999999999999.00',
            'quantity' => 1,
            'subtotal' => '9999999999999.00',
            'total_cost' => '0.00',
            'gross_profit' => '0.00',
            'discount_amount' => '0.00',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $expected[$largeSaleId] = [
            'discount' => '9999999999999.00',
            'items' => [$largeItemId => [
                'discount_amount' => '9999999999999.00',
                'gross_profit' => '0.00',
            ]],
        ];

        // Bentuk kondisi historis: kolom baru belum ada, tanpa menyentuh DB luar test.
        $migration = require database_path(
            'migrations/2026_12_19_110318_add_discount_amount_to_sale_items_table.php'
        );
        $migration->down();
        $migration->up();

        foreach ($expected as $saleId => $saleExpected) {
            $rows = DB::table('sale_items')
                ->where('sale_id', $saleId)
                ->orderBy('id')
                ->select('id')
                ->selectRaw('CAST(discount_amount AS CHAR) AS discount_amount')
                ->selectRaw('CAST(gross_profit AS CHAR) AS gross_profit')
                ->get();

            $discountTotalCents = 0;

            foreach ($rows as $row) {
                $this->assertSame(
                    $this->cents($saleExpected['items'][$row->id]['discount_amount']),
                    $this->cents((string) $row->discount_amount)
                );
                $this->assertSame(
                    $this->cents($saleExpected['items'][$row->id]['gross_profit']),
                    $this->cents((string) $row->gross_profit)
                );
                $discountTotalCents += $this->cents($row->discount_amount);
            }

            $this->assertSame($this->cents($saleExpected['discount']), $discountTotalCents);
        }

        // Retry setelah kolom ada harus menghitung hasil deterministik yang sama.
        $migration->up();
        foreach ($expected as $saleId => $saleExpected) {
            $rows = DB::table('sale_items')
                ->where('sale_id', $saleId)
                ->orderBy('id')
                ->select('id')
                ->selectRaw('CAST(discount_amount AS CHAR) AS discount_amount')
                ->selectRaw('CAST(gross_profit AS CHAR) AS gross_profit')
                ->get();

            foreach ($rows as $row) {
                $this->assertSame(
                    $this->cents($saleExpected['items'][$row->id]['discount_amount']),
                    $this->cents((string) $row->discount_amount)
                );
                $this->assertSame(
                    $this->cents($saleExpected['items'][$row->id]['gross_profit']),
                    $this->cents((string) $row->gross_profit)
                );
            }
        }
    }

    private function cents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');
        $fraction = substr(str_pad($fraction, 2, '0'), 0, 2);

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
