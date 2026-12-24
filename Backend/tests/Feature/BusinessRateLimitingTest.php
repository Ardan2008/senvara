<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class BusinessRateLimitingTest extends TestCase
{
    use RefreshDatabase;

    private array $owners = [];

    protected function tearDown(): void
    {
        foreach ($this->owners as $owner) {
            $identifier = (string) $owner->getAuthIdentifier();
            RateLimiter::clear(md5('business'.'owner:'.$identifier));
            RateLimiter::clear(sha1($identifier));
        }

        parent::tearDown();
    }

    public function test_all_business_routes_require_auth_and_business_throttle(): void
    {
        $routes = [
            ['GET', '/api/categories'],
            ['POST', '/api/categories'],
            ['GET', '/api/categories/1'],
            ['PUT', '/api/categories/1'],
            ['DELETE', '/api/categories/1'],
            ['GET', '/api/products'],
            ['POST', '/api/products'],
            ['GET', '/api/products/1'],
            ['PUT', '/api/products/1'],
            ['DELETE', '/api/products/1'],
            ['GET', '/api/sales'],
            ['POST', '/api/sales'],
            ['GET', '/api/sales/1'],
            ['GET', '/api/expenses'],
            ['POST', '/api/expenses'],
            ['GET', '/api/expenses/1'],
            ['PUT', '/api/expenses/1'],
            ['DELETE', '/api/expenses/1'],
            ['GET', '/api/inventory'],
            ['GET', '/api/inventory/summary'],
            ['GET', '/api/inventory/low-stock'],
            ['GET', '/api/inventory/out-of-stock'],
            ['GET', '/api/dashboard'],
        ];

        foreach ($routes as [$method, $uri]) {
            $middleware = Route::getRoutes()
                ->match(Request::create($uri, $method))
                ->gatherMiddleware();

            $this->assertContains('auth:api', $middleware, $uri);
            $this->assertContains('throttle:business', $middleware, $uri);
        }
    }

    public function test_owner_can_access_business_endpoint_within_quota_and_excess_returns_429(): void
    {
        $owner = $this->createOwner('owner@example.com');
        $token = $this->tokenFor($owner);

        for ($request = 1; $request <= 60; $request++) {
            $this->withToken($token)
                ->getJson('/api/dashboard')
                ->assertOk();
        }

        $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertStatus(429)
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Too many requests. Please try again later.',
            ])
            ->assertHeader('Retry-After');
    }

    public function test_two_owners_have_separate_business_quotas(): void
    {
        $firstOwner = $this->createOwner('first-owner@example.com');
        $secondOwner = $this->createOwner('second-owner@example.com');

        $firstToken = $this->tokenFor($firstOwner);
        $secondToken = $this->tokenFor($secondOwner);

        for ($request = 1; $request <= 60; $request++) {
            $this->withToken($firstToken)
                ->getJson('/api/categories')
                ->assertOk();
        }

        $this->withToken($firstToken)
            ->getJson('/api/categories')
            ->assertStatus(429);

        $this->withToken($secondToken)
            ->getJson('/api/categories')
            ->assertOk();

        for ($request = 2; $request <= 60; $request++) {
            $this->withToken($secondToken)
                ->getJson('/api/categories')
                ->assertOk();
        }

        $this->withToken($secondToken)
            ->getJson('/api/categories')
            ->assertStatus(429);

        $this->withToken($firstToken)
            ->getJson('/api/categories')
            ->assertStatus(429);
    }

    public function test_sequential_owner_requests_keep_separate_buckets_in_reverse_order_and_ignore_user_id(): void
    {
        $ownerA = $this->createOwner('reverse-owner-a@example.com');
        $ownerB = $this->createOwner('reverse-owner-b@example.com');
        $tokenA = $this->tokenFor($ownerA);
        $tokenB = $this->tokenFor($ownerB);

        for ($request = 1; $request <= 60; $request++) {
            $this->withToken($tokenB)
                ->getJson('/api/categories?user_id='.$ownerA->id)
                ->assertOk();
        }

        for ($request = 1; $request <= 60; $request++) {
            $this->withToken($tokenA)
                ->getJson('/api/categories?user_id='.$ownerB->id)
                ->assertOk();
        }

        $this->withToken($tokenB)
            ->getJson('/api/categories?user_id='.$ownerA->id)
            ->assertStatus(429);

        $this->withToken($tokenA)
            ->getJson('/api/categories?user_id='.$ownerB->id)
            ->assertStatus(429);
    }

    public function test_unauthenticated_business_requests_return_401_and_do_not_consume_owner_quota(): void
    {
        $owner = $this->createOwner('owner@example.com');
        $token = $this->tokenFor($owner);

        for ($request = 1; $request <= 61; $request++) {
            $this->getJson('/api/dashboard')
                ->assertUnauthorized()
                ->assertExactJson([
                    'status' => 'error',
                    'message' => 'Unauthenticated.',
                ]);
        }

        for ($request = 1; $request <= 60; $request++) {
            $this->withToken($token)
                ->getJson('/api/dashboard')
                ->assertOk();
        }

        $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertStatus(429)
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Too many requests. Please try again later.',
            ])
            ->assertHeader('Retry-After');
    }

    public function test_ai_chat_rate_limit_remains_ten_per_minute(): void
    {
        $owner = $this->createOwner('owner@example.com');
        $token = $this->tokenFor($owner);
        $this->mock(GeminiService::class, function ($mock): void {
            $mock->shouldReceive('generateContent')->times(10)->andReturn('Answer ready.');
        });

        for ($request = 1; $request <= 10; $request++) {
            $this->withToken($token)
                ->postJson('/api/ai/chat', ['message' => 'ab'])
                ->assertOk();
        }

        $this->withToken($token)
            ->postJson('/api/ai/chat', ['message' => 'ab'])
            ->assertStatus(429)
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Too many requests. Please try again later.',
            ])
            ->assertHeader('Retry-After');
    }

    private function createOwner(string $email): User
    {
        $owner = User::factory()->create(['email' => $email]);
        $this->owners[] = $owner;

        $identifier = (string) $owner->getAuthIdentifier();
        RateLimiter::clear(md5('business'.'owner:'.$identifier));
        RateLimiter::clear(sha1($identifier));

        return $owner;
    }

    private function tokenFor(User $owner): string
    {
        $token = JWTAuth::fromUser($owner);
        app('tymon.jwt')->unsetToken();
        JWTAuth::unsetToken();
        Auth::forgetGuards();

        return $token;
    }
}
