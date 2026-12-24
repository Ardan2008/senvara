<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class OwnerIdentitySecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_user_id_cannot_change_the_authenticated_owner(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $token = JWTAuth::fromUser($ownerA);

        $categoryResponse = $this->withToken($token)->postJson('/api/categories', [
            'name' => 'Owner A Category',
            'user_id' => $ownerB->id,
        ]);
        $categoryResponse->assertCreated();
        $this->assertDatabaseHas('categories', [
            'id' => $categoryResponse->json('data.id'),
            'user_id' => $ownerA->id,
        ]);

        $productResponse = $this->withToken($token)->postJson('/api/products', [
            'name' => 'Owner A Product',
            'sku' => 'OWNER-A-01',
            'cost_price' => 10,
            'selling_price' => 20,
            'stock' => 5,
            'user_id' => $ownerB->id,
        ]);
        $productResponse->assertCreated();
        $this->assertDatabaseHas('products', [
            'id' => $productResponse->json('data.id'),
            'user_id' => $ownerA->id,
        ]);

        $foreignCategory = $ownerB->categories()->create(['name' => 'Owner B Category']);
        $this->withToken($token)->postJson('/api/products', [
            'name' => 'Invalid Cross Owner Product',
            'sku' => 'OWNER-A-FOREIGN-CATEGORY',
            'cost_price' => 10,
            'selling_price' => 20,
            'category_id' => $foreignCategory->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('category_id');

        $expenseResponse = $this->withToken($token)->postJson('/api/expenses', [
            'name' => 'Owner A Expense',
            'category' => 'Operations',
            'amount' => '12.00',
            'expense_date' => '2026-12-21',
            'user_id' => $ownerB->id,
        ]);
        $expenseResponse->assertCreated();
        $this->assertDatabaseHas('expenses', [
            'id' => $expenseResponse->json('data.id'),
            'user_id' => $ownerA->id,
        ]);

        $foreignSale = $ownerB->sales()->create([
            'invoice_number' => 'OWNER-B-SALE',
            'sold_at' => '2026-12-21 10:00:00',
            'subtotal' => '0.00',
            'discount' => '0.00',
            'total' => '0.00',
            'total_cost' => '0.00',
            'gross_profit' => '0.00',
        ]);

        $saleResponse = $this->withToken($token)->postJson('/api/sales', [
            'user_id' => $ownerB->id,
            'sale_id' => $foreignSale->id,
            'items' => [[
                'product_id' => $productResponse->json('data.id'),
                'quantity' => 1,
            ]],
        ]);
        $saleResponse->assertCreated();
        $this->assertDatabaseHas('sales', [
            'id' => $saleResponse->json('data.id'),
            'user_id' => $ownerA->id,
        ]);
        $this->assertDatabaseCount('sale_items', 1);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $saleResponse->json('data.id'),
            'product_id' => $productResponse->json('data.id'),
        ]);
    }

    public function test_owner_cannot_read_update_or_delete_another_owners_category(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $category = $ownerB->categories()->create(['name' => 'Private Category']);
        $token = JWTAuth::fromUser($ownerA);

        $this->withToken($token)->getJson("/api/categories/{$category->id}")->assertNotFound();
        $this->withToken($token)->putJson("/api/categories/{$category->id}", ['name' => 'Changed'])->assertNotFound();
        $this->withToken($token)->deleteJson("/api/categories/{$category->id}")->assertNotFound();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'user_id' => $ownerB->id,
            'name' => 'Private Category',
        ]);
    }

    public function test_owner_cannot_update_or_delete_another_owners_product_or_expense(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $product = $ownerB->products()->create([
            'name' => 'Private Product',
            'sku' => 'PRIVATE-01',
            'cost_price' => 10,
            'selling_price' => 20,
            'stock' => 3,
            'minimum_stock' => 1,
            'unit' => 'pcs',
            'is_active' => true,
        ]);
        $expense = $ownerB->expenses()->create([
            'name' => 'Private Expense',
            'category' => 'Operations',
            'amount' => '12.00',
            'expense_date' => '2026-12-21',
        ]);
        $token = JWTAuth::fromUser($ownerA);

        $this->withToken($token)->putJson("/api/products/{$product->id}", [
            'name' => 'Changed Product', 'user_id' => $ownerA->id,
        ])->assertNotFound();
        $this->withToken($token)->deleteJson("/api/products/{$product->id}")->assertNotFound();
        $this->withToken($token)->putJson("/api/expenses/{$expense->id}", [
            'name' => 'Changed Expense', 'user_id' => $ownerA->id,
        ])->assertNotFound();
        $this->withToken($token)->deleteJson("/api/expenses/{$expense->id}")->assertNotFound();

        $this->assertDatabaseHas('products', [
            'id' => $product->id, 'user_id' => $ownerB->id, 'name' => 'Private Product',
        ]);
        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id, 'user_id' => $ownerB->id, 'name' => 'Private Expense',
        ]);
    }

    public function test_owner_updates_cannot_transfer_ownership_or_attach_a_foreign_category(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $categoryA = $ownerA->categories()->create(['name' => 'Owner A Category']);
        $foreignCategory = $ownerB->categories()->create(['name' => 'Owner B Category']);
        $product = $ownerA->products()->create([
            'category_id' => $categoryA->id,
            'name' => 'Owner A Product',
            'sku' => 'UPDATE-A-01',
            'cost_price' => 10,
            'selling_price' => 20,
            'stock' => 2,
            'minimum_stock' => 1,
            'unit' => 'pcs',
            'is_active' => true,
        ]);
        $expense = $ownerA->expenses()->create([
            'name' => 'Owner A Expense',
            'category' => 'Operations',
            'amount' => '10.00',
            'expense_date' => '2026-12-21',
        ]);
        $token = JWTAuth::fromUser($ownerA);

        $this->withToken($token)->putJson("/api/categories/{$categoryA->id}", [
            'name' => 'Owner A Category Updated',
            'user_id' => $ownerB->id,
        ])->assertOk();

        $this->withToken($token)->putJson("/api/products/{$product->id}", [
            'name' => 'Owner A Product Updated',
            'user_id' => $ownerB->id,
        ])->assertOk();

        $this->withToken($token)->putJson("/api/products/{$product->id}", [
            'category_id' => $foreignCategory->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('category_id');

        $this->withToken($token)->putJson("/api/expenses/{$expense->id}", [
            'name' => 'Owner A Expense Updated',
            'user_id' => $ownerB->id,
        ])->assertOk();

        $this->assertDatabaseHas('categories', [
            'id' => $categoryA->id,
            'user_id' => $ownerA->id,
            'name' => 'Owner A Category Updated',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'user_id' => $ownerA->id,
            'category_id' => $categoryA->id,
            'name' => 'Owner A Product Updated',
        ]);
        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'user_id' => $ownerA->id,
            'name' => 'Owner A Expense Updated',
        ]);
        $this->assertDatabaseHas('categories', [
            'id' => $foreignCategory->id,
            'user_id' => $ownerB->id,
            'name' => 'Owner B Category',
        ]);
    }

    public function test_sale_cannot_use_another_owners_product(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $product = $ownerB->products()->create([
            'name' => 'Private Product',
            'sku' => 'PRIVATE-SALE-01',
            'cost_price' => 10,
            'selling_price' => 20,
            'stock' => 3,
            'minimum_stock' => 1,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $this->withToken(JWTAuth::fromUser($ownerA))
            ->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseMissing('sales', ['user_id' => $ownerA->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 3]);
    }

    public function test_ai_tool_cannot_use_another_owners_product_id(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $product = $ownerB->products()->create([
            'name' => 'Owner B Private Product',
            'sku' => 'OWNER-B-01',
            'cost_price' => 10,
            'selling_price' => 20,
            'stock' => 3,
            'minimum_stock' => 1,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $this->mock(GeminiService::class, function ($mock) use ($product) {
            $mock->shouldReceive('generateContent')->once()->andReturn(json_encode([
                'tool' => 'generate_promotion_idea',
                'arguments' => ['product_id' => $product->id],
            ]));
            $mock->shouldReceive('generateContent')->once()->andReturn('Tidak ada produk yang tersedia.');
        });

        $this->withToken(JWTAuth::fromUser($ownerA))
            ->postJson('/api/ai/chat', ['message' => 'Buat promosi untuk ID produk '.$product->id])
            ->assertOk()
            ->assertJsonPath('data.tool_used', 'generate_promotion_idea')
            ->assertJsonPath('data.tool_data.total', 0)
            ->assertJsonPath('data.tool_data.products', []);
    }

    public function test_protected_owner_identity_follows_the_current_jwt_between_requests(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $product = $ownerA->products()->create([
            'name' => 'Owner A Product', 'sku' => 'OWNER-A-SALE', 'cost_price' => 1,
            'selling_price' => 2, 'stock' => 2, 'minimum_stock' => 0, 'unit' => 'pcs', 'is_active' => true,
        ]);
        $sale = $ownerA->sales()->create([
            'invoice_number' => 'OWNER-A-SALE', 'sold_at' => '2026-12-21 10:00:00',
            'subtotal' => '2.00', 'discount' => '0.00', 'total' => '2.00',
            'total_cost' => '1.00', 'gross_profit' => '1.00', 'payment_method' => 'cash',
        ]);

        $tokenA = JWTAuth::fromUser($ownerA);
        $tokenB = JWTAuth::fromUser($ownerB);
        $this->assertSame((string) $ownerB->id, (string) JWTAuth::setToken($tokenB)->getPayload()->get('sub'));

        $this->withToken($tokenA)
            ->getJson('/api/auth/profile')->assertOk()->assertJsonPath('user.id', $ownerA->id);
        $this->withToken($tokenB)
            ->getJson('/api/auth/profile')->assertOk()->assertJsonPath('user.id', $ownerB->id);
        $this->withToken($tokenB)
            ->getJson("/api/sales/{$sale->id}")->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'user_id' => $ownerA->id]);
    }
}
