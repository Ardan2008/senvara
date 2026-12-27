<?php

namespace Tests\Feature;

use App\Models\AIRequestLog;
use App\Models\User;
use App\Services\AI\AIRequestLoggingService;
use App\Services\AI\GeminiRequestException;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AIRequestLoggingTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    public function test_successful_chat_records_request_metrics(): void
    {
        $user = User::factory()->create();
        $requestId = (string) Str::uuid();

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')
                ->once()
                ->andReturn('Answer ready.');
        });

        $response = $this->actingAsOwner($user)
            ->withHeader('X-Request-ID', $requestId)
            ->postJson('/api/ai/chat', [
                'message' => 'Hello, how are you?',
            ]);

        $response->assertOk();

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'operation' => 'chat',
            'outcome' => 'succeeded',
            'http_status' => 200,
            'failure_category' => null,
            'provider_http_status' => null,
            'retryable' => false,
            'retry_count' => 0,
        ]);

        $log = AIRequestLog::where('request_id', $requestId)
            ->firstOrFail();

        $this->assertGreaterThanOrEqual(0, $log->duration_ms);
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_invalid_chat_records_failed_request(): void
    {
        $user = User::factory()->create();
        $requestId = (string) Str::uuid();

        $response = $this->actingAsOwner($user)
            ->withHeader('X-Request-ID', $requestId)
            ->postJson('/api/ai/chat', [
                'message' => '',
            ]);

        $response->assertUnprocessable();

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'operation' => 'chat',
            'outcome' => 'failed',
            'http_status' => 422,
            'retryable' => false,
            'retry_count' => 0,
        ]);
    }

    public function test_edit_validation_failure_records_edit_operation(): void
    {
        $user = User::factory()->create();
        $requestId = (string) Str::uuid();

        $response = $this->actingAsOwner($user)
            ->withHeader('X-Request-ID', $requestId)
            ->postJson('/api/ai/conversations/1/messages/1/edit', [
                'message' => '',
            ]);

        $response->assertUnprocessable();

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'operation' => 'edit_message',
            'outcome' => 'failed',
            'http_status' => 422,
        ]);
    }

    public function test_successful_message_edit_records_edit_operation(): void
    {
        $user = User::factory()->create();
        $conversation = $user->aiConversations()->create([
            'title' => 'Original question',
        ]);

        $ownerMessage = $conversation->messages()->create([
            'role' => 'owner',
            'content' => 'Original question',
        ]);

        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Original answer.',
            'reply_to_id' => $ownerMessage->id,
        ]);

        $requestId = (string) Str::uuid();

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')
                ->once()
                ->andReturn('Regenerated answer.');
        });

        $this->actingAsOwner($user)
            ->withHeader('X-Request-ID', $requestId)
            ->postJson(
                "/api/ai/conversations/{$conversation->id}/messages/{$ownerMessage->id}/edit",
                [
                    'message' => 'Updated question.',
                    'edit_request_id' => (string) Str::uuid(),
                    'discard_subsequent' => false,
                ]
            )
            ->assertOk();

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'operation' => 'edit_message',
            'outcome' => 'succeeded',
            'http_status' => 200,
            'failure_category' => null,
            'retryable' => false,
            'retry_count' => 0,
        ]);
    }

    public function test_edit_confirmation_required_records_failed_request(): void
    {
        $user = User::factory()->create();
        $conversation = $user->aiConversations()->create([
            'title' => 'Conversation history',
        ]);

        $ownerMessage = $conversation->messages()->create([
            'role' => 'owner',
            'content' => 'First question',
        ]);

        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'First answer.',
            'reply_to_id' => $ownerMessage->id,
        ]);

        $conversation->messages()->create([
            'role' => 'owner',
            'content' => 'Later question',
        ]);

        $requestId = (string) Str::uuid();

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldNotReceive('generateContent');
        });

        $this->actingAsOwner($user)
            ->withHeader('X-Request-ID', $requestId)
            ->postJson(
                "/api/ai/conversations/{$conversation->id}/messages/{$ownerMessage->id}/edit",
                [
                    'message' => 'Updated first question.',
                    'edit_request_id' => (string) Str::uuid(),
                    'discard_subsequent' => false,
                ]
            )
            ->assertStatus(409)
            ->assertJsonPath('data.confirmation_required', true);

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'operation' => 'edit_message',
            'outcome' => 'failed',
            'http_status' => 409,
        ]);
    }

    public function test_missing_message_edit_records_failed_request(): void
    {
        $user = User::factory()->create();
        $requestId = (string) Str::uuid();

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldNotReceive('generateContent');
        });

        $this->actingAsOwner($user)
            ->withHeader('X-Request-ID', $requestId)
            ->postJson('/api/ai/conversations/99999/messages/99999/edit', [
                'message' => 'Updated question.',
                'edit_request_id' => (string) Str::uuid(),
                'discard_subsequent' => false,
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'operation' => 'edit_message',
            'outcome' => 'failed',
            'http_status' => 404,
        ]);
    }

    public function test_edit_provider_failure_records_failure_metadata(): void
    {
        $user = User::factory()->create();
        $conversation = $user->aiConversations()->create([
            'title' => 'Original question',
        ]);

        $ownerMessage = $conversation->messages()->create([
            'role' => 'owner',
            'content' => 'Original question',
        ]);

        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Original answer.',
            'reply_to_id' => $ownerMessage->id,
        ]);

        $requestId = (string) Str::uuid();

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')
                ->once()
                ->andThrow(new GeminiRequestException(
                    message: 'Gemini API request failed.',
                    failureCategory: 'response_timeout',
                    providerHttpStatus: 503,
                    retryable: true,
                    retryCount: 2
                ));
        });

        $this->actingAsOwner($user)
            ->withHeader('X-Request-ID', $requestId)
            ->postJson(
                "/api/ai/conversations/{$conversation->id}/messages/{$ownerMessage->id}/edit",
                [
                    'message' => 'Updated question.',
                    'edit_request_id' => (string) Str::uuid(),
                    'discard_subsequent' => false,
                ]
            )
            ->assertStatus(503);

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'operation' => 'edit_message',
            'outcome' => 'failed',
            'http_status' => 503,
            'failure_category' => 'response_timeout',
            'provider_http_status' => 503,
            'retryable' => true,
            'retry_count' => 2,
        ]);
    }

    public function test_message_edit_succeeds_when_request_logging_fails(): void
    {
        $user = User::factory()->create();
        $conversation = $user->aiConversations()->create([
            'title' => 'Original question',
        ]);

        $ownerMessage = $conversation->messages()->create([
            'role' => 'owner',
            'content' => 'Original question',
        ]);

        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Original answer.',
            'reply_to_id' => $ownerMessage->id,
        ]);

        $requestId = (string) Str::uuid();

        Log::spy();

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')
                ->once()
                ->andReturn('Regenerated answer.');
        });

        AIRequestLog::creating(function () {
            throw new RuntimeException('Simulated logging failure.');
        });

        try {
            $response = $this->actingAsOwner($user)
                ->withHeader('X-Request-ID', $requestId)
                ->postJson(
                    "/api/ai/conversations/{$conversation->id}/messages/{$ownerMessage->id}/edit",
                    [
                        'message' => 'Updated question.',
                        'edit_request_id' => (string) Str::uuid(),
                        'discard_subsequent' => false,
                    ]
                );

            $response->assertOk()
                ->assertJsonPath('data.answer', 'Regenerated answer.');

            $this->assertSame(
                'Updated question.',
                $ownerMessage->fresh()->content
            );

            Log::shouldHaveReceived('warning')
                ->once()
                ->withArgs(function ($message, $context) {
                    return $message === 'Failed to persist AI request metrics.'
                        && $context['exception'] === RuntimeException::class;
                });
        } finally {
            AIRequestLog::flushEventListeners();
        }
    }

    public function test_provider_timeout_records_failure_metadata(): void
    {
        $user = User::factory()->create();
        $requestId = (string) Str::uuid();

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')
                ->once()
                ->andThrow(new GeminiRequestException(
                    message: 'Gemini API request failed.',
                    failureCategory: 'response_timeout',
                    providerHttpStatus: 503,
                    retryable: true,
                    retryCount: 2
                ));
        });

        $response = $this->actingAsOwner($user)
            ->withHeader('X-Request-ID', $requestId)
            ->postJson('/api/ai/chat', [
                'message' => 'Hello, how are you?',
            ]);

        $response->assertStatus(503);

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'operation' => 'chat',
            'outcome' => 'failed',
            'http_status' => 503,
            'failure_category' => 'response_timeout',
            'provider_http_status' => 503,
            'retryable' => true,
            'retry_count' => 2,
        ]);
    }

    public function test_logging_service_clamps_negative_metrics(): void
    {
        $user = User::factory()->create();
        $requestId = (string) Str::uuid();

        app(AIRequestLoggingService::class)->record(
            requestId: $requestId,
            userId: $user->id,
            operation: 'chat',
            outcome: 'failed',
            httpStatus: 503,
            durationMs: -10.5,
            failureCategory: 'response_timeout',
            retryable: true,
            retryCount: -1
        );

        $this->assertDatabaseHas('ai_request_logs', [
            'request_id' => $requestId,
            'duration_ms' => 0,
            'retry_count' => 0,
        ]);
    }

    public function test_logging_schema_does_not_store_ai_content(): void
    {
        $columns = Schema::getColumnListing('ai_request_logs');

        $this->assertEqualsCanonicalizing([
            'id',
            'request_id',
            'user_id',
            'operation',
            'outcome',
            'http_status',
            'duration_ms',
            'failure_category',
            'provider_http_status',
            'retryable',
            'retry_count',
            'created_at',
            'updated_at',
        ], $columns);
    }

    public function test_logging_failure_does_not_throw_exception(): void
    {
        Log::spy();

        AIRequestLog::creating(function () {
            throw new RuntimeException('Simulated logging failure.');
        });

        try {
            app(AIRequestLoggingService::class)->record(
                requestId: (string) Str::uuid(),
                userId: null,
                operation: 'chat',
                outcome: 'succeeded',
                httpStatus: 200,
                durationMs: 25
            );

            Log::shouldHaveReceived('warning')
                ->once()
                ->withArgs(function ($message, $context) {
                    return $message === 'Failed to persist AI request metrics.'
                        && $context['exception'] === RuntimeException::class;
                });

            $this->assertTrue(true);
        } finally {
            AIRequestLog::flushEventListeners();
        }
    }

    public function test_chat_succeeds_when_request_logging_fails(): void
    {
        $user = User::factory()->create();
        $requestId = (string) Str::uuid();

        Log::spy();

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')
                ->once()
                ->andReturn('Answer ready.');
        });

        AIRequestLog::creating(function () {
            throw new RuntimeException('Simulated logging failure.');
        });

        try {
            $response = $this->actingAsOwner($user)
                ->withHeader('X-Request-ID', $requestId)
                ->postJson('/api/ai/chat', [
                    'message' => 'Hello, how are you?',
                ]);

            $response->assertOk();

            $response->assertJson([
                'status' => 'success',
            ]);

            Log::shouldHaveReceived('warning')
                ->once()
                ->withArgs(function ($message, $context) {
                    return $message === 'Failed to persist AI request metrics.'
                        && $context['exception'] === RuntimeException::class;
                });
        } finally {
            AIRequestLog::flushEventListeners();
        }
    }
}
