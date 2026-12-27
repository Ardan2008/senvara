<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ApiExceptionHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_model_not_found_returns_json_404_without_exposing_model_class(): void
    {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        // Request without Accept: application/json to verify api/* always returns JSON.
        $response = $this->withToken($token)
            ->get('/api/products/999999');

        $response->assertNotFound()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Resource not found.',
            ]);

        $content = $response->getContent();
        $this->assertStringNotContainsString('App\\Models\\Product', $content);
        $this->assertStringNotContainsString('No query results', $content);
    }

    public function test_api_unknown_route_returns_json_404(): void
    {
        $response = $this->get('/api/non-existent-endpoint');

        $response->assertNotFound()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Resource not found.',
            ]);
    }

    public function test_api_unauthenticated_returns_json_401_without_accept_json(): void
    {
        $response = $this->get('/api/auth/profile');

        $response->assertUnauthorized()
            ->assertHeaderMissing('Location')
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_api_authorization_exception_returns_json_403(): void
    {
        Route::middleware('api')->get('/api/_test/forbidden', function () {
            throw new AuthorizationException('Sensitive internal policy check failed.');
        });

        $response = $this->get('/api/_test/forbidden');

        $response->assertForbidden()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'This action is unauthorized.',
            ]);

        $this->assertStringNotContainsString('Sensitive internal policy check failed.', $response->getContent());
    }

    public function test_api_validation_exception_returns_json_422_with_errors(): void
    {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $response = $this->withToken($token)
            ->post('/api/sales', [
                'items' => [
                    [
                        'product_id' => 999999,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'The given data was invalid.')
            ->assertJsonValidationErrors(['items']);
    }

    public function test_api_throttle_exception_returns_json_429(): void
    {
        User::factory()->create([
            'email' => 'owner@example.com',
            'password' => Hash::make('Password123!'),
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'owner@example.com',
                'password' => 'Password123!',
            ])->assertOk();

            Auth::forgetGuards();
        }

        $response = $this->post('/api/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'Password123!',
        ]);

        $response->assertStatus(429)
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Too many requests. Please try again later.',
            ]);

        $this->assertTrue($response->headers->has('Retry-After'));
    }

    public function test_api_fallback_exception_returns_generic_json_500_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);

        Route::middleware('api')->get('/api/_test/crash', function () {
            throw new RuntimeException('SQLSTATE[HY000] [1045] Access denied for password=secret_db_pass');
        });

        $response = $this->get('/api/_test/crash');

        $response->assertStatus(500)
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Internal server error.',
            ]);

        $content = $response->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $content);
        $this->assertStringNotContainsString('secret_db_pass', $content);
        $this->assertStringNotContainsString('RuntimeException', $content);
    }

    public function test_api_blacklisted_jwt_returns_json_401(): void
    {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        JWTAuth::setToken($token)->invalidate();

        $response = $this->withToken($token)
            ->get('/api/auth/profile');

        $response->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_web_routes_keep_default_html_behavior(): void
    {
        $homeResponse = $this->get('/');
        $homeResponse->assertOk();
        $this->assertStringContainsString(
            'text/html',
            (string) $homeResponse->headers->get('content-type')
        );

        $notFoundResponse = $this->get('/non-existent-web-page');
        $notFoundResponse->assertNotFound();
        $this->assertStringNotContainsString(
            'application/json',
            (string) $notFoundResponse->headers->get('content-type')
        );
    }
}
