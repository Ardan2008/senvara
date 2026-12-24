<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class JwtInvalidationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app('tymon.jwt.blacklist')->clear();
        $this->resetJwtState();

        parent::tearDown();
    }

    public function test_jwt_configuration_enables_blacklist_and_expected_ttls(): void
    {
        $this->assertSame('jwt', config('auth.guards.api.driver'));
        $this->assertTrue((bool) config('jwt.blacklist_enabled'));
        $this->assertSame(0, (int) config('jwt.blacklist_grace_period'));
        $this->assertSame(60, (int) config('jwt.ttl'));
        $this->assertSame(20160, (int) config('jwt.refresh_ttl'));
        $this->assertSame(0, (int) config('jwt.leeway'));
    }

    public function test_token_cannot_access_protected_endpoint_after_logout(): void
    {
        $owner = $this->createOwner('owner@example.com');
        $token = $this->login($owner);

        $this->withToken($token)
            ->getJson('/api/auth/profile')
            ->assertOk()
            ->assertJsonPath('user.email', $owner->email);

        $this->resetJwtState();

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->resetJwtState();

        $this->withToken($token)
            ->getJson('/api/auth/profile')
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_expired_token_cannot_access_protected_endpoint(): void
    {
        $owner = $this->createOwner('owner@example.com');

        Carbon::setTestNow(Carbon::now('UTC')->subMinutes(61));
        $token = JWTAuth::fromUser($owner);
        Carbon::setTestNow();

        $this->resetJwtState();

        $this->withToken($token)
            ->getJson('/api/auth/profile')
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_token_with_invalid_signature_cannot_access_protected_endpoint(): void
    {
        $owner = $this->createOwner('owner@example.com');
        $token = $this->tokenFor($owner);

        $parts = explode('.', $token);
        $parts[2] = ($parts[2][0] === 'A' ? 'B' : 'A').substr($parts[2], 1);
        $invalidSignatureToken = implode('.', $parts);

        $this->withToken($invalidSignatureToken)
            ->getJson('/api/auth/profile')
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_malformed_token_cannot_access_protected_endpoint(): void
    {
        $this->withHeader('Authorization', 'Bearer not-a-valid-jwt')
            ->getJson('/api/auth/profile')
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_valid_token_can_access_protected_endpoint(): void
    {
        $owner = $this->createOwner('owner@example.com');
        $token = $this->tokenFor($owner);

        $this->withToken($token)
            ->getJson('/api/auth/profile')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.id', $owner->id)
            ->assertJsonPath('user.email', $owner->email)
            ->assertJsonMissingPath('user.password');
    }

    public function test_logout_does_not_affect_another_owner_token(): void
    {
        $firstOwner = $this->createOwner('first-owner@example.com');
        $secondOwner = $this->createOwner('second-owner@example.com');

        $firstToken = $this->tokenFor($firstOwner);
        $secondToken = $this->tokenFor($secondOwner);

        $this->withToken($firstToken)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->resetJwtState();

        $this->withToken($firstToken)
            ->getJson('/api/auth/profile')
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ]);

        $this->resetJwtState();

        $this->withToken($secondToken)
            ->getJson('/api/auth/profile')
            ->assertOk()
            ->assertJsonPath('user.id', $secondOwner->id)
            ->assertJsonPath('user.email', $secondOwner->email);
    }

    private function createOwner(string $email): User
    {
        return User::factory()->create([
            'name' => 'SENVARA Owner',
            'email' => $email,
            'password' => Hash::make('Password123!'),
        ]);
    }

    private function login(User $owner): string
    {
        $token = $this->postJson('/api/auth/login', [
            'email' => $owner->email,
            'password' => 'Password123!',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->json('access_token');

        $this->resetJwtState();

        return $token;
    }

    private function tokenFor(User $owner): string
    {
        $token = JWTAuth::fromUser($owner);
        JWTAuth::customClaims([]);
        $this->resetJwtState();

        return $token;
    }

    private function resetJwtState(): void
    {
        JWTAuth::customClaims([]);
        app('tymon.jwt')->unsetToken();
        JWTAuth::unsetToken();
        Auth::forgetGuards();
    }
}
