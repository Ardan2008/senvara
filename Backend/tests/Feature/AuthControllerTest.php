<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

    public function test_inactive_account_cannot_validate_existing_profile_token(): void
    {
        $user = User::factory()->create();

        $user->forceFill([
            'status' => User::STATUS_INACTIVE,
        ])->save();

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->getJson('/api/auth/profile');

        $response->assertUnauthorized()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Account is inactive.')
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');
    }

    public function test_authenticated_user_can_update_profile_name(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'owner@example.com',
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->putJson('/api/auth/profile', [
                'name' => 'Updated Name',
            ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.name', 'Updated Name')
            ->assertJsonPath('user.email', 'owner@example.com')
            ->assertJsonPath('user.role', User::ROLE_BUSINESS_OWNER)
            ->assertJsonPath('user.profile_photo_url', null)
            ->assertJsonStructure([
                'user' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'profile_photo_url',
                    'created_at',
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Name',
            'email' => 'owner@example.com',
        ]);
    }

    public function test_authenticated_user_can_upload_profile_photo(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->put('/api/auth/profile', [
                'profile_photo' => UploadedFile::fake()->image('avatar.jpg'),
            ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.name', $user->name);

        $user->refresh();

        $this->assertNotNull($user->profile_photo_path);

        $this->assertTrue(
            Storage::disk('public')->exists($user->profile_photo_path)
        );

        $this->assertNotNull(
            $response->json('user.profile_photo_url')
        );
    }

    public function test_profile_photo_upload_rejects_files_larger_than_two_megabytes(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->put('/api/auth/profile', [
                'profile_photo' => UploadedFile::fake()
                    ->image('large-avatar.jpg')
                    ->size(2049),
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['profile_photo']);

        $user->refresh();

        $this->assertNull($user->profile_photo_path);

        $this->assertSame(
            [],
            Storage::disk('public')->allFiles('profile-photos')
        );
    }

    public function test_profile_photo_upload_rejects_unsupported_formats(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->put('/api/auth/profile', [
                'profile_photo' => UploadedFile::fake()
                    ->create('avatar.gif', 100, 'image/gif'),
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['profile_photo']);

        $user->refresh();

        $this->assertNull($user->profile_photo_path);
    }

    public function test_authenticated_user_can_remove_profile_photo(): void
    {
        Storage::fake('public');

        $photoPath = 'profile-photos/old-avatar.jpg';

        Storage::disk('public')->put($photoPath, 'fake-image-content');

        $user = User::factory()->create([
            'profile_photo_path' => $photoPath,
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->deleteJson('/api/auth/profile/photo');

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.profile_photo_url', null);

        $user->refresh();

        $this->assertNull($user->profile_photo_path);

        $this->assertFalse(
            Storage::disk('public')->exists($photoPath)
        );
    }

    public function test_user_can_only_update_their_own_profile(): void
    {
        $firstUser = User::factory()->create([
            'name' => 'First Owner',
            'email' => 'first@example.com',
        ]);

        $secondUser = User::factory()->create([
            'name' => 'Second Owner',
            'email' => 'second@example.com',
        ]);

        $token = JWTAuth::fromUser($firstUser);

        $response = $this->withToken($token)
            ->putJson('/api/auth/profile', [
                'name' => 'Updated First Owner',
            ]);

        $response->assertOk()
            ->assertJsonPath('user.id', $firstUser->id)
            ->assertJsonPath('user.name', 'Updated First Owner');

        $this->assertDatabaseHas('users', [
            'id' => $firstUser->id,
            'name' => 'Updated First Owner',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $secondUser->id,
            'name' => 'Second Owner',
            'email' => 'second@example.com',
        ]);
    }
}
