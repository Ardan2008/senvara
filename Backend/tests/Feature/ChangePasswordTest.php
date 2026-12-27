<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role): User
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $user->forceFill([
            'role' => $role,
            'status' => User::STATUS_ACTIVE,
        ])->save();

        return $user;
    }

    public function test_business_owner_can_change_password(): void
    {
        $user = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);
        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonMissingPath('access_token');

        $this->assertTrue(
            Hash::check('NewPassword123!', $user->fresh()->password)
        );
    }

    public function test_platform_admin_can_change_password(): void
    {
        $user = $this->createUserWithRole(User::ROLE_PLATFORM_ADMIN);
        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertTrue(
            Hash::check('NewPassword123!', $user->fresh()->password)
        );
    }

    public function test_platform_owner_cannot_change_password_through_profile_endpoint(): void
    {
        $user = $this->createUserWithRole(User::ROLE_PLATFORM_OWNER);
        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertForbidden();

        $this->assertTrue(
            Hash::check('OldPassword123!', $user->fresh()->password)
        );
    }

    public function test_change_password_requires_authentication(): void
    {
        $this->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertUnauthorized();
    }

    public function test_change_password_rejects_incorrect_current_password(): void
    {
        $user = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);
        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'WrongPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(
            Hash::check('OldPassword123!', $user->fresh()->password)
        );
    }

    public function test_change_password_rejects_invalid_new_password(): void
    {
        $user = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);
        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_change_password_rejects_password_confirmation_mismatch(): void
    {
        $user = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);
        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'DifferentPassword123!',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_new_password_can_be_used_to_login(): void
    {
        $user = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);
        $token = JWTAuth::fromUser($user);

        $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'NewPassword123!',
        ])->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_old_token_is_invalidated_after_password_change(): void
    {
        $user = $this->createUserWithRole(User::ROLE_BUSINESS_OWNER);
        $oldToken = JWTAuth::fromUser($user);

        $this->withToken($oldToken)->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();

        $this->withToken($oldToken)
            ->getJson('/api/auth/profile')
            ->assertUnauthorized();
    }
}
