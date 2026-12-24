<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorsConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function withCorsOrigins(?string $origins, callable $callback): void
    {
        $hadEnv = array_key_exists('CORS_ALLOWED_ORIGINS', $_ENV);
        $oldEnv = $_ENV['CORS_ALLOWED_ORIGINS'] ?? null;
        $hadServer = array_key_exists('CORS_ALLOWED_ORIGINS', $_SERVER);
        $oldServer = $_SERVER['CORS_ALLOWED_ORIGINS'] ?? null;
        $oldGetenv = getenv('CORS_ALLOWED_ORIGINS');

        try {
            if ($origins === null) {
                unset($_ENV['CORS_ALLOWED_ORIGINS'], $_SERVER['CORS_ALLOWED_ORIGINS']);
                putenv('CORS_ALLOWED_ORIGINS');
            } else {
                $_ENV['CORS_ALLOWED_ORIGINS'] = $origins;
                $_SERVER['CORS_ALLOWED_ORIGINS'] = $origins;
                putenv("CORS_ALLOWED_ORIGINS={$origins}");
            }

            $corsConfig = require config_path('cors.php');
            config(['cors' => $corsConfig]);

            $callback($corsConfig);
        } finally {
            if ($hadEnv) {
                $_ENV['CORS_ALLOWED_ORIGINS'] = $oldEnv;
            } else {
                unset($_ENV['CORS_ALLOWED_ORIGINS']);
            }

            if ($hadServer) {
                $_SERVER['CORS_ALLOWED_ORIGINS'] = $oldServer;
            } else {
                unset($_SERVER['CORS_ALLOWED_ORIGINS']);
            }

            if ($oldGetenv === false) {
                putenv('CORS_ALLOWED_ORIGINS');
            } else {
                putenv("CORS_ALLOWED_ORIGINS={$oldGetenv}");
            }
        }
    }

    public function test_cors_allows_localhost_origin_by_default(): void
    {
        $this->withCorsOrigins(null, function (array $corsConfig) {
            $this->assertSame(['api/*'], $corsConfig['paths']);
            $this->assertNotContains('sanctum/csrf-cookie', $corsConfig['paths']);
            $this->assertSame(['http://localhost:5173'], $corsConfig['allowed_origins']);
            $this->assertFalse($corsConfig['supports_credentials']);

            $response = $this->withHeaders([
                'Origin' => 'http://localhost:5173',
            ])->get('/api/auth/profile');

            $response->assertUnauthorized()
                ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
        });
    }

    public function test_cors_allows_additional_origin_from_environment(): void
    {
        $this->withCorsOrigins('https://app.senvara.local', function (array $corsConfig) {
            $this->assertSame(['https://app.senvara.local'], $corsConfig['allowed_origins']);

            $response = $this->withHeaders([
                'Origin' => 'https://app.senvara.local',
            ])->get('/api/auth/profile');

            $response->assertUnauthorized()
                ->assertHeader('Access-Control-Allow-Origin', 'https://app.senvara.local');
        });
    }

    public function test_cors_supports_multiple_comma_separated_origins_and_trims_whitespace(): void
    {
        $this->withCorsOrigins(
            '  http://localhost:5173 , https://app.senvara.local ,  ',
            function (array $corsConfig) {
                $this->assertSame([
                    'http://localhost:5173',
                    'https://app.senvara.local',
                ], $corsConfig['allowed_origins']);

                $firstResponse = $this->withHeaders([
                    'Origin' => 'http://localhost:5173',
                ])->get('/api/auth/profile');

                $firstResponse->assertUnauthorized()
                    ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');

                $secondResponse = $this->withHeaders([
                    'Origin' => 'https://app.senvara.local',
                ])->get('/api/auth/profile');

                $secondResponse->assertUnauthorized()
                    ->assertHeader('Access-Control-Allow-Origin', 'https://app.senvara.local');
            }
        );
    }

    public function test_cors_rejects_unlisted_origins_and_ignores_wildcards(): void
    {
        $this->withCorsOrigins(
            '*,https://*.senvara.local,http://localhost:5173,https://app.senvara.local',
            function (array $corsConfig) {
                $this->assertSame([
                    'http://localhost:5173',
                    'https://app.senvara.local',
                ], $corsConfig['allowed_origins']);

                $response = $this->withHeaders([
                    'Origin' => 'https://evil.example',
                ])->get('/api/auth/profile');

                $response->assertUnauthorized()
                    ->assertHeaderMissing('Access-Control-Allow-Origin');
            }
        );

        $this->withCorsOrigins('http://localhost:5173', function () {
            $response = $this->withHeaders([
                'Origin' => 'https://evil.example',
            ])->get('/api/auth/profile');

            $response->assertUnauthorized();
            $allowOrigin = $response->headers->get('Access-Control-Allow-Origin');
            $this->assertNotSame('https://evil.example', $allowOrigin);
            $this->assertNotSame('*', $allowOrigin);
        });
    }

    public function test_cors_preflight_options_allows_authorization_and_content_type_headers(): void
    {
        $this->withCorsOrigins(
            'http://localhost:5173,https://app.senvara.local',
            function () {
                $response = $this->withHeaders([
                    'Origin' => 'https://app.senvara.local',
                    'Access-Control-Request-Method' => 'POST',
                    'Access-Control-Request-Headers' => 'Authorization, Content-Type, X-Request-ID',
                ])->options('/api/products');

                $response->assertNoContent()
                    ->assertHeader('Access-Control-Allow-Origin', 'https://app.senvara.local');

                $allowMethods = strtoupper((string) $response->headers->get('Access-Control-Allow-Methods'));
                $allowHeaders = strtolower((string) $response->headers->get('Access-Control-Allow-Headers'));

                $this->assertStringContainsString('POST', $allowMethods);
                $this->assertStringContainsString('authorization', $allowHeaders);
                $this->assertStringContainsString('content-type', $allowHeaders);
                $this->assertStringContainsString('x-request-id', $allowHeaders);
            }
        );
    }
}
