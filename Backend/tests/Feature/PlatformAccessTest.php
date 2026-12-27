<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role, string $status = User::STATUS_ACTIVE, array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'password' => Hash::make('Password123!'),
        ], $overrides));

        $user->forceFill([
            'role' => $role,
            'status' => $status,
        ])->save();

        return $user->fresh();
    }

    public function test_platform_owner_can_login_and_receives_role_in_response(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER, User::STATUS_ACTIVE, [
            'email' => 'owner@senvara.com',
            'name' => 'SENVARA Platform Owner',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'owner@senvara.com',
            'password' => 'Password123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.id', $owner->id)
            ->assertJsonPath('user.email', 'owner@senvara.com')
            ->assertJsonPath('user.role', User::ROLE_PLATFORM_OWNER);
    }

    public function test_inactive_platform_owner_cannot_login(): void
    {
        $this->createUserWithRole(User::ROLE_PLATFORM_OWNER, User::STATUS_INACTIVE, [
            'email' => 'inactive-owner@senvara.com',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'inactive-owner@senvara.com',
            'password' => 'Password123!',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Account is inactive.');
    }

    public function test_platform_owner_can_fetch_real_statistics_and_business_accounts(): void
    {
        $platformOwner = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER);
        $activeBusiness = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE, [
            'name' => 'Kopi Nusantara',
        ]);

        $this->createUserWithRole(User::ROLE_BUSINESS_OWNER, User::STATUS_INACTIVE, [
            'name' => 'Toko Arsip',
        ]);

        $activeBusiness->products()->create([
            'name' => 'Espresso',
            'sku' => 'ESP-001',
            'cost_price' => '5000.00',
            'selling_price' => '15000.00',
            'stock' => 10,
            'minimum_stock' => 2,
            'unit' => 'cup',
            'is_active' => true,
        ]);

        $activeBusiness->sales()->create([
            'invoice_number' => 'INV-001',
            'sold_at' => now(),
            'subtotal' => '15000.00',
            'discount' => '0.00',
            'total' => '15000.00',
            'total_cost' => '5000.00',
            'gross_profit' => '10000.00',
            'payment_method' => 'cash',
        ]);

        $token = JWTAuth::fromUser($platformOwner);

        $this->withToken($token)
            ->getJson('/api/platform/monitoring/statistics')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.business_accounts.total', 2)
            ->assertJsonPath('data.business_accounts.active', 1)
            ->assertJsonPath('data.business_accounts.inactive', 1)
            ->assertJsonPath('data.platform_overview.total_products', 1)
            ->assertJsonPath('data.platform_overview.total_sales', 1)
            ->assertJsonPath('data.business_activity.total_transactions', 1)
            ->assertJsonPath('data.ai_usage.total_requests', 0)
            ->assertJsonPath('data.ai_usage.successful_requests', 0)
            ->assertJsonPath('data.ai_usage.failed_requests', 0);

        $this->withToken($token)
            ->getJson('/api/platform/business-accounts?search=Kopi&status=active&page=1&per_page=15')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.display_name', 'Kopi Nusantara')
            ->assertJsonPath('data.items.0.status', 'active');
    }

    public function test_platform_admin_can_access_full_aggregate_monitoring_statistics(): void
    {
        $platformAdmin = $this->createUserWithRole(User::ROLE_PLATFORM_ADMIN);

        $this->createUserWithRole(
            User::ROLE_BUSINESS_OWNER,
            User::STATUS_ACTIVE,
        );

        $token = JWTAuth::fromUser($platformAdmin);

        $response = $this->withToken($token)
            ->getJson('/api/platform/monitoring/statistics');

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.business_accounts.total', 1)
            ->assertJsonPath('data.business_accounts.active', 1)
            ->assertJsonPath('data.business_accounts.inactive', 0)
            ->assertJsonPath('data.platform_overview.total_products', 0)
            ->assertJsonPath('data.platform_overview.total_sales', 0)
            ->assertJsonPath('data.business_activity.total_transactions', 0)
            ->assertJsonPath('data.ai_usage.total_requests', 0);

        $this->assertSame([
            'business_accounts',
            'business_activity',
            'platform_overview',
            'ai_usage',
        ], array_keys($response->json('data')));

        $this->assertCount(7, $response->json('data.ai_usage.tools'));
    }

    public function test_unauthenticated_requests_to_platform_endpoints_return_401(): void
    {
        $this->getJson('/api/platform/monitoring/statistics')->assertUnauthorized();
        $this->getJson('/api/platform/business-accounts')->assertUnauthorized();
    }

    public function test_business_owner_cannot_access_platform_endpoints(): void
    {
        $businessOwner = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);
        $token = JWTAuth::fromUser($businessOwner);

        $this->withToken($token)
            ->getJson('/api/platform/monitoring/statistics')
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/platform/business-accounts')
            ->assertForbidden();
    }

    public function test_platform_owner_cannot_access_business_owner_endpoints(): void
    {
        $platformOwner = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER);
        $token = JWTAuth::fromUser($platformOwner);

        $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/products')
            ->assertForbidden();

        Auth::forgetGuards();
    }

    public function test_inactive_platform_admin_cannot_continue_using_existing_token(): void
    {
        $platformAdmin = $this->createUserWithRole(
            User::ROLE_PLATFORM_ADMIN,
            User::STATUS_ACTIVE,
        );

        $token = JWTAuth::fromUser($platformAdmin);

        $platformAdmin->forceFill([
            'status' => User::STATUS_INACTIVE,
        ])->save();

        $response = $this->withToken($token)
            ->getJson('/api/platform/monitoring/statistics');

        $response->assertUnauthorized()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Account is inactive.')
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');
    }

    public function test_inactive_business_owner_cannot_continue_using_existing_token(): void
    {
        $businessOwner = $this->createUserWithRole(
            User::ROLE_BUSINESS_OWNER,
            User::STATUS_ACTIVE,
        );

        $token = JWTAuth::fromUser($businessOwner);

        $businessOwner->forceFill([
            'status' => User::STATUS_INACTIVE,
        ])->save();

        $response = $this->withToken($token)
            ->getJson('/api/dashboard');

        $response->assertUnauthorized()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Account is inactive.')
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');
    }
}
