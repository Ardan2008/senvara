<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(User $user, array $attributes = [])
    {
        return $user->products()->create(array_merge([
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'description' => 'Test product description.',
            'cost_price' => 5000,
            'selling_price' => 10000,
            'stock' => 20,
            'minimum_stock' => 5,
            'unit' => 'pcs',
            'is_active' => true,
        ], $attributes));
    }

    private function actingAsOwner(User $user): self
    {
        $token = JWTAuth::fromUser($user);

        return $this->withToken($token);
    }

    public function test_owner_can_create_product_with_valid_prices(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Kopi Susu',
                'sku' => 'KOPI-001',
                'cost_price' => 9000.50,
                'selling_price' => 15000.75,
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.cost_price', '9000.50')
            ->assertJsonPath('data.selling_price', '15000.75');

        $this->assertDatabaseHas('products', [
            'user_id' => $user->id,
            'sku' => 'KOPI-001',
            'cost_price' => '9000.50',
            'selling_price' => '15000.75',
        ]);
    }

    public function test_product_creation_rejects_negative_prices(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Invalid Product',
                'sku' => 'INVALID-001',
                'cost_price' => -100,
                'selling_price' => -200,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'cost_price',
                'selling_price',
            ]);
    }

    public function test_product_cannot_be_assigned_an_inactive_category(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->create([
            'name' => 'Inactive category',
            'is_active' => false,
        ]);

        $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Product with inactive category',
                'sku' => 'INACTIVE-CATEGORY-01',
                'cost_price' => '5.00',
                'selling_price' => '10.00',
                'category_id' => $category->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_cannot_be_changed_to_an_inactive_category(): void
    {
        $user = User::factory()->create();
        $activeCategory = $user->categories()->create(['name' => 'Active']);
        $inactiveCategory = $user->categories()->create([
            'name' => 'Inactive',
            'is_active' => false,
        ]);
        $product = $this->createProduct($user, ['category_id' => $activeCategory->id]);

        $this->actingAsOwner($user)
            ->putJson("/api/products/{$product->id}", [
                'category_id' => $inactiveCategory->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $activeCategory->id,
        ]);
    }

    public function test_product_keeps_its_category_after_that_category_is_deactivated(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->create(['name' => 'Existing category']);
        $product = $this->createProduct($user, ['category_id' => $category->id]);
        $category->update(['is_active' => false]);

        $this->actingAsOwner($user)
            ->putJson("/api/products/{$product->id}", ['name' => 'Updated product'])
            ->assertOk()
            ->assertJsonPath('data.category_id', $category->id);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $category->id,
            'name' => 'Updated product',
        ]);
    }

    public function test_product_creation_rejects_more_than_two_decimal_places(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Invalid Product',
                'sku' => 'INVALID-002',
                'cost_price' => '100.123',
                'selling_price' => '200.123',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'cost_price',
                'selling_price',
            ]);
    }

    public function test_product_creation_rejects_prices_above_decimal_limit(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Invalid Product',
                'sku' => 'INVALID-003',
                'cost_price' => '10000000000000.00',
                'selling_price' => '10000000000000.00',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'cost_price',
                'selling_price',
            ]);
    }

    public function test_product_rejects_large_json_number_prices_that_cannot_preserve_cents(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Large Price Product',
                'sku' => 'LARGE-PRICE-001',
                'cost_price' => 100000000000.01,
                'selling_price' => 100000000000.01,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['cost_price', 'selling_price']);
    }

    public function test_product_update_rejects_large_json_number_prices_that_cannot_preserve_cents(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct($user);

        $response = $this->actingAsOwner($user)
            ->patchJson('/api/products/'.$product->id, [
                'cost_price' => 100000000000.01,
                'selling_price' => 100000000000.01,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['cost_price', 'selling_price']);
    }

    public function test_owner_can_update_product_with_valid_prices(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct($user);

        $response = $this->actingAsOwner($user)
            ->putJson("/api/products/{$product->id}", [
                'cost_price' => '7500.25',
                'selling_price' => '12500.75',
            ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.cost_price', '7500.25')
            ->assertJsonPath('data.selling_price', '12500.75');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'cost_price' => '7500.25',
            'selling_price' => '12500.75',
        ]);
    }

    public function test_product_update_rejects_invalid_prices(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct($user);

        $response = $this->actingAsOwner($user)
            ->putJson("/api/products/{$product->id}", [
                'cost_price' => '100.999',
                'selling_price' => '10000000000000.00',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'cost_price',
                'selling_price',
            ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'cost_price' => '5000.00',
            'selling_price' => '10000.00',
        ]);
    }

    public function test_owner_cannot_access_another_owners_product(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();

        $product = $this->createProduct($ownerA);

        $response = $this->actingAsOwner($ownerB)
            ->getJson("/api/products/{$product->id}");

        $response->assertNotFound();
    }

    public function test_owner_can_create_product_with_maximum_unsigned_integer_stock(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Max Stock Product',
                'sku' => 'MAX-STOCK-001',
                'cost_price' => 1000,
                'selling_price' => 2000,
                'stock' => 4294967295,
                'minimum_stock' => 4294967295,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.stock', 4294967295)
            ->assertJsonPath('data.minimum_stock', 4294967295);

        $this->assertDatabaseHas('products', [
            'user_id' => $user->id,
            'sku' => 'MAX-STOCK-001',
            'stock' => 4294967295,
            'minimum_stock' => 4294967295,
        ]);
    }

    public function test_product_creation_rejects_stock_above_maximum(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Overflow Stock Product',
                'sku' => 'OVERFLOW-STOCK-001',
                'cost_price' => 1000,
                'selling_price' => 2000,
                'stock' => 4294967296,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['stock']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_creation_rejects_minimum_stock_above_maximum(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/products', [
                'name' => 'Overflow Min Stock Product',
                'sku' => 'OVERFLOW-MIN-001',
                'cost_price' => 1000,
                'selling_price' => 2000,
                'minimum_stock' => 4294967296,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['minimum_stock']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_update_rejects_stock_and_minimum_stock_above_maximum(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct($user, [
            'stock' => 20,
            'minimum_stock' => 5,
        ]);

        $response = $this->actingAsOwner($user)
            ->putJson("/api/products/{$product->id}", [
                'stock' => 4294967296,
                'minimum_stock' => 4294967296,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['stock', 'minimum_stock']);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 20,
            'minimum_stock' => 5,
        ]);
    }

    public function test_next_sku_generates_initial_sku_from_product_name(): void
    {
        $owner = User::factory()->create();

        $this->actingAsOwner($owner)
            ->getJson('/api/products/next-sku?name=Susu%20Bubuk')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.sku', 'SUSU-BUBUK-001');
    }

    public function test_next_sku_continues_sequence_when_prefix_is_already_used_by_owner(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();

        $this->createProduct($owner, [
            'name' => 'Susu Bubuk',
            'sku' => 'SUSU-BUBUK-001',
        ]);
        $this->createProduct($owner, [
            'name' => 'Susu Bubuk',
            'sku' => 'SUSU-BUBUK-003',
            'is_active' => false,
        ]);
        $this->createProduct($owner, [
            'name' => 'Susu Bubuk Vanilla',
            'sku' => 'SUSU-BUBUK-VANILLA-010',
        ]);
        $this->createProduct($otherOwner, [
            'name' => 'Susu Bubuk',
            'sku' => 'SUSU-BUBUK-099',
        ]);

        $this->actingAsOwner($owner)
            ->getJson('/api/products/next-sku?name=Susu%20Bubuk')
            ->assertOk()
            ->assertJsonPath('data.sku', 'SUSU-BUBUK-004');
    }

    public function test_next_sku_handles_empty_or_symbol_only_name(): void
    {
        $owner = User::factory()->create();

        $this->actingAsOwner($owner)
            ->getJson('/api/products/next-sku?name=---')
            ->assertOk()
            ->assertJsonPath('data.sku', '');
    }

    public function test_owner_can_create_product_with_manual_sku_and_duplicate_sku_is_rejected(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();

        $this->actingAsOwner($owner)
            ->postJson('/api/products', [
                'name' => 'Susu Bubuk',
                'sku' => 'CUSTOM-SB-01',
                'cost_price' => 10000,
                'selling_price' => 15000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.sku', 'CUSTOM-SB-01');

        // Exact duplicate for same owner is rejected
        $this->actingAsOwner($owner)
            ->postJson('/api/products', [
                'name' => 'Susu Bubuk Lain',
                'sku' => 'CUSTOM-SB-01',
                'cost_price' => 11000,
                'selling_price' => 16000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sku']);

        // Case-insensitive / padded duplicate for same owner is rejected
        $this->actingAsOwner($owner)
            ->postJson('/api/products', [
                'name' => 'Susu Bubuk Lain',
                'sku' => '  custom-sb-01  ',
                'cost_price' => 11000,
                'selling_price' => 16000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sku']);

        // Different business owner can use the same SKU
        $this->actingAsOwner($otherOwner)
            ->postJson('/api/products', [
                'name' => 'Susu Bubuk',
                'sku' => 'CUSTOM-SB-01',
                'cost_price' => 10000,
                'selling_price' => 15000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.sku', 'CUSTOM-SB-01');
    }

    public function test_updating_product_name_keeps_existing_sku_and_rejects_duplicate_sku(): void
    {
        $owner = User::factory()->create();
        $productA = $this->createProduct($owner, [
            'name' => 'Produk Lama',
            'sku' => 'OLD-SKU-001',
        ]);
        $productB = $this->createProduct($owner, [
            'name' => 'Produk Kedua',
            'sku' => 'OLD-SKU-002',
        ]);

        // Updating name (and sending existing SKU) keeps old SKU untouched
        $this->actingAsOwner($owner)
            ->putJson("/api/products/{$productA->id}", [
                'name' => 'Produk Lama Renamed',
                'sku' => 'OLD-SKU-001',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Produk Lama Renamed')
            ->assertJsonPath('data.sku', 'OLD-SKU-001');

        // Updating SKU to another product's SKU of the same owner fails
        $this->actingAsOwner($owner)
            ->putJson("/api/products/{$productA->id}", [
                'sku' => 'old-sku-002',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sku']);

        $this->assertDatabaseHas('products', [
            'id' => $productA->id,
            'sku' => 'OLD-SKU-001',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $productB->id,
            'sku' => 'OLD-SKU-002',
        ]);
    }
}
