<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AI\BusinessToolsService;
use App\Services\AI\CatalogPromptTooLargeException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class BusinessToolsServiceTest extends TestCase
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

    private function createBusinessData(User $user, string $invoiceNumber): void
    {
        $product = $user->products()->create([
            'name' => 'Kopi Susu Gula Aren Premium',
            'sku' => 'KOPI-'.$user->id,
            'description' => 'Kopi susu premium.',
            'cost_price' => 9000,
            'selling_price' => 18000,
            'stock' => 5,
            'minimum_stock' => 10,
            'unit' => 'botol',
            'is_active' => true,
        ]);

        $sale = $user->sales()->create([
            'invoice_number' => $invoiceNumber,
            'sold_at' => now(),
            'subtotal' => 36000,
            'discount' => 0,
            'total' => 36000,
            'total_cost' => 18000,
            'gross_profit' => 18000,
            'payment_method' => 'cash',
            'notes' => null,
        ]);

        $sale->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'cost_price' => 9000,
            'selling_price' => 18000,
            'quantity' => 2,
            'subtotal' => 36000,
            'total_cost' => 18000,
            'gross_profit' => 18000,
        ]);

        $user->expenses()->create([
            'name' => 'Pembelian Kemasan Botol',
            'category' => 'Operasional',
            'description' => 'Pembelian kemasan.',
            'amount' => 150000,
            'expense_date' => now()->toDateString(),
            'payment_method' => 'cash',
        ]);
    }

    public function test_all_business_tools_return_expected_data(): void
    {
        $user = User::factory()->create();

        $this->createBusinessData($user, 'TEST-SALE-001');

        $service = app(BusinessToolsService::class);

        // Test sales summary.
        $sales = $service->getSalesSummary($user);

        $this->assertSame('36000.00', $sales['total_sales']);
        $this->assertSame(1, $sales['total_transactions']);
        $this->assertSame('18000.00', $sales['gross_profit']);

        // Test top products.
        $topProducts = $service->getTopProducts($user);

        $this->assertCount(1, $topProducts['products']);
        $this->assertEquals(
            'Kopi Susu Gula Aren Premium',
            $topProducts['products'][0]['product_name']
        );
        $this->assertSame(2, $topProducts['products'][0]['total_quantity']);
        $this->assertSame('36000.00', $topProducts['products'][0]['total_sales']);

        // Test profit calculation.
        $profit = $service->calculateProfit($user);

        $this->assertSame('36000.00', $profit['total_sales']);
        $this->assertSame('18000.00', $profit['total_cost']);
        $this->assertSame('18000.00', $profit['gross_profit']);
        $this->assertSame('150000.00', $profit['total_expenses']);
        $this->assertSame('-132000.00', $profit['estimated_net_profit']);

        // Test promotion idea product data.
        $promotion = $service->generatePromotionIdea($user);

        $this->assertCount(1, $promotion['products']);
        $this->assertEquals(
            'Kopi Susu Gula Aren Premium',
            $promotion['products'][0]['name']
        );

        // Test low stock products.
        $lowStock = $service->getLowStockProducts($user);

        $this->assertEquals(1, $lowStock['total']);
        $this->assertEquals(
            'Kopi Susu Gula Aren Premium',
            $lowStock['products'][0]['name']
        );

        // Test expense summary.
        $expenses = $service->getExpenseSummary($user);

        $this->assertSame('150000.00', $expenses['total_expenses']);
        $this->assertSame(1, $expenses['total_transactions']);
        $this->assertSame(
            'Operasional',
            $expenses['categories'][0]['category']
        );
        $this->assertSame(1, $expenses['categories'][0]['total_transactions']);
        $this->assertSame('150000.00', $expenses['categories'][0]['total_amount']);
    }

    public function test_business_tools_only_access_owner_data(): void
    {
        $ownerOne = User::factory()->create();
        $ownerTwo = User::factory()->create();

        $this->createBusinessData($ownerOne, 'OWNER-ONE-001');
        $this->createBusinessData($ownerTwo, 'OWNER-TWO-001');

        $service = app(BusinessToolsService::class);

        $ownerOneSales = $service->getSalesSummary($ownerOne);
        $ownerTwoSales = $service->getSalesSummary($ownerTwo);

        $this->assertEquals(36000, $ownerOneSales['total_sales']);
        $this->assertEquals(36000, $ownerTwoSales['total_sales']);

        $ownerOneExpenses = $service->getExpenseSummary($ownerOne);
        $ownerTwoExpenses = $service->getExpenseSummary($ownerTwo);

        $this->assertEquals(150000, $ownerOneExpenses['total_expenses']);
        $this->assertEquals(150000, $ownerTwoExpenses['total_expenses']);

        $ownerOneProducts = $service->getTopProducts($ownerOne);
        $ownerTwoProducts = $service->getTopProducts($ownerTwo);

        $this->assertCount(1, $ownerOneProducts['products']);
        $this->assertCount(1, $ownerTwoProducts['products']);

        $this->assertEquals(
            'Kopi Susu Gula Aren Premium',
            $ownerOneProducts['products'][0]['product_name']
        );

        $this->assertEquals(
            'Kopi Susu Gula Aren Premium',
            $ownerTwoProducts['products'][0]['product_name']
        );

        $this->assertEquals(
            1,
            $service->getLowStockProducts($ownerOne)['total']
        );

        $this->assertEquals(
            1,
            $service->getLowStockProducts($ownerTwo)['total']
        );
    }

    public function test_top_products_total_sales_subtracts_item_discount(): void
    {
        $user = User::factory()->create();

        $this->createBusinessData($user, 'DISCOUNT-TEST-001');

        $saleItem = $user->sales()->first()->items()->first();

        $saleItem->update([
            'discount_amount' => 5000,
        ]);

        $service = app(BusinessToolsService::class);

        $result = $service->getTopProducts($user);

        $this->assertCount(1, $result['products']);
        $this->assertEquals(
            31000,
            $result['products'][0]['total_sales']
        );
    }

    public function test_top_products_keeps_different_products_with_same_name_separate(): void
    {
        $user = User::factory()->create();

        $this->createBusinessData($user, 'SAME-NAME-001');

        $secondProduct = $user->products()->create([
            'name' => 'Kopi Susu Gula Aren Premium',
            'sku' => 'KOPI-SECOND-'.$user->id,
            'description' => 'Produk kedua.',
            'cost_price' => 10000,
            'selling_price' => 20000,
            'stock' => 5,
            'minimum_stock' => 2,
            'unit' => 'botol',
            'is_active' => true,
        ]);

        $secondSale = $user->sales()->create([
            'invoice_number' => 'SAME-NAME-002',
            'sold_at' => now(),
            'subtotal' => 40000,
            'discount' => 0,
            'total' => 40000,
            'total_cost' => 20000,
            'gross_profit' => 20000,
            'payment_method' => 'cash',
            'notes' => null,
        ]);

        $secondSale->items()->create([
            'product_id' => $secondProduct->id,
            'product_name' => $secondProduct->name,
            'sku' => $secondProduct->sku,
            'cost_price' => 10000,
            'selling_price' => 20000,
            'quantity' => 2,
            'subtotal' => 40000,
            'discount_amount' => 0,
            'total_cost' => 20000,
            'gross_profit' => 20000,
        ]);

        $service = app(BusinessToolsService::class);

        $result = $service->getTopProducts($user);

        $this->assertCount(2, $result['products']);

        $this->assertNotEquals(
            $result['products'][0]['product_id'],
            $result['products'][1]['product_id']
        );

        $this->assertEquals(
            'Kopi Susu Gula Aren Premium',
            $result['products'][0]['product_name']
        );

        $this->assertEquals(
            'Kopi Susu Gula Aren Premium',
            $result['products'][1]['product_name']
        );
    }

    public function test_promotion_idea_returns_all_active_owner_products(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 12; $i++) {
            $user->products()->create([
                'name' => 'Produk Test '.$i,
                'sku' => 'TEST-'.$i,
                'description' => 'Produk untuk pengujian.',
                'cost_price' => 5000,
                'selling_price' => 10000,
                'stock' => 20,
                'minimum_stock' => 5,
                'unit' => 'pcs',
                'is_active' => true,
            ]);
        }

        // Produk nonaktif tidak boleh ikut dikirim.
        $user->products()->create([
            'name' => 'Produk Nonaktif',
            'sku' => 'TEST-INACTIVE',
            'cost_price' => 5000,
            'selling_price' => 10000,
            'stock' => 10,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => false,
        ]);

        $service = app(BusinessToolsService::class);

        $result = $service->generatePromotionIdea($user);

        $this->assertEquals(12, $result['total']);
        $this->assertCount(12, $result['products']);

        $this->assertNotContains(
            'TEST-INACTIVE',
            array_column($result['products'], 'sku')
        );
    }

    public function test_promotion_idea_preserves_decimal_prices_as_strings(): void
    {
        $user = User::factory()->create();
        $user->products()->create([
            'name' => 'High Value Product',
            'sku' => 'HIGH-VALUE-001',
            'cost_price' => '123456789.45',
            'selling_price' => '987654321.87',
            'stock' => 1,
            'minimum_stock' => 0,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $result = app(BusinessToolsService::class)->generatePromotionIdea($user);

        $this->assertSame('123456789.45', $result['products'][0]['cost_price']);
        $this->assertSame('987654321.87', $result['products'][0]['selling_price']);
    }

    public function test_catalog_iteration_stops_immediately_when_prompt_admission_rejects_a_product(): void
    {
        $user = User::factory()->create();

        for ($index = 1; $index <= 40; $index++) {
            $user->products()->create([
                'name' => sprintf('Catalog Product %03d', $index),
                'sku' => sprintf('CATALOG-%03d', $index),
                'cost_price' => '1.00',
                'selling_price' => '2.00',
                'stock' => 5,
                'minimum_stock' => 10,
                'unit' => 'pcs',
                'is_active' => true,
            ]);
        }

        $processed = 0;

        try {
            $service = app(BusinessToolsService::class);
            $admitFirstProducts = function (array $product, int $total) use (&$processed): void {
                $processed++;
                $this->assertSame(40, $total);

                if ($processed === 4) {
                    throw new CatalogPromptTooLargeException;
                }
            };

            $service->generatePromotionIdea($user, null, $admitFirstProducts);
            $this->fail('Expected the catalog admission callback to stop iteration.');
        } catch (CatalogPromptTooLargeException) {
            $this->assertSame(4, $processed);
        }

        $processed = 0;

        try {
            app(BusinessToolsService::class)->getLowStockProducts($user, $admitFirstProducts);
            $this->fail('Expected low-stock catalog admission to stop iteration.');
        } catch (CatalogPromptTooLargeException) {
            $this->assertSame(4, $processed);
        }
    }

    public function test_low_stock_products_excludes_inactive_and_out_of_stock_products(): void
    {
        $user = User::factory()->create();

        $user->products()->create([
            'name' => 'Aktif Stok Rendah',
            'sku' => 'LOW-ACTIVE-001',
            'cost_price' => 5000,
            'selling_price' => 10000,
            'stock' => 3,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $user->products()->create([
            'name' => 'Aktif Stok Habis',
            'sku' => 'OUT-ACTIVE-001',
            'cost_price' => 5000,
            'selling_price' => 10000,
            'stock' => 0,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $user->products()->create([
            'name' => 'Nonaktif Stok Rendah',
            'sku' => 'LOW-INACTIVE-001',
            'cost_price' => 5000,
            'selling_price' => 10000,
            'stock' => 2,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => false,
        ]);

        $service = app(BusinessToolsService::class);
        $result = $service->getLowStockProducts($user);

        $this->assertSame(1, $result['total']);
        $this->assertSame(['LOW-ACTIVE-001'], array_column($result['products'], 'sku'));
    }

    public function test_calculate_profit_avoids_float_precision_artifacts_and_matches_dashboard(): void
    {
        $cases = [
            ['gross_profit' => '100.10', 'expenses' => '30.20', 'expected' => '69.90'],
            ['gross_profit' => '18000.30', 'expenses' => '15000.20', 'expected' => '3000.10'],
            ['gross_profit' => '50.25', 'expenses' => '100.75', 'expected' => '-50.50'],
            ['gross_profit' => '0.00', 'expenses' => '0.00', 'expected' => '0.00'],
        ];

        $service = app(BusinessToolsService::class);

        foreach ($cases as $index => $case) {

            /** @var User $user */
            $user = User::factory()->create();
            $today = now()->toDateString();

            $user->sales()->create([
                'invoice_number' => 'AI-PREC-'.$index,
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

            $aiProfit = $service->calculateProfit($user, 'today');
            $this->assertSame($case['expected'], $aiProfit['estimated_net_profit']);

            $dashboardResponse = $this->actingAsOwner($user)
                ->getJson('/api/dashboard?period=today');

            $dashboardResponse->assertOk()
                ->assertJsonPath('data.summary.estimated_net_profit', $case['expected']);

            $this->assertSame(
                $dashboardResponse->json('data.summary.total_sales'),
                $aiProfit['total_sales']
            );
            $this->assertSame(
                $dashboardResponse->json('data.summary.gross_profit'),
                $aiProfit['gross_profit']
            );
            $this->assertSame(
                $dashboardResponse->json('data.summary.total_expenses'),
                $aiProfit['total_expenses']
            );
            $this->assertSame(
                $dashboardResponse->json('data.summary.estimated_net_profit'),
                $aiProfit['estimated_net_profit']
            );
        }
    }

    public function test_business_tools_respect_today_seven_days_and_thirty_days_boundaries(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 12:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();

        $product = $user->products()->create([
            'name' => 'Boundary Product',
            'sku' => 'BOUND-001',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock' => 100,
            'minimum_stock' => 1,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $makeSale = function (string $invoice, string $soldAt, string $total, string $profit) use ($user, $product): void {
            $sale = $user->sales()->create([
                'invoice_number' => $invoice,
                'sold_at' => $soldAt,
                'subtotal' => $total,
                'discount' => '0.00',
                'total' => $total,
                'total_cost' => '0.00',
                'gross_profit' => $profit,
                'payment_method' => 'cash',
            ]);
            $sale->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'cost_price' => '0.00',
                'selling_price' => $total,
                'quantity' => 1,
                'subtotal' => $total,
                'discount_amount' => '0.00',
                'total_cost' => '0.00',
                'gross_profit' => $profit,
            ]);
        };

        // today in / out
        $makeSale('T-IN', '2026-12-21 00:00:00', '100.00', '40.00');
        $makeSale('T-YEST', '2026-12-20 23:59:59', '200.00', '80.00');
        $makeSale('T-TMR', '2026-12-22 00:00:00', '300.00', '120.00');
        // 7days boundaries
        $makeSale('7-START', '2026-12-15 00:01:00', '10.00', '4.00');
        $makeSale('7-BEFORE', '2026-12-14 23:59:59', '20.00', '8.00');
        // 30days boundaries
        $makeSale('30-START', '2026-11-22 00:01:00', '5.00', '2.00');
        $makeSale('30-BEFORE', '2026-11-21 23:59:59', '7.00', '3.00');

        $user->expenses()->create(['name' => 'E-TODAY', 'category' => 'Ops', 'amount' => '5.00', 'expense_date' => '2026-12-21']);
        $user->expenses()->create(['name' => 'E-YEST', 'category' => 'Ops', 'amount' => '6.00', 'expense_date' => '2026-12-20']);
        $user->expenses()->create(['name' => 'E-TMR', 'category' => 'Ops', 'amount' => '7.00', 'expense_date' => '2026-12-22']);
        $user->expenses()->create(['name' => 'E-7START', 'category' => 'Ops', 'amount' => '1.00', 'expense_date' => '2026-12-15']);
        $user->expenses()->create(['name' => 'E-7BEFORE', 'category' => 'Ops', 'amount' => '2.00', 'expense_date' => '2026-12-14']);
        $user->expenses()->create(['name' => 'E-30START', 'category' => 'Ops', 'amount' => '3.00', 'expense_date' => '2026-11-22']);
        $user->expenses()->create(['name' => 'E-30BEFORE', 'category' => 'Ops', 'amount' => '4.00', 'expense_date' => '2026-11-21']);

        $service = app(BusinessToolsService::class);

        $todaySales = $service->getSalesSummary($user, 'today');
        $this->assertSame('today', $todaySales['period']);
        $this->assertSame('2026-12-21', $todaySales['start_date']);
        $this->assertSame('2026-12-21', $todaySales['end_date']);
        $this->assertSame(1, $todaySales['total_transactions']);
        $this->assertSame('100.00', $todaySales['total_sales']);
        $this->assertSame('40.00', $todaySales['gross_profit']);

        $seven = $service->getSalesSummary($user, '7days');
        $this->assertSame('2026-12-15', $seven['start_date']);
        $this->assertSame('2026-12-21', $seven['end_date']);
        $this->assertSame(3, $seven['total_transactions']); // T-IN + T-YEST + 7-START
        $this->assertSame('310.00', $seven['total_sales']);
        $this->assertSame('124.00', $seven['gross_profit']);

        $thirty = $service->getSalesSummary($user, '30days');
        $this->assertSame('2026-11-22', $thirty['start_date']);
        $this->assertSame('2026-12-21', $thirty['end_date']);
        $this->assertSame(5, $thirty['total_transactions']); // T-IN, T-YEST, 7-START, 7-BEFORE, 30-START
        $this->assertSame('335.00', $thirty['total_sales']);
        $this->assertSame('134.00', $thirty['gross_profit']);

        $profit7 = $service->calculateProfit($user, '7days');
        $this->assertSame('310.00', $profit7['total_sales']);
        $this->assertSame('124.00', $profit7['gross_profit']);
        $this->assertSame('12.00', $profit7['total_expenses']); // E-TODAY + E-YEST + E-7START
        $this->assertSame('112.00', $profit7['estimated_net_profit']);

        $expense30 = $service->getExpenseSummary($user, '30days');
        $this->assertSame('2026-11-22', $expense30['start_date']);
        $this->assertSame('2026-12-21', $expense30['end_date']);
        $this->assertSame('17.00', $expense30['total_expenses']); // 5+6+1+2+3
        $this->assertSame(5, $expense30['total_transactions']);

        $topToday = $service->getTopProducts($user, 'today');
        $this->assertCount(1, $topToday['products']);
        $this->assertSame(1, $topToday['products'][0]['total_quantity']);
        $this->assertSame('100.00', $topToday['products'][0]['total_sales']);
    }

    public function test_business_tools_isolate_multi_owner_aggregate_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 12:00:00', 'Asia/Jakarta'));
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();

        $productA = $ownerA->products()->create([
            'name' => 'Shared Name', 'sku' => 'A-001', 'cost_price' => 50, 'selling_price' => 100,
            'stock' => 2, 'minimum_stock' => 5, 'unit' => 'pcs', 'is_active' => true,
        ]);
        $productB = $ownerB->products()->create([
            'name' => 'Shared Name', 'sku' => 'B-001', 'cost_price' => 50, 'selling_price' => 100,
            'stock' => 1, 'minimum_stock' => 5, 'unit' => 'pcs', 'is_active' => true,
        ]);

        $saleA = $ownerA->sales()->create([
            'invoice_number' => 'A-ISO-001', 'sold_at' => '2026-12-21 08:00:00', 'subtotal' => '200.00',
            'discount' => '0.00', 'total' => '200.00', 'total_cost' => '100.00', 'gross_profit' => '100.00',
        ]);
        $saleA->items()->create([
            'product_id' => $productA->id, 'product_name' => 'Shared Name', 'sku' => 'A-001',
            'cost_price' => '50.00', 'selling_price' => '100.00', 'quantity' => 2,
            'subtotal' => '200.00', 'discount_amount' => '0.00', 'total_cost' => '100.00', 'gross_profit' => '100.00',
        ]);
        $saleB = $ownerB->sales()->create([
            'invoice_number' => 'B-ISO-001', 'sold_at' => '2026-12-21 09:00:00', 'subtotal' => '500.00',
            'discount' => '0.00', 'total' => '500.00', 'total_cost' => '250.00', 'gross_profit' => '250.00',
        ]);
        $saleB->items()->create([
            'product_id' => $productB->id, 'product_name' => 'Shared Name', 'sku' => 'B-001',
            'cost_price' => '50.00', 'selling_price' => '100.00', 'quantity' => 5,
            'subtotal' => '500.00', 'discount_amount' => '0.00', 'total_cost' => '250.00', 'gross_profit' => '250.00',
        ]);

        $ownerA->expenses()->create(['name' => 'A Exp', 'category' => 'OpsA', 'amount' => '30.00', 'expense_date' => '2026-12-21']);
        $ownerB->expenses()->create(['name' => 'B Exp', 'category' => 'OpsB', 'amount' => '70.00', 'expense_date' => '2026-12-21']);

        $service = app(BusinessToolsService::class);

        $salesA = $service->getSalesSummary($ownerA, 'today');
        $salesB = $service->getSalesSummary($ownerB, 'today');
        $this->assertSame('200.00', $salesA['total_sales']);
        $this->assertSame('100.00', $salesA['gross_profit']);
        $this->assertSame(1, $salesA['total_transactions']);
        $this->assertSame('500.00', $salesB['total_sales']);
        $this->assertSame('250.00', $salesB['gross_profit']);

        $profitA = $service->calculateProfit($ownerA, 'today');
        $profitB = $service->calculateProfit($ownerB, 'today');
        $this->assertSame('100.00', $profitA['gross_profit']);
        $this->assertSame('30.00', $profitA['total_expenses']);
        $this->assertSame('70.00', $profitA['estimated_net_profit']);
        $this->assertSame('250.00', $profitB['gross_profit']);
        $this->assertSame('70.00', $profitB['total_expenses']);
        $this->assertSame('180.00', $profitB['estimated_net_profit']);

        $expA = $service->getExpenseSummary($ownerA, 'today');
        $expB = $service->getExpenseSummary($ownerB, 'today');
        $this->assertSame('30.00', $expA['total_expenses']);
        $this->assertSame(['OpsA'], array_column($expA['categories'], 'category'));
        $this->assertSame('70.00', $expB['total_expenses']);
        $this->assertSame(['OpsB'], array_column($expB['categories'], 'category'));

        $topA = $service->getTopProducts($ownerA, 'today');
        $topB = $service->getTopProducts($ownerB, 'today');
        $this->assertCount(1, $topA['products']);
        $this->assertCount(1, $topB['products']);
        $this->assertSame('A-001', $topA['products'][0]['sku']);
        $this->assertSame(2, $topA['products'][0]['total_quantity']);
        $this->assertSame('200.00', $topA['products'][0]['total_sales']);
        $this->assertSame('B-001', $topB['products'][0]['sku']);
        $this->assertSame(5, $topB['products'][0]['total_quantity']);
        $this->assertSame('500.00', $topB['products'][0]['total_sales']);

        $lowA = $service->getLowStockProducts($ownerA);
        $lowB = $service->getLowStockProducts($ownerB);
        $this->assertSame(['A-001'], array_column($lowA['products'], 'sku'));
        $this->assertSame(['B-001'], array_column($lowB['products'], 'sku'));
    }

    public function test_business_tools_period_values_match_dashboard_for_same_owner(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 12:00:00', 'Asia/Jakarta'));
        /** @var User $user */
        $user = User::factory()->create();

        $product = $user->products()->create([
            'name' => 'Sync Product', 'sku' => 'SYNC-001', 'cost_price' => 50, 'selling_price' => 100,
            'stock' => 10, 'minimum_stock' => 2, 'unit' => 'pcs', 'is_active' => true,
        ]);

        $sale = $user->sales()->create([
            'invoice_number' => 'SYNC-001', 'sold_at' => '2026-12-20 10:00:00', 'subtotal' => '200.00',
            'discount' => '10.00', 'total' => '190.00', 'total_cost' => '100.00', 'gross_profit' => '90.00',
        ]);
        $sale->items()->create([
            'product_id' => $product->id, 'product_name' => 'Sync Product', 'sku' => 'SYNC-001',
            'cost_price' => '50.00', 'selling_price' => '100.00', 'quantity' => 2,
            'subtotal' => '200.00', 'discount_amount' => '10.00', 'total_cost' => '100.00', 'gross_profit' => '90.00',
        ]);
        $user->expenses()->create(['name' => 'Sync Exp', 'category' => 'Ops', 'amount' => '25.00', 'expense_date' => '2026-12-20']);

        $service = app(BusinessToolsService::class);

        foreach (['today', '7days', '30days'] as $period) {
            $dashboard = $this->actingAsOwner($user)->getJson("/api/dashboard?period={$period}");
            $dashboard->assertOk();

            $sales = $service->getSalesSummary($user, $period);
            $profit = $service->calculateProfit($user, $period);
            $expenses = $service->getExpenseSummary($user, $period);

            $this->assertSame($dashboard->json('data.summary.total_sales'), $sales['total_sales']);
            $this->assertSame($dashboard->json('data.summary.total_transactions'), $sales['total_transactions']);
            $this->assertSame($dashboard->json('data.summary.gross_profit'), $sales['gross_profit']);

            $this->assertSame($dashboard->json('data.summary.total_sales'), $profit['total_sales']);
            $this->assertSame($dashboard->json('data.summary.gross_profit'), $profit['gross_profit']);
            $this->assertSame($dashboard->json('data.summary.total_expenses'), $profit['total_expenses']);
            $this->assertSame($dashboard->json('data.summary.estimated_net_profit'), $profit['estimated_net_profit']);

            $this->assertSame($dashboard->json('data.summary.total_expenses'), $expenses['total_expenses']);
        }
    }

    public function test_chart_data_is_aggregated_from_owner_records_with_exact_values(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-23 12:00:00', 'Asia/Jakarta'));
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $this->createBusinessData($owner, 'CHART-OWNER');
        $this->createBusinessData($otherOwner, 'CHART-OTHER');

        $service = app(BusinessToolsService::class);
        $sales = $service->getChartData($owner, 'sales_trend', 'today');
        $comparison = $service->getChartData($owner, 'revenue_vs_expenses', 'today');
        $products = $service->getChartData($owner, 'top_products', 'today', 1);

        $this->assertSame('2026-12-23', $sales['start_date']);
        $this->assertSame('2026-12-23', $sales['end_date']);
        $this->assertSame('36000.00', $sales['data'][0]['revenue']);
        $this->assertSame('36000.00', $comparison['data'][0]['revenue']);
        $this->assertSame('150000.00', $comparison['data'][0]['expenses']);
        $this->assertCount(1, $products['data']);
        $this->assertSame(2, $products['data'][0]['quantity_sold']);
        $this->assertSame('Kopi Susu Gula Aren Premium', $products['data'][0]['product_name']);
    }

    public function test_chart_data_handles_empty_period_and_rejects_unsupported_inputs(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-23 12:00:00', 'Asia/Jakarta'));
        $owner = User::factory()->create();
        $service = app(BusinessToolsService::class);

        $chart = $service->getChartData($owner, 'revenue_vs_expenses', '7days');
        $this->assertFalse($chart['has_data']);
        $this->assertCount(7, $chart['data']);
        $this->assertSame('0.00', $chart['data'][0]['revenue']);
        $this->assertSame('0.00', $chart['data'][0]['expenses']);

        $this->expectException(\InvalidArgumentException::class);
        $service->getChartData($owner, 'arbitrary_sql', '7days');
    }
}
