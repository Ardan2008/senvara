<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_successfully(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'SENVARA Owner',
            'email' => 'owner@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.name', 'SENVARA Owner')
            ->assertJsonPath('user.email', 'owner@example.com')
            ->assertJsonPath('token_type', 'bearer')
            ->assertJsonStructure([
                'status',
                'message',
                'user' => ['id', 'name', 'email'],
                'access_token',
                'token_type',
                'expires_in',
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'owner@example.com',
        ]);
    }

    public function test_register_rejects_invalid_data(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => '',
            'email' => 'invalid-email',
            'password' => '123',
            'password_confirmation' => 'different',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name',
                'email',
                'password',
            ]);
    }

    public function test_register_rejects_duplicate_email(): void
    {
        User::factory()->create([
            'name' => 'Original Owner',
            'email' => 'owner@example.com',
        ]);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Another Owner',
            'email' => 'owner@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'Registration request received. Please log in to continue.')
            ->assertJsonMissingPath('errors.email')
            ->assertJsonMissingPath('access_token')
            ->assertJsonMissingPath('user');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', [
            'email' => 'owner@example.com',
            'name' => 'Original Owner',
        ]);
    }

    public function test_user_can_login_successfully(): void
    {
        User::factory()->create([
            'name' => 'SENVARA Owner',
            'email' => 'owner@example.com',
            'password' => Hash::make('Password123!'),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'Password123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.email', 'owner@example.com')
            ->assertJsonPath('token_type', 'bearer')
            ->assertJsonStructure([
                'status',
                'message',
                'user' => ['id', 'name', 'email'],
                'access_token',
                'token_type',
                'expires_in',
            ]);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'owner@example.com',
            'password' => Hash::make('Password123!'),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'WrongPassword123!',
        ]);

        $response->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');
    }

    public function test_login_rejects_invalid_data(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'invalid-email',
            'password' => '',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email',
                'password',
            ]);
    }

    public function test_authenticated_user_can_access_profile(): void
    {
        $user = User::factory()->create([
            'name' => 'SENVARA Owner',
            'email' => 'owner@example.com',
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->getJson('/api/auth/profile');

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'owner@example.com')
            ->assertJsonMissingPath('user.password');
    }

    public function test_profile_requires_authentication(): void
    {
        $response = $this->getJson('/api/auth/profile');

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();

        $token = JWTAuth::fromUser($user);

        $logoutResponse = $this->withToken($token)
            ->postJson('/api/auth/logout');

        $logoutResponse->assertOk()
            ->assertJsonPath('status', 'success');

        // Simulasikan request HTTP baru.
        Auth::forgetGuards();

        $profileResponse = $this->withToken($token)
            ->getJson('/api/auth/profile');

        $profileResponse->assertUnauthorized();
    }

    public function test_logout_requires_authentication(): void
    {
        $response = $this->postJson('/api/auth/logout');

        $response->assertUnauthorized();
    }

    public function test_register_is_rate_limited_after_three_requests(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $response = $this->postJson('/api/auth/register', [
                'name' => 'Owner '.$i,
                'email' => 'owner'.$i.'@example.com',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ]);

            $response->assertCreated();
        }

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Owner Fourth',
            'email' => 'owner4@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertStatus(429);
    }

    public function test_login_is_rate_limited_after_five_requests(): void
    {
        User::factory()->create([
            'email' => 'owner@example.com',
            'password' => Hash::make('Password123!'),
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $response = $this->postJson('/api/auth/login', [
                'email' => 'owner@example.com',
                'password' => 'Password123!',
            ]);

            $response->assertOk();

            // Reset guard agar setiap request menyerupai
            // request HTTP baru yang tidak terautentikasi.
            Auth::forgetGuards();
        }

        $response = $this->postJson('/api/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'Password123!',
        ]);

        $response->assertStatus(429);
    }
}
