<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AI\BusinessToolsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessToolsServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createBusinessData(User $user, string $invoiceNumber): void
    {
        $product = $user->products()->create([
            'name' => 'Kopi Susu Gula Aren Premium',
            'sku' => 'KOPI-' . $user->id,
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

        $this->assertEquals(36000, $sales['total_sales']);
        $this->assertEquals(1, $sales['total_transactions']);
        $this->assertEquals(18000, $sales['gross_profit']);

        // Test top products.
        $topProducts = $service->getTopProducts($user);

        $this->assertCount(1, $topProducts['products']);
        $this->assertEquals(
            'Kopi Susu Gula Aren Premium',
            $topProducts['products'][0]['product_name']
        );
        $this->assertEquals(2, $topProducts['products'][0]['total_quantity']);

        // Test profit calculation.
        $profit = $service->calculateProfit($user);

        $this->assertEquals(36000, $profit['total_sales']);
        $this->assertEquals(18000, $profit['total_cost']);
        $this->assertEquals(18000, $profit['gross_profit']);
        $this->assertEquals(150000, $profit['total_expenses']);
        $this->assertEquals(-132000, $profit['estimated_net_profit']);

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

        $this->assertEquals(150000, $expenses['total_expenses']);
        $this->assertEquals(1, $expenses['total_transactions']);
        $this->assertEquals(
            'Operasional',
            $expenses['categories'][0]['category']
        );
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
}
