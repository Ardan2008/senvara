<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class PlatformBusinessAccountControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createPlatformOwner(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_PLATFORM_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function createBusinessOwner(
        string $status = User::STATUS_ACTIVE
    ): User {
        return User::factory()->create([
            'role' => User::ROLE_BUSINESS_OWNER,
            'status' => $status,
        ]);
    }

    private function platformOwnerHeaders(): array
    {
        $owner = $this->createPlatformOwner();

        return [
            'Authorization' => 'Bearer '.JWTAuth::fromUser($owner),
            'Accept' => 'application/json',
        ];
    }

    public function test_owner_can_list_business_accounts(): void
    {
        $business = $this->createBusinessOwner();
        $headers = $this->platformOwnerHeaders();

        $response = $this->getJson(
            '/api/platform/business-accounts',
            $headers
        );

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $business->id)
            ->assertJsonPath(
                'data.items.0.display_name',
                $business->name
            )
            ->assertJsonPath('data.items.0.status', 'active');
    }

    public function test_owner_can_filter_business_accounts_by_status(): void
    {
        $this->createBusinessOwner(User::STATUS_ACTIVE);
        $inactive = $this->createBusinessOwner(
            User::STATUS_INACTIVE
        );

        $response = $this->getJson(
            '/api/platform/business-accounts?status=inactive',
            $this->platformOwnerHeaders()
        );

        $response->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $inactive->id)
            ->assertJsonPath('data.items.0.status', 'inactive');
    }

    public function test_owner_can_view_business_account_details(): void
    {
        $business = $this->createBusinessOwner();

        $response = $this->getJson(
            "/api/platform/business-accounts/{$business->id}",
            $this->platformOwnerHeaders()
        );

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $business->id)
            ->assertJsonPath('data.email', $business->email)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.total_products', 0)
            ->assertJsonPath('data.total_sales', 0)
            ->assertJsonStructure([
                'status',
                'data' => [
                    'id',
                    'display_name',
                    'email',
                    'registered_at',
                    'status',
                    'total_products',
                    'total_sales',
                ],
            ]);
    }

    public function test_owner_can_deactivate_business_account(): void
    {
        $business = $this->createBusinessOwner();

        $response = $this->patchJson(
            "/api/platform/business-accounts/{$business->id}/status",
            ['status' => User::STATUS_INACTIVE],
            $this->platformOwnerHeaders()
        );

        $response->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('users', [
            'id' => $business->id,
            'status' => User::STATUS_INACTIVE,
        ]);
    }

    public function test_owner_can_activate_business_account(): void
    {
        $business = $this->createBusinessOwner(
            User::STATUS_INACTIVE
        );

        $response = $this->patchJson(
            "/api/platform/business-accounts/{$business->id}/status",
            ['status' => User::STATUS_ACTIVE],
            $this->platformOwnerHeaders()
        );

        $response->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('users', [
            'id' => $business->id,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_missing_business_account_returns_not_found(): void
    {
        $response = $this->getJson(
            '/api/platform/business-accounts/999999',
            $this->platformOwnerHeaders()
        );

        $response->assertNotFound()
            ->assertJsonPath('status', 'error');
    }

    public function test_invalid_status_returns_validation_error(): void
    {
        $business = $this->createBusinessOwner();

        $response = $this->patchJson(
            "/api/platform/business-accounts/{$business->id}/status",
            ['status' => 'unknown'],
            $this->platformOwnerHeaders()
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('users', [
            'id' => $business->id,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_business_account_status_can_cycle_without_changing_account_identity(): void
    {
        $business = $this->createBusinessOwner();
        $headers = $this->platformOwnerHeaders();

        $originalName = $business->name;
        $originalEmail = $business->email;

        $this->patchJson(
            "/api/platform/business-accounts/{$business->id}/status",
            ['status' => User::STATUS_INACTIVE],
            $headers
        )->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('users', [
            'id' => $business->id,
            'name' => $originalName,
            'email' => $originalEmail,
            'role' => User::ROLE_BUSINESS_OWNER,
            'status' => User::STATUS_INACTIVE,
        ]);

        $this->patchJson(
            "/api/platform/business-accounts/{$business->id}/status",
            ['status' => User::STATUS_ACTIVE],
            $headers
        )->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('users', [
            'id' => $business->id,
            'name' => $originalName,
            'email' => $originalEmail,
            'role' => User::ROLE_BUSINESS_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_business_data_is_preserved_after_deactivation_and_reactivation(): void
    {
        $business = $this->createBusinessOwner();
        $headers = $this->platformOwnerHeaders();

        $product = $business->products()->create([
            'name' => 'Premium Coffee',
            'sku' => 'COFFEE-001',
            'description' => 'Premium coffee product',
            'cost_price' => 9000,
            'selling_price' => 18000,
            'stock' => 45,
            'minimum_stock' => 10,
            'unit' => 'bottle',
            'is_active' => true,
        ]);

        $sale = $business->sales()->create([
            'invoice_number' => 'SV-TEST-001',
            'sold_at' => now(),
            'subtotal' => 36000,
            'discount' => 0,
            'total' => 36000,
            'total_cost' => 18000,
            'gross_profit' => 18000,
            'payment_method' => 'cash',
            'notes' => 'Preservation test',
        ]);

        $this->patchJson(
            "/api/platform/business-accounts/{$business->id}/status",
            ['status' => User::STATUS_INACTIVE],
            $headers
        )->assertOk();

        $this->patchJson(
            "/api/platform/business-accounts/{$business->id}/status",
            ['status' => User::STATUS_ACTIVE],
            $headers
        )->assertOk();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'user_id' => $business->id,
            'sku' => 'COFFEE-001',
            'stock' => 45,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'user_id' => $business->id,
            'invoice_number' => 'SV-TEST-001',
            'total' => 36000,
        ]);

        $details = $this->getJson(
            "/api/platform/business-accounts/{$business->id}",
            $headers
        );

        $details->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.total_products', 1)
            ->assertJsonPath('data.total_sales', 1);
    }
}
