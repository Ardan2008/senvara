<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserAccountFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_role_and_status_columns_default_to_business_owner_and_active(): void
    {
        $user = User::factory()->create();

        $this->assertTrue(Schema::hasColumn('users', 'role'));
        $this->assertTrue(Schema::hasColumn('users', 'status'));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => User::ROLE_BUSINESS_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_role_and_status_values_are_not_mass_assignable(): void
    {
        $user = User::create([
            'name' => 'Registration Attempt',
            'email' => 'registration-attempt@example.com',
            'password' => 'Password123!',
            'role' => User::ROLE_PLATFORM_OWNER,
            'status' => User::STATUS_INACTIVE,
        ]);
        $user->refresh();

        $this->assertSame(User::ROLE_BUSINESS_OWNER, $user->role);
        $this->assertSame(User::STATUS_ACTIVE, $user->status);
    }

    public function test_updating_account_status_keeps_business_records_attached_to_the_same_user(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->create(['name' => 'Existing category']);
        $product = $user->products()->create([
            'category_id' => $category->id,
            'name' => 'Existing product',
            'sku' => 'EXISTING-001',
            'cost_price' => '10.00',
            'selling_price' => '15.00',
            'stock' => 8,
            'minimum_stock' => 2,
        ]);

        $user->forceFill(['status' => User::STATUS_INACTIVE])->save();

        $this->assertSame($user->id, $user->fresh()->id);
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'user_id' => $user->id,
            'category_id' => $category->id,
        ]);
    }
}
