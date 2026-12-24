<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AI\BusinessToolsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class InventoryControllerTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    private function createProduct(User $user, array $attributes = [])
    {
        return $user->products()->create(array_merge([
            'name' => 'Produk Uji',
            'sku' => 'SKU-'.uniqid(),
            'description' => 'Produk untuk uji inventory.',
            'cost_price' => 5000,
            'selling_price' => 10000,
            'stock' => 20,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => true,
        ], $attributes));
    }

    private function seedMixedInventory(User $owner): array
    {
        return [
            'active_in_stock' => $this->createProduct($owner, [
                'name' => 'Kopi Arabika',
                'sku' => 'ACT-IN-001',
                'stock' => 15,
                'minimum_stock' => 5,
                'is_active' => true,
            ]),
            'active_low_stock' => $this->createProduct($owner, [
                'name' => 'Gula Aren',
                'sku' => 'ACT-LOW-001',
                'stock' => 3,
                'minimum_stock' => 5,
                'is_active' => true,
            ]),
            'active_low_boundary' => $this->createProduct($owner, [
                'name' => 'Susu Evaporasi',
                'sku' => 'ACT-LOW-002',
                'stock' => 5,
                'minimum_stock' => 5,
                'is_active' => true,
            ]),
            'active_out_of_stock' => $this->createProduct($owner, [
                'name' => 'Sirup Vanilla',
                'sku' => 'ACT-OUT-001',
                'stock' => 0,
                'minimum_stock' => 5,
                'is_active' => true,
            ]),
            'inactive_in_stock' => $this->createProduct($owner, [
                'name' => 'Arsip In Stock',
                'sku' => 'INACT-IN-001',
                'stock' => 50,
                'minimum_stock' => 5,
                'is_active' => false,
            ]),
            'inactive_low_stock' => $this->createProduct($owner, [
                'name' => 'Arsip Low Stock',
                'sku' => 'INACT-LOW-001',
                'stock' => 2,
                'minimum_stock' => 5,
                'is_active' => false,
            ]),
            'inactive_out_of_stock' => $this->createProduct($owner, [
                'name' => 'Arsip Out Of Stock',
                'sku' => 'INACT-OUT-001',
                'stock' => 0,
                'minimum_stock' => 5,
                'is_active' => false,
            ]),
        ];
    }

    public function test_all_inventory_endpoints_require_authentication(): void
    {
        $this->getJson('/api/inventory')->assertUnauthorized();
        $this->getJson('/api/inventory/summary')->assertUnauthorized();
        $this->getJson('/api/inventory/low-stock')->assertUnauthorized();
        $this->getJson('/api/inventory/out-of-stock')->assertUnauthorized();
    }

    public function test_inventory_endpoints_enforce_owner_isolation(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();

        $this->seedMixedInventory($ownerA);
        $this->createProduct($ownerB, [
            'name' => 'Produk Owner B',
            'sku' => 'OWN-B-001',
            'stock' => 10,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);

        $indexResponse = $this->actingAsOwner($ownerB)->getJson('/api/inventory');
        $indexResponse->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.sku', 'OWN-B-001');

        $summaryResponse = $this->actingAsOwner($ownerB)->getJson('/api/inventory/summary');
        $summaryResponse->assertOk()
            ->assertJsonPath('data.total_products', 1)
            ->assertJsonPath('data.total_stock', 10)
            ->assertJsonPath('data.in_stock', 1)
            ->assertJsonPath('data.low_stock', 0)
            ->assertJsonPath('data.out_of_stock', 0);

        $lowStockResponse = $this->actingAsOwner($ownerB)->getJson('/api/inventory/low-stock');
        $lowStockResponse->assertOk()
            ->assertJsonPath('data.total', 0);

        $outOfStockResponse = $this->actingAsOwner($ownerB)->getJson('/api/inventory/out-of-stock');
        $outOfStockResponse->assertOk()
            ->assertJsonPath('data.total', 0);
    }

    public function test_inventory_index_lists_only_active_products_and_supports_search_status_and_pagination(): void
    {
        $owner = User::factory()->create();
        $this->seedMixedInventory($owner);

        // Hanya 4 produk aktif yang muncul; 3 produk nonaktif tidak muncul.
        $allActive = $this->actingAsOwner($owner)->getJson('/api/inventory?per_page=2');
        $allActive->assertOk()
            ->assertJsonPath('data.total', 4)
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.inventory_status', 'out_of_stock');

        $skusPageOne = array_column($allActive->json('data.data'), 'sku');
        $this->assertNotContains('INACT-OUT-001', $skusPageOne);
        $this->assertNotContains('INACT-LOW-001', $skusPageOne);
        $this->assertNotContains('INACT-IN-001', $skusPageOne);

        // Search tidak mengembalikan produk nonaktif meskipun namanya cocok.
        $searchInactive = $this->actingAsOwner($owner)->getJson('/api/inventory?search=Arsip');
        $searchInactive->assertOk()
            ->assertJsonPath('data.total', 0);

        $searchActive = $this->actingAsOwner($owner)->getJson('/api/inventory?search=Kopi');
        $searchActive->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.sku', 'ACT-IN-001')
            ->assertJsonPath('data.data.0.inventory_status', 'in_stock');

        // Filter status bekerja pada produk aktif saja.
        $lowFilter = $this->actingAsOwner($owner)->getJson('/api/inventory?status=low_stock');
        $lowFilter->assertOk()
            ->assertJsonPath('data.total', 2);
        $this->assertSame(
            ['ACT-LOW-001', 'ACT-LOW-002'],
            array_column($lowFilter->json('data.data'), 'sku')
        );

        $outFilter = $this->actingAsOwner($owner)->getJson('/api/inventory?status=out_of_stock');
        $outFilter->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.sku', 'ACT-OUT-001');

        $inFilter = $this->actingAsOwner($owner)->getJson('/api/inventory?status=in_stock');
        $inFilter->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.sku', 'ACT-IN-001');
    }

    public function test_inventory_summary_counts_only_active_products(): void
    {
        $owner = User::factory()->create();
        $this->seedMixedInventory($owner);

        $response = $this->actingAsOwner($owner)->getJson('/api/inventory/summary');

        $response->assertOk()
            ->assertJsonPath('data.total_products', 4)
            ->assertJsonPath('data.total_stock', 23)
            ->assertJsonPath('data.in_stock', 1)
            ->assertJsonPath('data.low_stock', 2)
            ->assertJsonPath('data.out_of_stock', 1);
    }

    public function test_inventory_low_stock_returns_only_active_products_with_positive_stock_up_to_minimum(): void
    {
        $owner = User::factory()->create();
        $this->seedMixedInventory($owner);

        $response = $this->actingAsOwner($owner)->getJson('/api/inventory/low-stock');

        $response->assertOk()
            ->assertJsonPath('data.total', 2);

        $skus = array_column($response->json('data.data'), 'sku');
        $this->assertSame(['ACT-LOW-001', 'ACT-LOW-002'], $skus);
        $this->assertNotContains('ACT-OUT-001', $skus);
        $this->assertNotContains('INACT-LOW-001', $skus);
    }

    public function test_inventory_out_of_stock_returns_only_active_products_with_zero_stock(): void
    {
        $owner = User::factory()->create();
        $this->seedMixedInventory($owner);

        $response = $this->actingAsOwner($owner)->getJson('/api/inventory/out-of-stock');

        $response->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.sku', 'ACT-OUT-001');
    }

    public function test_inventory_summary_matches_dashboard_and_low_stock_matches_ai_business_tools(): void
    {
        $owner = User::factory()->create();
        $this->seedMixedInventory($owner);

        $dashboardResponse = $this->actingAsOwner($owner)->getJson('/api/dashboard');
        $summaryResponse = $this->actingAsOwner($owner)->getJson('/api/inventory/summary');
        $lowStockResponse = $this->actingAsOwner($owner)->getJson('/api/inventory/low-stock');

        $dashboardResponse->assertOk();
        $summaryResponse->assertOk();
        $lowStockResponse->assertOk();

        $dashboardInventory = $dashboardResponse->json('data.inventory');
        $inventorySummary = $summaryResponse->json('data');

        $this->assertSame($dashboardInventory['total_products'], $inventorySummary['total_products']);
        $this->assertSame($dashboardInventory['low_stock'], $inventorySummary['low_stock']);
        $this->assertSame($dashboardInventory['out_of_stock'], $inventorySummary['out_of_stock']);

        $aiLowStock = app(BusinessToolsService::class)->getLowStockProducts($owner);

        $this->assertSame($lowStockResponse->json('data.total'), $aiLowStock['total']);
        $this->assertSame(
            array_column($lowStockResponse->json('data.data'), 'sku'),
            array_column($aiLowStock['products'], 'sku')
        );
    }
}
