<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class PlatformAdminControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(
        string $role,
        string $status = User::STATUS_ACTIVE,
        array $overrides = [],
    ): User {
        $user = User::factory()->create(array_merge([
            'password' => Hash::make('Password123!'),
        ], $overrides));

        $user->forceFill([
            'role' => $role,
            'status' => $status,
        ])->save();

        return $user->fresh();
    }

    public function test_unauthenticated_and_non_owner_roles_cannot_access_admin_endpoints(): void
    {
        $admin = $this->createUserWithRole(User::ROLE_PLATFORM_ADMIN);
        $businessOwner = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);

        $this->getJson('/api/platform/admins')->assertUnauthorized();
        $this->postJson('/api/platform/admins', [])->assertUnauthorized();
        $this->getJson("/api/platform/admins/{$admin->id}")->assertUnauthorized();
        $this->putJson("/api/platform/admins/{$admin->id}", [])->assertUnauthorized();
        $this->patchJson("/api/platform/admins/{$admin->id}/status", [])->assertUnauthorized();
        $this->deleteJson("/api/platform/admins/{$admin->id}")->assertUnauthorized();

        foreach ([$admin, $businessOwner] as $user) {
            $token = JWTAuth::fromUser($user);

            $this->withToken($token)->getJson('/api/platform/admins')->assertForbidden();

            $this->withToken($token)->postJson('/api/platform/admins', [
                'name' => 'Unauthorized',
                'email' => 'unauth@senvara.com',
            ])->assertForbidden();

            $this->withToken($token)->getJson("/api/platform/admins/{$admin->id}")->assertForbidden();

            $this->withToken($token)->putJson("/api/platform/admins/{$admin->id}", [
                'name' => 'Changed',
                'email' => 'changed@senvara.com',
            ])->assertForbidden();

            $this->withToken($token)->patchJson("/api/platform/admins/{$admin->id}/status", [
                'status' => User::STATUS_INACTIVE,
            ])->assertForbidden();

            $this->withToken($token)->deleteJson("/api/platform/admins/{$admin->id}")->assertForbidden();

            Auth::forgetGuards();
        }
    }

    public function test_platform_owner_can_create_admin_and_forces_role_platform_admin(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER);
        $businessOwner = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);
        $token = JWTAuth::fromUser($owner);

        $response = $this->withToken($token)->postJson('/api/platform/admins', [
            'name' => 'Operations Admin',
            'email' => 'Ops.Admin@Senvara.com',
            'role' => User::ROLE_PLATFORM_OWNER,
            'notes' => 'Primary operations administrator.',
            'password' => 'SecureAdmin123!',
            'password_confirmation' => 'SecureAdmin123!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Operations Admin')
            ->assertJsonPath('data.email', 'ops.admin@senvara.com')
            ->assertJsonPath('data.role', User::ROLE_PLATFORM_ADMIN)
            ->assertJsonPath('data.status', User::STATUS_ACTIVE)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $createdId = $response->json('data.id');

        $this->assertDatabaseHas('users', [
            'id' => $createdId,
            'email' => 'ops.admin@senvara.com',
            'role' => User::ROLE_PLATFORM_ADMIN,
            'status' => User::STATUS_ACTIVE,
            'notes' => 'Primary operations administrator.',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $businessOwner->id,
            'role' => User::ROLE_BUSINESS_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_notes_validation_supports_null_empty_500_chars_and_rejects_501_chars(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER);
        $token = JWTAuth::fromUser($owner);

        // Null notes.
        $nullResponse = $this->withToken($token)->postJson('/api/platform/admins', [
            'name' => 'Null Notes Admin',
            'email' => 'null-notes@senvara.com',
            'notes' => null,
            'password' => 'SecureAdmin123!',
            'password_confirmation' => 'SecureAdmin123!',
        ]);

        $nullResponse->assertCreated();
        $this->assertNull(User::find($nullResponse->json('data.id'))->notes);

        // Empty string notes -> stored as null.
        $emptyResponse = $this->actingAs($owner, 'api')->postJson('/api/platform/admins', [
            'name' => 'Empty Notes Admin',
            'email' => 'empty-notes@senvara.com',
            'password' => 'SecureAdmin123!',
            'password_confirmation' => 'SecureAdmin123!',
            'notes' => '   ',
        ]);

        $emptyResponse->assertCreated();
        $this->assertNull(User::find($emptyResponse->json('data.id'))->notes);

        // Exactly 500 characters.
        $exact500 = str_repeat('a', 500);

        $maxResponse = $this->withToken($token)->postJson('/api/platform/admins', [
            'name' => 'Max Notes Admin',
            'email' => 'max-notes@senvara.com',
            'password' => 'SecureAdmin123!',
            'password_confirmation' => 'SecureAdmin123!',
            'notes' => $exact500,
        ]);

        $maxResponse->assertCreated();

        $this->assertSame(
            $exact500,
            User::find($maxResponse->json('data.id'))->notes,
        );

        // 501 characters -> 422.
        $overResponse = $this->withToken($token)->postJson('/api/platform/admins', [
            'name' => 'Over Notes Admin',
            'email' => 'over-notes@senvara.com',
            'password' => 'SecureAdmin123!',
            'password_confirmation' => 'SecureAdmin123!',
            'notes' => str_repeat('b', 501),
        ]);

        $overResponse->assertUnprocessable()
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['notes']);
    }

    public function test_list_returns_only_platform_admins_with_summary_search_filter_and_pagination(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER);

        $this->createUserWithRole(
            User::ROLE_BUSINESS_OWNER,
            User::STATUS_ACTIVE,
            ['name' => 'Biz Owner'],
        );

        $token = JWTAuth::fromUser($owner);

        // Empty state first.
        $this->withToken($token)->getJson('/api/platform/admins')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.summary.total_admins', 0)
            ->assertJsonPath('data.summary.active_admins', 0)
            ->assertJsonPath('data.summary.inactive_admins', 0)
            ->assertJsonPath('data.pagination.current_page', 1)
            ->assertJsonPath('data.pagination.per_page', 15)
            ->assertJsonPath('data.pagination.last_page', 1)
            ->assertJsonPath('data.pagination.total', 0);

        $this->createUserWithRole(
            User::ROLE_PLATFORM_ADMIN,
            User::STATUS_ACTIVE,
            [
                'name' => 'Alpha Admin',
                'email' => 'alpha@senvara.com',
            ],
        );

        $this->createUserWithRole(
            User::ROLE_PLATFORM_ADMIN,
            User::STATUS_ACTIVE,
            [
                'name' => 'Beta Admin',
                'email' => 'beta@senvara.com',
            ],
        );

        $this->createUserWithRole(
            User::ROLE_PLATFORM_ADMIN,
            User::STATUS_INACTIVE,
            [
                'name' => 'Gamma Admin',
                'email' => 'gamma@senvara.com',
            ],
        );

        // Paginated list & summary invariant.
        $listResponse = $this->withToken($token)->getJson('/api/platform/admins?per_page=2&page=1');

        $listResponse->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.summary.total_admins', 3)
            ->assertJsonPath('data.summary.active_admins', 2)
            ->assertJsonPath('data.summary.inactive_admins', 1)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.pagination.total', 3);

        // Search by email (case-insensitive).
        $this->withToken($token)->getJson('/api/platform/admins?search=ALPHA@')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.email', 'alpha@senvara.com');

        // Filter by status.
        $this->withToken($token)->getJson('/api/platform/admins?status=inactive')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.name', 'Gamma Admin');

        // Out-of-range page preserves total.
        $this->withToken($token)->getJson('/api/platform/admins?page=99&per_page=2')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination.total', 3);

        // Invalid query params rejected with 422.
        $this->withToken($token)->getJson('/api/platform/admins?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);

        $this->withToken($token)->getJson('/api/platform/admins?status=suspended')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_show_update_status_and_delete_crud_and_role_isolation(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER);
        $businessOwner = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);

        $admin = $this->createUserWithRole(
            User::ROLE_PLATFORM_ADMIN,
            User::STATUS_ACTIVE,
            [
                'name' => 'Initial Admin',
                'email' => 'initial@senvara.com',
            ],
        );

        $token = JWTAuth::fromUser($owner);

        // Cannot view/edit/change status/delete business_owner or platform_owner.
        foreach ([$businessOwner->id, $owner->id, 999999] as $nonAdminId) {
            $this->withToken($token)->getJson("/api/platform/admins/{$nonAdminId}")->assertNotFound();

            $this->withToken($token)->putJson("/api/platform/admins/{$nonAdminId}", [
                'name' => 'Blocked',
                'email' => 'blocked@senvara.com',
            ])->assertNotFound();

            $this->withToken($token)->patchJson("/api/platform/admins/{$nonAdminId}/status", [
                'status' => User::STATUS_INACTIVE,
            ])->assertNotFound();

            $this->withToken($token)->deleteJson("/api/platform/admins/{$nonAdminId}")->assertNotFound();
        }

        // Show detail.
        $this->withToken($token)->getJson("/api/platform/admins/{$admin->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $admin->id)
            ->assertJsonPath('data.name', 'Initial Admin')
            ->assertJsonPath('data.email', 'initial@senvara.com')
            ->assertJsonPath('data.role', User::ROLE_PLATFORM_ADMIN);

        // Update with same email allowed.
        $this->withToken($token)->putJson("/api/platform/admins/{$admin->id}", [
            'name' => 'Updated Admin',
            'email' => 'INITIAL@senvara.com',
            'role' => User::ROLE_PLATFORM_OWNER,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Admin')
            ->assertJsonPath('data.email', 'initial@senvara.com')
            ->assertJsonPath('data.role', User::ROLE_PLATFORM_ADMIN);

        // Duplicate email rejected.
        $this->withToken($token)->putJson("/api/platform/admins/{$admin->id}", [
            'name' => 'Updated Admin',
            'email' => $businessOwner->email,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        // Invalid status rejected.
        $this->withToken($token)->patchJson("/api/platform/admins/{$admin->id}/status", [
            'status' => 'deleted',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // Delete admin.
        $this->withToken($token)->deleteJson("/api/platform/admins/{$admin->id}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->withToken($token)->getJson("/api/platform/admins/{$admin->id}")->assertNotFound();

        // Owner and business owner untouched.
        $this->assertDatabaseHas('users', [
            'id' => $owner->id,
            'role' => User::ROLE_PLATFORM_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $businessOwner->id,
            'role' => User::ROLE_BUSINESS_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function resetJwtState(): void
    {
        JWTAuth::customClaims([]);
        app('tymon.jwt')->unsetToken();
        JWTAuth::unsetToken();
        Auth::forgetGuards();
    }

    public function test_admin_active_inactive_and_reactivation_lifecycle_and_business_owner_preservation(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER);
        $businessOwner = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);

        $businessOwner->products()->create([
            'name' => 'Preserved Product',
            'sku' => 'PRES-001',
            'cost_price' => '1000.00',
            'selling_price' => '2000.00',
            'stock' => 10,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'is_active' => true,
        ]);

        $admin = $this->createUserWithRole(
            User::ROLE_PLATFORM_ADMIN,
            User::STATUS_ACTIVE,
            ['email' => 'lifecycle-admin@senvara.com'],
        );

        // 1. Active admin can login and access platform monitoring.
        $loginActive = $this->postJson('/api/auth/login', [
            'email' => 'lifecycle-admin@senvara.com',
            'password' => 'Password123!',
        ]);

        $loginActive->assertOk()
            ->assertJsonPath('user.role', User::ROLE_PLATFORM_ADMIN);

        $adminToken = $loginActive->json('access_token');
        $this->resetJwtState();

        $this->withToken($adminToken)
            ->getJson('/api/platform/monitoring/statistics')
            ->assertOk();

        $this->resetJwtState();

        // 2. Owner deactivates admin.
        $ownerToken = JWTAuth::fromUser($owner);
        $this->resetJwtState();

        $this->withToken($ownerToken)
            ->patchJson("/api/platform/admins/{$admin->id}/status", [
                'status' => User::STATUS_INACTIVE,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', User::STATUS_INACTIVE);

        $this->resetJwtState();

        // Existing token is rejected with 401.
        $this->withToken($adminToken)
            ->getJson('/api/platform/monitoring/statistics')
            ->assertUnauthorized();

        $this->resetJwtState();

        // Login while inactive is rejected with 403.
        $this->postJson('/api/auth/login', [
            'email' => 'lifecycle-admin@senvara.com',
            'password' => 'Password123!',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Account is inactive.');

        $this->resetJwtState();

        // 3. Owner reactivates admin.
        $this->withToken($ownerToken)
            ->patchJson("/api/platform/admins/{$admin->id}/status", [
                'status' => User::STATUS_ACTIVE,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', User::STATUS_ACTIVE);

        $this->resetJwtState();

        // Reactivated admin can login again.
        $this->postJson('/api/auth/login', [
            'email' => 'lifecycle-admin@senvara.com',
            'password' => 'Password123!',
        ])->assertOk()
            ->assertJsonPath('user.role', User::ROLE_PLATFORM_ADMIN);

        // Business Owner and Platform Owner records remain intact.
        $this->assertDatabaseHas('users', [
            'id' => $owner->id,
            'role' => User::ROLE_PLATFORM_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $businessOwner->id,
            'role' => User::ROLE_BUSINESS_OWNER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $this->assertDatabaseHas('products', [
            'user_id' => $businessOwner->id,
            'sku' => 'PRES-001',
            'stock' => 10,
        ]);
    }
}
