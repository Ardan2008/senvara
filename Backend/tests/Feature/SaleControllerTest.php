<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class SaleControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(
        User $user,
        string $name,
        string $sku,
        string|int|float $cost,
        string|int|float $price,
        int $stock = 10
    ) {
        return $user->products()->create([
            'name' => $name,
            'sku' => $sku,
            'description' => 'Test product.',
            'cost_price' => $cost,
            'selling_price' => $price,
            'stock' => $stock,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'is_active' => true,
        ]);
    }

    private function createSale(User $user, array $payload)
    {
        $token = JWTAuth::fromUser($user);

        return $this->withToken($token)
            ->postJson('/api/sales', $payload);
    }

    private function toCents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public function test_sale_date_validation_accepts_historical_and_future_dates_and_defaults_to_jakarta_now(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:15:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $product = $this->createProduct($user, 'Date Product', 'DATE-001', 5, 10, 5);

        $historical = $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'sold_at' => '2020-01-02 03:04:05',
        ]);
        $historical->assertCreated()
            ->assertJsonPath('data.sold_at', '2020-01-01T20:04:05.000000Z');

        $future = $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'sold_at' => '2030-01-02 03:04:05',
        ]);
        $future->assertCreated()
            ->assertJsonPath('data.sold_at', '2030-01-01T20:04:05.000000Z');

        $defaulted = $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'sold_at' => null,
        ]);
        $defaulted->assertCreated()
            ->assertJsonPath('data.sold_at', '2026-12-21T03:15:00.000000Z');
    }

    public function test_sale_rejects_an_impossible_sold_at_date_without_changing_stock(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct($user, 'Date Product', 'DATE-INVALID', 5, 10, 3);

        $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'sold_at' => '2026-02-30 12:00:00',
        ])->assertUnprocessable()->assertJsonValidationErrors('sold_at');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 3]);
        $this->assertDatabaseMissing('sales', ['user_id' => $user->id]);
    }

    public function test_sale_discount_is_allocated_correctly_to_items(): void
    {
        $user = User::factory()->create();

        $productA = $this->createProduct(
            $user,
            'Product A',
            'TEST-A',
            50,
            100
        );

        $productB = $this->createProduct(
            $user,
            'Product B',
            'TEST-B',
            100,
            200
        );

        $response = $this->createSale($user, [
            'items' => [
                [
                    'product_id' => $productA->id,
                    'quantity' => 1,
                ],
                [
                    'product_id' => $productB->id,
                    'quantity' => 1,
                ],
            ],
            'discount' => 10,
            'payment_method' => 'cash',
        ]);

        $response->assertCreated();

        $sale = $response->json('data');
        $items = collect($sale['items']);

        // Total diskon item harus sama dengan diskon transaksi.
        $totalItemDiscount = $items->sum(
            fn ($item) => $this->toCents($item['discount_amount'])
        );

        $this->assertSame(
            $this->toCents($sale['discount']),
            $totalItemDiscount
        );

        // Total laba item harus sama dengan laba transaksi.
        $totalItemProfit = $items->sum(
            fn ($item) => $this->toCents($item['gross_profit'])
        );

        $this->assertSame(
            $this->toCents($sale['gross_profit']),
            $totalItemProfit
        );

        $this->assertSame('290.00', $sale['total']);
        $this->assertSame('150.00', $sale['total_cost']);
        $this->assertSame('140.00', $sale['gross_profit']);

        // Diskon proporsional: 3.33 dan 6.67.
        $this->assertSame('3.33', $items[0]['discount_amount']);
        $this->assertSame('6.67', $items[1]['discount_amount']);

        // Stok harus berkurang sesuai jumlah terjual.
        $this->assertDatabaseHas('products', [
            'id' => $productA->id,
            'stock' => 9,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $productB->id,
            'stock' => 9,
        ]);
    }

    public function test_discount_rounding_remainder_is_allocated_correctly(): void
    {
        $user = User::factory()->create();

        $productA = $this->createProduct(
            $user,
            'Small Product A',
            'ROUND-A',
            0,
            0.01
        );

        $productB = $this->createProduct(
            $user,
            'Small Product B',
            'ROUND-B',
            0,
            0.02
        );

        $response = $this->createSale($user, [
            'items' => [
                [
                    'product_id' => $productA->id,
                    'quantity' => 1,
                ],
                [
                    'product_id' => $productB->id,
                    'quantity' => 1,
                ],
            ],
            'discount' => 0.01,
        ]);

        $response->assertCreated();

        $items = collect($response->json('data.items'));

        // Sisa pembulatan diberikan kepada item
        // dengan pecahan terbesar.
        $this->assertSame('0.00', $items[0]['discount_amount']);
        $this->assertSame('0.01', $items[1]['discount_amount']);

        $this->assertSame(
            1,
            $items->sum(
                fn ($item) => $this->toCents($item['discount_amount'])
            )
        );

        $this->assertSame(
            2,
            $items->sum(
                fn ($item) => $this->toCents($item['gross_profit'])
            )
        );
    }

    public function test_sale_without_discount_keeps_correct_item_profit(): void
    {
        $user = User::factory()->create();

        $product = $this->createProduct(
            $user,
            'Regular Product',
            'REGULAR-001',
            9000,
            18000
        );

        $response = $this->createSale($user, [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertCreated();

        $sale = $response->json('data');
        $item = $sale['items'][0];

        $this->assertSame('0.00', $item['discount_amount']);
        $this->assertSame('18000.00', $item['gross_profit']);
        $this->assertSame('18000.00', $sale['gross_profit']);

        $this->assertSame(
            $this->toCents($sale['gross_profit']),
            $this->toCents($item['gross_profit'])
        );
    }

    public function test_sale_accepts_quantity_of_10000_units(): void
    {
        $user = User::factory()->create();

        $product = $this->createProduct(
            $user,
            'Bulk Product',
            'BULK-001',
            1,
            2,
            10000
        );

        $response = $this->createSale($user, [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 10000,
                ],
            ],
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 0,
        ]);
    }

    public function test_sale_rejects_quantity_above_10000_units(): void
    {
        $user = User::factory()->create();

        $product = $this->createProduct(
            $user,
            'Bulk Product',
            'BULK-002',
            1,
            2,
            10001
        );

        $response = $this->createSale($user, [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 10001,
                ],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity']);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 10001,
        ]);
    }

    public function test_sale_rejects_item_subtotal_exceeding_decimal_limit(): void
    {
        $user = User::factory()->create();

        $product = $this->createProduct(
            $user,
            'Maximum Price Product',
            'MAX-PRICE-001',
            '0.00',
            '9999999999999.99',
            2
        );

        $response = $this->createSale($user, [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 2,
        ]);

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_sale_rejects_item_cost_exceeding_decimal_limit(): void
    {
        $user = User::factory()->create();

        $product = $this->createProduct(
            $user,
            'Maximum Cost Product',
            'MAX-COST-001',
            '9999999999999.99',
            '1.00',
            2
        );

        $response = $this->createSale($user, [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 2,
        ]);

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_sale_rejects_aggregate_subtotal_exceeding_decimal_limit(): void
    {
        $user = User::factory()->create();

        $productA = $this->createProduct(
            $user,
            'Aggregate Product A',
            'AGGREGATE-A',
            '0.00',
            '6000000000000.00',
            1
        );

        $productB = $this->createProduct(
            $user,
            'Aggregate Product B',
            'AGGREGATE-B',
            '0.00',
            '6000000000000.00',
            1
        );

        $response = $this->createSale($user, [
            'items' => [
                [
                    'product_id' => $productA->id,
                    'quantity' => 1,
                ],
                [
                    'product_id' => $productB->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);

        $this->assertDatabaseHas('products', [
            'id' => $productA->id,
            'stock' => 1,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $productB->id,
            'stock' => 1,
        ]);

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_sale_accepts_100_line_items(): void
    {
        $user = User::factory()->create();
        $products = [];
        $itemsPayload = [];

        for ($i = 1; $i <= 100; $i++) {
            $product = $this->createProduct(
                $user,
                "Item {$i}",
                "SKU-100-{$i}",
                10,
                20,
                5
            );
            $products[] = $product;
            $itemsPayload[] = [
                'product_id' => $product->id,
                'quantity' => 1,
            ];
        }

        $response = $this->createSale($user, [
            'items' => $itemsPayload,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total', '2000.00')
            ->assertJsonPath('data.total_cost', '1000.00')
            ->assertJsonPath('data.gross_profit', '1000.00');

        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 100);

        foreach ($products as $product) {
            $this->assertDatabaseHas('products', [
                'id' => $product->id,
                'stock' => 4,
            ]);
        }
    }

    public function test_sale_rejects_101_line_items_and_preserves_stock(): void
    {
        $user = User::factory()->create();
        $products = [];
        $itemsPayload = [];

        for ($i = 1; $i <= 101; $i++) {
            $product = $this->createProduct(
                $user,
                "Item {$i}",
                "SKU-101-{$i}",
                10,
                20,
                5
            );
            $products[] = $product;
            $itemsPayload[] = [
                'product_id' => $product->id,
                'quantity' => 1,
            ];
        }

        $response = $this->createSale($user, [
            'items' => $itemsPayload,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);

        foreach ($products as $product) {
            $this->assertDatabaseHas('products', [
                'id' => $product->id,
                'stock' => 5,
            ]);
        }
    }

    public function test_sale_accepts_normal_discount_as_string_and_json_number(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct($user, 'Regular Item', 'DISC-NORM-001', '50.00', '200.00', 10);

        $stringResponse = $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'discount' => '25.50',
        ]);

        $stringResponse->assertCreated()
            ->assertJsonPath('data.discount', '25.50')
            ->assertJsonPath('data.total', '174.50')
            ->assertJsonPath('data.gross_profit', '124.50');

        $this->assertDatabaseHas('sales', [
            'id' => $stringResponse->json('data.id'),
            'discount' => '25.50',
            'total' => '174.50',
            'gross_profit' => '124.50',
        ]);

        $numberResponse = $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'discount' => 25.5,
        ]);

        $numberResponse->assertCreated()
            ->assertJsonPath('data.discount', '25.50')
            ->assertJsonPath('data.total', '174.50')
            ->assertJsonPath('data.gross_profit', '124.50');

        $this->assertDatabaseHas('sales', [
            'id' => $numberResponse->json('data.id'),
            'discount' => '25.50',
            'total' => '174.50',
            'gross_profit' => '124.50',
        ]);
    }

    public function test_sale_preserves_precision_for_large_discount_as_string(): void
    {
        $user = User::factory()->create();

        // SQLite menyimpan nilai integer besar secara eksak (bukan real float),
        // sehingga subtotal 9999999999999.99 dibentuk dari kombinasi integer + 0.99.
        $productA = $this->createProduct($user, 'High Value A', 'DISC-HIGH-A', '1000', '5000000000000', 5);
        $productB = $this->createProduct($user, 'High Value B', 'DISC-HIGH-B', '0', '4999999999999', 5);
        $productC = $this->createProduct($user, 'High Value C', 'DISC-HIGH-C', '0', '0.99', 5);

        $salesInsertBindings = [];
        DB::listen(function ($query) use (&$salesInsertBindings) {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'insert into "sales"')
                || str_starts_with(strtolower(ltrim($query->sql)), 'insert into `sales`')
            ) {
                $salesInsertBindings[] = $query->bindings;
            }
        });

        $responseOne = $this->createSale($user, [
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 1],
                ['product_id' => $productB->id, 'quantity' => 1],
                ['product_id' => $productC->id, 'quantity' => 1],
            ],
            'discount' => '9000000000000.15',
        ]);

        $responseOne->assertCreated();

        // Pastikan binding exact string yang dikirim ke DB tanpa pembulatan float.
        $this->assertNotEmpty($salesInsertBindings);
        $this->assertContains('9999999999999.99', $salesInsertBindings[0]);
        $this->assertContains('9000000000000.15', $salesInsertBindings[0]);
        $this->assertContains('999999999999.84', $salesInsertBindings[0]);
        $this->assertContains('1000.00', $salesInsertBindings[0]);
        $this->assertContains('999999998999.84', $salesInsertBindings[0]);

        $responseMax = $this->createSale($user, [
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 1],
                ['product_id' => $productB->id, 'quantity' => 1],
                ['product_id' => $productC->id, 'quantity' => 1],
            ],
            'discount' => '9999999999999.99',
        ]);

        $responseMax->assertCreated();

        $this->assertCount(2, $salesInsertBindings);
        $this->assertContains('9999999999999.99', $salesInsertBindings[1]);
        $this->assertContains('0.00', $salesInsertBindings[1]);
        $this->assertContains('1000.00', $salesInsertBindings[1]);
        $this->assertContains('-1000.00', $salesInsertBindings[1]);
    }

    public function test_sale_rejects_large_discount_sent_as_json_number(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct($user, 'High Value Item', 'DISC-FLOAT-001', '1000', '5000000000000', 5);
        $token = JWTAuth::fromUser($user);

        foreach (['9000000000000.15', '9999999999999.99'] as $rawDiscount) {
            $rawJson = sprintf(
                '{"items":[{"product_id":%d,"quantity":1}],"discount":%s}',
                $product->id,
                $rawDiscount
            );

            $response = $this->call(
                'POST',
                '/api/sales',
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_ACCEPT' => 'application/json',
                    'HTTP_AUTHORIZATION' => "Bearer {$token}",
                ],
                $rawJson
            );

            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['discount']);
        }

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 5,
        ]);
    }

    public function test_sale_rejects_invalid_discount_decimals_and_limits(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct($user, 'Standard Item', 'DISC-INV-001', '50.00', '100.00', 5);

        // Lebih dari dua angka desimal.
        $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'discount' => '10.123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['discount']);

        // Melebihi subtotal.
        $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'discount' => '100.01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['discount']);

        // Melebihi batas DECIMAL(15,2).
        $this->createSale($user, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'discount' => '10000000000000.00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['discount']);

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 5,
        ]);
    }

    public function test_sale_item_preserves_snapshot_and_profit_when_product_is_updated(): void
    {
        $owner = User::factory()->create();
        $product = $this->createProduct(
            $owner,
            'Kopi Susu Original',
            'KOPI-ORIG-001',
            '9000.00',
            '18000.00',
            10
        );

        $createResponse = $this->createSale($owner, [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'discount' => '2000.00',
        ]);

        $createResponse->assertCreated();
        $saleId = $createResponse->json('data.id');
        $saleItemId = $createResponse->json('data.items.0.id');

        // Snapshot tersimpan saat transaksi dibuat.
        $this->assertDatabaseHas('sale_items', [
            'id' => $saleItemId,
            'sale_id' => $saleId,
            'product_id' => $product->id,
            'product_name' => 'Kopi Susu Original',
            'sku' => 'KOPI-ORIG-001',
            'cost_price' => '9000.00',
            'selling_price' => '18000.00',
            'quantity' => 2,
            'subtotal' => '36000.00',
            'discount_amount' => '2000.00',
            'total_cost' => '18000.00',
            'gross_profit' => '16000.00',
        ]);

        // Edit nama, SKU, harga modal, dan harga jual produk.
        $this->withToken(JWTAuth::fromUser($owner))
            ->putJson("/api/products/{$product->id}", [
                'name' => 'Kopi Susu Baru',
                'sku' => 'KOPI-NEW-999',
                'cost_price' => '12000.00',
                'selling_price' => '25000.00',
            ])
            ->assertOk();

        // Snapshot dan keuntungan historis tidak boleh berubah.
        $showResponse = $this->withToken(JWTAuth::fromUser($owner))
            ->getJson("/api/sales/{$saleId}");

        $showResponse->assertOk()
            ->assertJsonPath('data.subtotal', '36000.00')
            ->assertJsonPath('data.discount', '2000.00')
            ->assertJsonPath('data.total', '34000.00')
            ->assertJsonPath('data.total_cost', '18000.00')
            ->assertJsonPath('data.gross_profit', '16000.00')
            ->assertJsonPath('data.items.0.product_name', 'Kopi Susu Original')
            ->assertJsonPath('data.items.0.sku', 'KOPI-ORIG-001')
            ->assertJsonPath('data.items.0.cost_price', '9000.00')
            ->assertJsonPath('data.items.0.selling_price', '18000.00')
            ->assertJsonPath('data.items.0.discount_amount', '2000.00')
            ->assertJsonPath('data.items.0.total_cost', '18000.00')
            ->assertJsonPath('data.items.0.gross_profit', '16000.00');
    }

    public function test_sale_item_history_remains_intact_when_product_is_deleted(): void
    {
        $owner = User::factory()->create();
        $product = $this->createProduct(
            $owner,
            'Roti Bakar Keju',
            'ROTI-001',
            '6000.00',
            '12000.00',
            10
        );

        $createResponse = $this->createSale($owner, [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'discount' => '1000.00',
        ]);

        $createResponse->assertCreated();
        $saleId = $createResponse->json('data.id');
        $saleItemId = $createResponse->json('data.items.0.id');

        // Hapus produk melalui API.
        $this->withToken(JWTAuth::fromUser($owner))
            ->deleteJson("/api/products/{$product->id}")
            ->assertOk();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);

        // Foreign key product_id menjadi null, namun snapshot tetap utuh.
        $this->assertDatabaseHas('sale_items', [
            'id' => $saleItemId,
            'sale_id' => $saleId,
            'product_id' => null,
            'product_name' => 'Roti Bakar Keju',
            'sku' => 'ROTI-001',
            'cost_price' => '6000.00',
            'selling_price' => '12000.00',
            'quantity' => 3,
            'subtotal' => '36000.00',
            'discount_amount' => '1000.00',
            'total_cost' => '18000.00',
            'gross_profit' => '17000.00',
        ]);

        // Relasi Sale->items dan endpoint detail transaksi tetap mengembalikan histori.
        $showResponse = $this->withToken(JWTAuth::fromUser($owner))
            ->getJson("/api/sales/{$saleId}");

        $showResponse->assertOk()
            ->assertJsonPath('data.total', '35000.00')
            ->assertJsonPath('data.gross_profit', '17000.00')
            ->assertJsonPath('data.items.0.product_id', null)
            ->assertJsonPath('data.items.0.product_name', 'Roti Bakar Keju')
            ->assertJsonPath('data.items.0.sku', 'ROTI-001')
            ->assertJsonPath('data.items.0.gross_profit', '17000.00');
    }

    public function test_multi_item_discounted_sale_preserves_snapshots_and_discount_allocation_after_changes(): void
    {
        $owner = User::factory()->create();
        $productA = $this->createProduct($owner, 'Teh Tarik', 'TEH-001', '50.00', '100.00', 10);
        $productB = $this->createProduct($owner, 'Matcha Latte', 'MATCHA-001', '100.00', '200.00', 10);

        $createResponse = $this->createSale($owner, [
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 1],
                ['product_id' => $productB->id, 'quantity' => 1],
            ],
            'discount' => '10.00',
        ]);

        $createResponse->assertCreated();
        $saleId = $createResponse->json('data.id');

        // Edit produk A dan hapus produk B.
        $token = JWTAuth::fromUser($owner);
        $this->withToken($token)->putJson("/api/products/{$productA->id}", [
            'name' => 'Teh Tarik Premium',
            'sku' => 'TEH-NEW',
            'cost_price' => '80.00',
            'selling_price' => '150.00',
        ])->assertOk();

        $this->withToken($token)->deleteJson("/api/products/{$productB->id}")->assertOk();

        $showResponse = $this->withToken($token)->getJson("/api/sales/{$saleId}");
        $showResponse->assertOk()
            ->assertJsonPath('data.subtotal', '300.00')
            ->assertJsonPath('data.discount', '10.00')
            ->assertJsonPath('data.total', '290.00')
            ->assertJsonPath('data.total_cost', '150.00')
            ->assertJsonPath('data.gross_profit', '140.00');

        $items = $showResponse->json('data.items');
        $this->assertCount(2, $items);

        $this->assertSame('Teh Tarik', $items[0]['product_name']);
        $this->assertSame('TEH-001', $items[0]['sku']);
        $this->assertSame('3.33', $items[0]['discount_amount']);
        $this->assertSame('46.67', $items[0]['gross_profit']);

        $this->assertNull($items[1]['product_id']);
        $this->assertSame('Matcha Latte', $items[1]['product_name']);
        $this->assertSame('MATCHA-001', $items[1]['sku']);
        $this->assertSame('6.67', $items[1]['discount_amount']);
        $this->assertSame('93.33', $items[1]['gross_profit']);
    }

    public function test_sale_snapshot_is_isolated_by_owner(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();

        $productA = $this->createProduct($ownerA, 'Produk Rahasia A', 'SEC-A-001', '5000.00', '10000.00', 5);

        $saleId = $this->createSale($ownerA, [
            'items' => [['product_id' => $productA->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $tokenB = JWTAuth::fromUser($ownerB);

        $this->withToken($tokenB)
            ->getJson("/api/sales/{$saleId}")
            ->assertNotFound();

        $this->withToken($tokenB)
            ->getJson('/api/sales')
            ->assertOk()
            ->assertJsonPath('data.total', 0);
    }
}
