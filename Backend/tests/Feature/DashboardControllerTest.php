<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\AI\BusinessToolsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createProduct(
        User $user,
        string $name,
        string $sku
    ): Product {
        return $user->products()->create([
            'name' => $name,
            'sku' => $sku,
            'description' => 'Dashboard test product.',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock' => 10,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'is_active' => true,
        ]);
    }

    private function createSaleWithItem(
        User $user,
        Product $product,
        string $invoice,
        int $quantity,
        float $discount,
        string $soldAt
    ): void {
        $subtotal = 100 * $quantity;
        $totalCost = 50 * $quantity;
        $total = $subtotal - $discount;
        $grossProfit = $total - $totalCost;

        $sale = $user->sales()->create([
            'invoice_number' => $invoice,
            'sold_at' => $soldAt,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
            'total_cost' => $totalCost,
            'gross_profit' => $grossProfit,
            'payment_method' => 'cash',
        ]);

        $sale->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'cost_price' => 50,
            'selling_price' => 100,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'total_cost' => $totalCost,
            'gross_profit' => $grossProfit,
        ]);
    }

    public function test_dashboard_calculates_sales_profit_and_last_day_expenses(): void
    {
        $user = User::factory()->create();

        $product = $this->createProduct(
            $user,
            'Kopi Susu',
            'KOPI-001'
        );

        $today = now()->toDateString();

        $this->createSaleWithItem(
            $user,
            $product,
            'DASH-SALE-001',
            2,
            10,
            $today.' 10:00:00'
        );

        $user->expenses()->create([
            'name' => 'Biaya Operasional',
            'category' => 'Operasional',
            'description' => 'Pengeluaran hari ini.',
            'amount' => 25,
            'expense_date' => $today,
            'payment_method' => 'cash',
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->getJson('/api/dashboard?period=today');

        $response->assertOk();

        $response->assertJsonPath('data.summary.total_sales', '190.00');
        $response->assertJsonPath('data.summary.total_transactions', 1);
        $response->assertJsonPath('data.summary.gross_profit', '90.00');
        $response->assertJsonPath('data.summary.total_expenses', '25.00');
        $response->assertJsonPath('data.summary.estimated_net_profit', '65.00');

        $dailySales = $response->json('data.daily_sales');
        $this->assertSame(1, $dailySales[0]['total_transactions']);
        $this->assertSame('190.00', $dailySales[0]['total_sales']);

        $topProducts = $response->json('data.top_products');
        $this->assertSame($product->id, $topProducts[0]['product_id']);
        $this->assertSame(2, $topProducts[0]['total_quantity']);
        $this->assertSame('190.00', $topProducts[0]['total_sales']);
    }

    public function test_dashboard_keeps_different_products_with_same_name_separate(): void
    {
        $user = User::factory()->create();

        $productA = $this->createProduct(
            $user,
            'Kopi Susu',
            'KOPI-A'
        );

        $productB = $this->createProduct(
            $user,
            'Kopi Susu',
            'KOPI-B'
        );

        $today = now()->toDateString();

        $this->createSaleWithItem(
            $user,
            $productA,
            'DASH-SALE-002',
            2,
            10,
            $today.' 10:00:00'
        );

        $this->createSaleWithItem(
            $user,
            $productB,
            'DASH-SALE-003',
            3,
            0,
            $today.' 11:00:00'
        );

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->getJson('/api/dashboard?period=today');

        $response->assertOk();

        $topProducts = $response->json('data.top_products');

        $this->assertCount(2, $topProducts);

        $this->assertEquals(
            ['KOPI-B', 'KOPI-A'],
            array_column($topProducts, 'sku')
        );

        $this->assertSame(
            [3, 2],
            array_column($topProducts, 'total_quantity')
        );

        $this->assertSame(
            ['300.00', '190.00'],
            array_column($topProducts, 'total_sales')
        );
    }

    public function test_dashboard_inventory_summary_excludes_inactive_products(): void
    {
        $user = User::factory()->create();

        // Active products: 1 in_stock, 1 low_stock, 1 out_of_stock.
        $user->products()->create([
            'name' => 'Aktif Aman',
            'sku' => 'DASH-ACT-IN',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock' => 20,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $user->products()->create([
            'name' => 'Aktif Rendah',
            'sku' => 'DASH-ACT-LOW',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock' => 3,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $user->products()->create([
            'name' => 'Aktif Habis',
            'sku' => 'DASH-ACT-OUT',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock' => 0,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        // Inactive products across all stock states must not be counted.
        $user->products()->create([
            'name' => 'Nonaktif Aman',
            'sku' => 'DASH-INACT-IN',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock' => 50,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => false,
        ]);

        $user->products()->create([
            'name' => 'Nonaktif Rendah',
            'sku' => 'DASH-INACT-LOW',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock' => 1,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => false,
        ]);

        $user->products()->create([
            'name' => 'Nonaktif Habis',
            'sku' => 'DASH-INACT-OUT',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock' => 0,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => false,
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->getJson('/api/dashboard?period=today');

        $response->assertOk()
            ->assertJsonPath('data.inventory.total_products', 3)
            ->assertJsonPath('data.inventory.low_stock', 1)
            ->assertJsonPath('data.inventory.out_of_stock', 1);
    }

    public function test_dashboard_estimated_net_profit_avoids_float_precision_artifacts(): void
    {
        $cases = [
            ['gross_profit' => '100.10', 'expenses' => '30.20', 'expected' => '69.90'],
            ['gross_profit' => '18000.30', 'expenses' => '15000.20', 'expected' => '3000.10'],
            ['gross_profit' => '50.25', 'expenses' => '100.75', 'expected' => '-50.50'],
            ['gross_profit' => '0.00', 'expenses' => '0.00', 'expected' => '0.00'],
        ];

        foreach ($cases as $index => $case) {

            /** @var User $user */
            $user = User::factory()->create();
            $today = now()->toDateString();

            $user->sales()->create([
                'invoice_number' => 'PREC-SALE-'.$index,
                'sold_at' => $today.' 10:00:00',
                'subtotal' => $case['gross_profit'],
                'discount' => '0.00',
                'total' => $case['gross_profit'],
                'total_cost' => '0.00',
                'gross_profit' => $case['gross_profit'],
                'payment_method' => 'cash',
            ]);

            if ($case['expenses'] !== '0.00') {
                $user->expenses()->create([
                    'name' => 'Expense '.$index,
                    'category' => 'Operasional',
                    'amount' => $case['expenses'],
                    'expense_date' => $today,
                    'payment_method' => 'cash',
                ]);
            }

            $response = $this->actingAsOwner($user)->getJson('/api/dashboard?period=today');

            $response->assertOk()
                ->assertJsonPath('data.summary.estimated_net_profit', $case['expected']);
        }
    }

    public function test_dashboard_today_period_uses_asia_jakarta_boundaries(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $product = $this->createProduct($user, 'Boundary Product', 'BOUND-001');
        $token = JWTAuth::fromUser($user);

        $this->createSaleWithItem($user, $product, 'TODAY-IN-001', 1, 0, '2026-12-21 00:00:00');
        $this->createSaleWithItem($user, $product, 'YESTERDAY-OUT-001', 1, 0, '2026-12-20 23:59:59');
        $this->createSaleWithItem($user, $product, 'TOMORROW-OUT-001', 1, 0, '2026-12-22 00:00:00');

        $user->expenses()->create([
            'name' => 'Today Expense',
            'category' => 'Operasional',
            'amount' => '25.00',
            'expense_date' => '2026-12-21',
        ]);
        $user->expenses()->create([
            'name' => 'Yesterday Expense',
            'category' => 'Operasional',
            'amount' => '10.00',
            'expense_date' => '2026-12-20',
        ]);
        $user->expenses()->create([
            'name' => 'Tomorrow Expense',
            'category' => 'Operasional',
            'amount' => '99.00',
            'expense_date' => '2026-12-22',
        ]);

        $response = $this->withToken($token)->getJson('/api/dashboard?period=today');

        $response->assertOk()
            ->assertJsonPath('data.period.filter', 'today')
            ->assertJsonPath('data.period.start_date', '2026-12-21')
            ->assertJsonPath('data.period.end_date', '2026-12-21')
            ->assertJsonPath('data.summary.total_transactions', 1)
            ->assertJsonPath('data.summary.total_sales', '100.00')
            ->assertJsonPath('data.summary.gross_profit', '50.00')
            ->assertJsonPath('data.summary.total_expenses', '25.00')
            ->assertJsonPath('data.summary.estimated_net_profit', '25.00');

        $this->assertCount(1, $response->json('data.daily_sales'));
        $this->assertSame('2026-12-21', $response->json('data.daily_sales.0.date'));
    }

    public function test_dashboard_seven_days_period_is_inclusive_of_start_and_end_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $product = $this->createProduct($user, '7D Product', 'SEVEN-001');
        $token = JWTAuth::fromUser($user);

        $this->createSaleWithItem($user, $product, '7D-START-001', 1, 0, '2026-12-15 00:01:00'); // start (today-6)
        $this->createSaleWithItem($user, $product, '7D-END-001', 1, 0, '2026-12-21 23:59:59');   // end (today)
        $this->createSaleWithItem($user, $product, '7D-BEFORE-001', 1, 0, '2026-12-14 23:59:59'); // before
        $this->createSaleWithItem($user, $product, '7D-AFTER-001', 1, 0, '2026-12-22 00:00:00');  // after

        $user->expenses()->create(['name' => 'Exp Start', 'category' => 'Ops', 'amount' => '10.00', 'expense_date' => '2026-12-15']);
        $user->expenses()->create(['name' => 'Exp End', 'category' => 'Ops', 'amount' => '5.00', 'expense_date' => '2026-12-21']);
        $user->expenses()->create(['name' => 'Exp Before', 'category' => 'Ops', 'amount' => '100.00', 'expense_date' => '2026-12-14']);
        $user->expenses()->create(['name' => 'Exp After', 'category' => 'Ops', 'amount' => '200.00', 'expense_date' => '2026-12-22']);

        $response = $this->withToken($token)->getJson('/api/dashboard?period=7days');

        $response->assertOk()
            ->assertJsonPath('data.period.filter', '7days')
            ->assertJsonPath('data.period.start_date', '2026-12-15')
            ->assertJsonPath('data.period.end_date', '2026-12-21')
            ->assertJsonPath('data.summary.total_transactions', 2)
            ->assertJsonPath('data.summary.total_sales', '200.00')
            ->assertJsonPath('data.summary.gross_profit', '100.00')
            ->assertJsonPath('data.summary.total_expenses', '15.00');

        $dates = array_column($response->json('data.daily_sales'), 'date');
        sort($dates);
        $this->assertSame(['2026-12-15', '2026-12-21'], $dates);
    }

    public function test_dashboard_thirty_days_period_is_inclusive_of_start_and_end_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $product = $this->createProduct($user, '30D Product', 'THIRTY-001');
        $token = JWTAuth::fromUser($user);

        $this->createSaleWithItem($user, $product, '30D-START-001', 1, 0, '2026-11-22 00:01:00'); // start (today-29)
        $this->createSaleWithItem($user, $product, '30D-END-001', 1, 0, '2026-12-21 23:59:59');   // end
        $this->createSaleWithItem($user, $product, '30D-BEFORE-001', 1, 0, '2026-11-21 23:59:59'); // before
        $this->createSaleWithItem($user, $product, '30D-AFTER-001', 1, 0, '2026-12-22 00:00:00');  // after

        $user->expenses()->create(['name' => 'Exp Start', 'category' => 'Ops', 'amount' => '7.00', 'expense_date' => '2026-11-22']);
        $user->expenses()->create(['name' => 'Exp End', 'category' => 'Ops', 'amount' => '3.00', 'expense_date' => '2026-12-21']);
        $user->expenses()->create(['name' => 'Exp Before', 'category' => 'Ops', 'amount' => '100.00', 'expense_date' => '2026-11-21']);
        $user->expenses()->create(['name' => 'Exp After', 'category' => 'Ops', 'amount' => '200.00', 'expense_date' => '2026-12-22']);

        $response = $this->withToken($token)->getJson('/api/dashboard?period=30days');

        $response->assertOk()
            ->assertJsonPath('data.period.filter', '30days')
            ->assertJsonPath('data.period.start_date', '2026-11-22')
            ->assertJsonPath('data.period.end_date', '2026-12-21')
            ->assertJsonPath('data.summary.total_transactions', 2)
            ->assertJsonPath('data.summary.total_sales', '200.00')
            ->assertJsonPath('data.summary.gross_profit', '100.00')
            ->assertJsonPath('data.summary.total_expenses', '10.00');

        $dates = array_column($response->json('data.daily_sales'), 'date');
        sort($dates);
        $this->assertSame(['2026-11-22', '2026-12-21'], $dates);
    }

    public function test_dashboard_isolates_aggregate_data_between_owners(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 12:00:00', 'Asia/Jakarta'));
        /** @var User $ownerA */
        $ownerA = User::factory()->create();
        /** @var User $ownerB */
        $ownerB = User::factory()->create();

        $productA = $this->createProduct($ownerA, 'Shared Name', 'A-001');
        $productB = $this->createProduct($ownerB, 'Shared Name', 'B-001');

        $this->createSaleWithItem($ownerA, $productA, 'A-SALE-001', 2, 0, '2026-12-21 08:00:00'); // 200 sales, 100 profit
        $this->createSaleWithItem($ownerB, $productB, 'B-SALE-001', 5, 0, '2026-12-21 09:00:00'); // 500 sales, 250 profit

        $ownerA->expenses()->create(['name' => 'A Exp', 'category' => 'Ops', 'amount' => '30.00', 'expense_date' => '2026-12-21']);
        $ownerB->expenses()->create(['name' => 'B Exp', 'category' => 'Ops', 'amount' => '70.00', 'expense_date' => '2026-12-21']);

        $responseA = $this->actingAsOwner($ownerA)->getJson('/api/dashboard?period=today');
        $responseA->assertOk()
            ->assertJsonPath('data.summary.total_sales', '200.00')
            ->assertJsonPath('data.summary.total_transactions', 1)
            ->assertJsonPath('data.summary.gross_profit', '100.00')
            ->assertJsonPath('data.summary.total_expenses', '30.00')
            ->assertJsonPath('data.summary.estimated_net_profit', '70.00')
            ->assertJsonPath('data.top_products.0.sku', 'A-001')
            ->assertJsonPath('data.top_products.0.total_quantity', 2)
            ->assertJsonPath('data.top_products.0.total_sales', '200.00');
        $this->assertCount(1, $responseA->json('data.top_products'));

        $responseB = $this->actingAsOwner($ownerB)->getJson('/api/dashboard?period=today');
        $responseB->assertOk()
            ->assertJsonPath('data.summary.total_sales', '500.00')
            ->assertJsonPath('data.summary.total_transactions', 1)
            ->assertJsonPath('data.summary.gross_profit', '250.00')
            ->assertJsonPath('data.summary.total_expenses', '70.00')
            ->assertJsonPath('data.summary.estimated_net_profit', '180.00')
            ->assertJsonPath('data.top_products.0.sku', 'B-001')
            ->assertJsonPath('data.top_products.0.total_quantity', 5)
            ->assertJsonPath('data.top_products.0.total_sales', '500.00');
        $this->assertCount(1, $responseB->json('data.top_products'));
    }

    public function test_cross_module_financial_consistency_for_multi_item_discounted_sale(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 12:00:00', 'Asia/Jakarta'));
        /** @var User $user */
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $productA = $this->createProduct($user, 'Produk A', 'CONS-A-001');
        $productB = $user->products()->create([
            'name' => 'Produk B',
            'sku' => 'CONS-B-001',
            'description' => 'Dashboard test product.',
            'cost_price' => 100,
            'selling_price' => 200,
            'stock' => 10,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $saleResponse = $this->withToken($token)->postJson('/api/sales', [
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 1],
                ['product_id' => $productB->id, 'quantity' => 1],
            ],
            'discount' => '10.00',
            'sold_at' => '2026-12-21 09:00:00',
        ]);

        $saleResponse->assertCreated();
        $sale = $saleResponse->json('data');
        $items = collect($sale['items']);

        // Ground truth (Sale API): totals = sum of item snapshots; gross profit considers discount.
        $this->assertSame('300.00', $sale['subtotal']);
        $this->assertSame('10.00', $sale['discount']);
        $this->assertSame('290.00', $sale['total']);
        $this->assertSame('150.00', $sale['total_cost']);
        $this->assertSame('140.00', $sale['gross_profit']);

        $this->assertSame('300.00', $this->formatCentsSum($items, 'subtotal'));
        $this->assertSame('10.00', $this->formatCentsSum($items, 'discount_amount'));
        $this->assertSame('150.00', $this->formatCentsSum($items, 'total_cost'));
        $this->assertSame('140.00', $this->formatCentsSum($items, 'gross_profit'));
        $this->assertSame('3.33', $items[0]['discount_amount']);
        $this->assertSame('6.67', $items[1]['discount_amount']);
        $this->assertSame('46.67', $items[0]['gross_profit']);
        $this->assertSame('93.33', $items[1]['gross_profit']);

        $user->expenses()->create([
            'name' => 'Biaya In Period',
            'category' => 'Operasional',
            'amount' => '25.00',
            'expense_date' => '2026-12-21',
        ]);
        $user->expenses()->create([
            'name' => 'Biaya Outside Period',
            'category' => 'Operasional',
            'amount' => '99.00',
            'expense_date' => '2026-12-10',
        ]);

        $dashboard = $this->withToken($token)->getJson('/api/dashboard?period=7days');
        $dashboard->assertOk()
            ->assertJsonPath('data.summary.total_sales', '290.00')
            ->assertJsonPath('data.summary.total_transactions', 1)
            ->assertJsonPath('data.summary.gross_profit', '140.00')
            ->assertJsonPath('data.summary.total_expenses', '25.00')
            ->assertJsonPath('data.summary.estimated_net_profit', '115.00');

        $topProducts = collect($dashboard->json('data.top_products'))->keyBy('sku');
        $this->assertCount(2, $topProducts);
        $this->assertSame('96.67', $topProducts['CONS-A-001']['total_sales']); // 100 - 3.33
        $this->assertSame('193.33', $topProducts['CONS-B-001']['total_sales']); // 200 - 6.67

        $service = app(BusinessToolsService::class);
        $sales = $service->getSalesSummary($user, '7days');
        $profit = $service->calculateProfit($user, '7days');
        $expenses = $service->getExpenseSummary($user, '7days');
        $top = collect($service->getTopProducts($user, '7days')['products'])->keyBy('sku');

        $this->assertSame('290.00', $sales['total_sales']);
        $this->assertSame(1, $sales['total_transactions']);
        $this->assertSame('140.00', $sales['gross_profit']);

        $this->assertSame('290.00', $profit['total_sales']);
        $this->assertSame('150.00', $profit['total_cost']);
        $this->assertSame('140.00', $profit['gross_profit']);
        $this->assertSame('25.00', $profit['total_expenses']);
        $this->assertSame('115.00', $profit['estimated_net_profit']);

        $this->assertSame('25.00', $expenses['total_expenses']);
        $this->assertSame(1, $expenses['total_transactions']);

        $this->assertSame('96.67', $top['CONS-A-001']['total_sales']);
        $this->assertSame('193.33', $top['CONS-B-001']['total_sales']);

        // Cross-module equality (same owner/period, same source of truth).
        $this->assertSame($dashboard->json('data.summary.total_sales'), $sales['total_sales']);
        $this->assertSame($dashboard->json('data.summary.gross_profit'), $sales['gross_profit']);
        $this->assertSame($dashboard->json('data.summary.total_sales'), $profit['total_sales']);
        $this->assertSame($dashboard->json('data.summary.total_cost') ?? '150.00', $profit['total_cost']);
        $this->assertSame($dashboard->json('data.summary.gross_profit'), $profit['gross_profit']);
        $this->assertSame($dashboard->json('data.summary.total_expenses'), $profit['total_expenses']);
        $this->assertSame($dashboard->json('data.summary.estimated_net_profit'), $profit['estimated_net_profit']);
        $this->assertSame($dashboard->json('data.summary.total_expenses'), $expenses['total_expenses']);
    }

    private function formatCentsSum($items, string $field): string
    {
        $cents = $items->sum(fn ($item) => (int) round(((float) $item[$field]) * 100));
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
