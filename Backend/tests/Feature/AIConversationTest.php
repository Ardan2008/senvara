<?php

namespace Tests\Feature;

use App\Models\AIConversation;
use App\Models\AIMessage;
use App\Models\User;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AIConversationTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    public function test_chat_persists_messages_and_owner_scoped_conversation_history(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $clientMessageId = 'cfc14961-55ac-4c71-8555-c54a9e3c9afd';

        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')->once()->andReturn('Your answer is ready.');
        });

        $chat = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Summarize the cafe expenses.',
            'client_message_id' => $clientMessageId,
        ]);

        $chat->assertOk()
            ->assertJsonPath('data.answer', 'Your answer is ready.')
            ->assertJsonPath('data.client_message_id', $clientMessageId);

        $conversationId = $chat->json('data.conversation_id');
        $this->assertSame(1, AIConversation::query()->count());
        $this->assertSame(2, AIMessage::query()->count());

        $this->actingAsOwner($owner)->getJson('/api/ai/conversations/'.$conversationId)
            ->assertOk()
            ->assertJsonPath('data.title', 'Summarize the cafe expenses.')
            ->assertJsonPath('data.messages.0.role', 'owner')
            ->assertJsonPath('data.messages.1.role', 'assistant');

        $this->actingAsOwner($otherOwner)->getJson('/api/ai/conversations/'.$conversationId)
            ->assertNotFound();

        $this->actingAsOwner($owner)->getJson('/api/ai/conversations/search?query=cafe')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $this->actingAsOwner($otherOwner)->getJson('/api/ai/conversations/search?query=cafe')
            ->assertOk()
            ->assertJsonPath('data.total', 0);
    }

    public function test_chart_snapshot_is_returned_and_restored_with_saved_conversation(): void
    {
        $owner = User::factory()->create();
        $calls = 0;
        $this->mock(GeminiService::class, function ($mock) use (&$calls) {
            $mock->shouldReceive('generateContent')->twice()->andReturnUsing(function () use (&$calls) {
                $calls++;

                return $calls === 1
                    ? json_encode(['tool' => 'render_business_chart', 'arguments' => (object) ['type' => 'sales_trend', 'period' => '7days']])
                    : 'Your sales trend is ready.';
            });
        });

        $response = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Show my sales trend as a chart for the last 7 days.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.answer', 'Your sales trend is ready.')
            ->assertJsonPath('data.tool_data', null)
            ->assertJsonPath('data.charts.0.type', 'sales_trend')
            ->assertJsonPath('data.charts.0.has_data', false)
            ->assertJsonPath('data.charts.0.data.0.revenue', '0.00');

        $conversationId = $response->json('data.conversation_id');
        $this->actingAsOwner($owner)->getJson('/api/ai/conversations/'.$conversationId)
            ->assertOk()
            ->assertJsonPath('data.messages.1.charts.0.type', 'sales_trend')
            ->assertJsonPath('data.messages.1.tool_data', null);
    }

    public function test_retry_reuses_the_saved_owner_message_and_recovers_its_conversation(): void
    {
        $owner = User::factory()->create();
        $clientMessageId = '26b2adcf-f78e-4b9b-8e66-1c5b0db2658f';
        $callCount = 0;

        $this->mock(GeminiService::class, function ($mock) use (&$callCount) {
            $mock->shouldReceive('generateContent')->twice()->andReturnUsing(function () use (&$callCount) {
                $callCount++;
                if ($callCount === 1) {
                    throw new \RuntimeException('Temporary provider failure.');
                }

                return 'Retry succeeded.';
            });
        });

        $first = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Check my sales summary.',
            'client_message_id' => $clientMessageId,
        ]);

        $first->assertStatus(503)
            ->assertJsonPath('data.client_message_id', $clientMessageId);
        $conversationId = $first->json('data.conversation_id');
        $ownerMessageId = $first->json('data.user_message_id');

        $retry = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Check my sales summary.',
            'client_message_id' => $clientMessageId,
        ]);

        $retry->assertOk()
            ->assertJsonPath('data.answer', 'Retry succeeded.')
            ->assertJsonPath('data.conversation_id', $conversationId)
            ->assertJsonPath('data.user_message_id', $ownerMessageId);

        $this->assertSame(1, AIConversation::query()->where('user_id', $owner->id)->count());
        $this->assertSame(1, AIMessage::query()->where('role', 'owner')->count());
        $this->assertSame(1, AIMessage::query()->where('role', 'assistant')->count());
    }

    public function test_owner_can_edit_a_message_and_regenerate_its_existing_reply_idempotently(): void
    {
        $owner = User::factory()->create();
        $conversation = $owner->aiConversations()->create(['title' => 'Original question']);
        $ownerMessage = $conversation->messages()->create([
            'role' => 'owner',
            'content' => 'Original question',
            'client_message_id' => '5f875b71-77ed-4cf4-b567-69b1c997d5cc',
        ]);
        $assistantMessage = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Original answer.',
            'reply_to_id' => $ownerMessage->id,
        ]);
        $prompt = null;
        $this->mock(GeminiService::class, function ($mock) use (&$prompt) {
            $mock->shouldReceive('generateContent')->once()
                ->withArgs(function (string $value) use (&$prompt): bool {
                    $prompt = $value;

                    return true;
                })->andReturn('Regenerated answer.');
        });

        $payload = [
            'message' => 'Updated question with details.',
            'edit_request_id' => '4d489a0c-91bc-44ae-b177-ea0f987bcc4f',
            'discard_subsequent' => false,
        ];
        $endpoint = '/api/ai/conversations/'.$conversation->id.'/messages/'.$ownerMessage->id.'/edit';

        $first = $this->actingAsOwner($owner)->postJson($endpoint, $payload)
            ->assertOk()
            ->assertJsonPath('data.answer', 'Regenerated answer.')
            ->assertJsonPath('data.user_message_id', $ownerMessage->id)
            ->assertJsonPath('data.assistant_message_id', $assistantMessage->id)
            ->assertJsonPath('data.client_message_id', '5f875b71-77ed-4cf4-b567-69b1c997d5cc');
        $this->actingAsOwner($owner)->postJson($endpoint, $payload)
            ->assertOk()
            ->assertJsonPath('data.answer', 'Regenerated answer.');

        $this->assertSame('Updated question with details.', $ownerMessage->fresh()->content);
        $this->assertSame('Regenerated answer.', $assistantMessage->fresh()->content);
        $this->assertSame(2, AIMessage::query()->where('conversation_id', $conversation->id)->count());
        $this->assertSame('5f875b71-77ed-4cf4-b567-69b1c997d5cc', $first->json('data.client_message_id'));
        $this->assertIsString($prompt);
        $this->assertStringContainsString('Updated question with details.', $prompt);
    }

    public function test_editing_a_message_replaces_its_chart_snapshot_only_after_successful_generation(): void
    {
        $owner = User::factory()->create();
        $conversation = $owner->aiConversations()->create(['title' => 'Sales history']);
        $ownerMessage = $conversation->messages()->create(['role' => 'owner', 'content' => 'Old chart']);
        $oldChart = ['type' => 'top_products', 'title' => 'Top Products', 'period' => '7days', 'start_date' => '2026-12-17', 'end_date' => '2026-12-23', 'has_data' => false, 'data' => []];
        $assistant = $conversation->messages()->create([
            'role' => 'assistant', 'content' => 'Old response.', 'reply_to_id' => $ownerMessage->id,
            'tool_used' => 'render_business_chart', 'tool_data' => ['__ai_charts' => [$oldChart]],
        ]);
        $calls = 0;
        $this->mock(GeminiService::class, function ($mock) use (&$calls) {
            $mock->shouldReceive('generateContent')->twice()->andReturnUsing(function () use (&$calls) {
                $calls++;

                return $calls === 1
                    ? '{"tool":"render_business_chart","arguments":{"type":"revenue_vs_expenses","period":"today"}}'
                    : 'Updated chart response.';
            });
        });

        $this->actingAsOwner($owner)->postJson(
            '/api/ai/conversations/'.$conversation->id.'/messages/'.$ownerMessage->id.'/edit',
            ['message' => 'Compare today revenue and expenses with a chart.', 'edit_request_id' => '25b4e4a2-bf72-446a-af78-15cb3d01ca84', 'discard_subsequent' => false]
        )->assertOk()
            ->assertJsonPath('data.answer', 'Updated chart response.')
            ->assertJsonPath('data.charts.0.type', 'revenue_vs_expenses');

        $this->assertSame('render_business_chart', $assistant->fresh()->tool_used);
        $this->assertSame('revenue_vs_expenses', $assistant->fresh()->tool_data['__ai_charts'][0]['type']);
        $this->assertSame('Compare today revenue and expenses with a chart.', $ownerMessage->fresh()->content);
    }

    public function test_edit_rejects_other_owners_assistant_messages_and_invalid_content(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $conversation = $owner->aiConversations()->create(['title' => 'Edit permissions']);
        $ownerMessage = $conversation->messages()->create(['role' => 'owner', 'content' => 'Original']);
        $assistant = $conversation->messages()->create([
            'role' => 'assistant', 'content' => 'Reply', 'reply_to_id' => $ownerMessage->id,
        ]);
        $base = '/api/ai/conversations/'.$conversation->id.'/messages/';
        $payload = [
            'message' => 'Changed',
            'edit_request_id' => 'd47a7d47-394e-453e-a54d-c2bb0bd40e69',
            'discard_subsequent' => false,
        ];
        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldNotReceive('generateContent');
        });

        $this->actingAsOwner($otherOwner)->postJson($base.$ownerMessage->id.'/edit', $payload)->assertNotFound();
        $this->actingAsOwner($owner)->postJson($base.$assistant->id.'/edit', $payload)->assertNotFound();
        $this->actingAsOwner($owner)->postJson($base.$ownerMessage->id.'/edit', [
            ...$payload, 'message' => '   ',
        ])->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->assertSame('Original', $ownerMessage->fresh()->content);
    }

    public function test_owner_can_edit_and_retrieve_a_long_multiline_message(): void
    {
        $owner = User::factory()->create();
        $conversation = $owner->aiConversations()->create(['title' => 'Long message']);
        $ownerMessage = $conversation->messages()->create(['role' => 'owner', 'content' => 'Original']);
        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Original reply.',
            'reply_to_id' => $ownerMessage->id,
        ]);
        $message = rtrim(str_repeat("Edited multiline message content.\n", 3000));
        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')->once()->andReturn('Updated reply.');
        });

        $response = $this->actingAsOwner($owner)->postJson(
            '/api/ai/conversations/'.$conversation->id.'/messages/'.$ownerMessage->id.'/edit',
            [
                'message' => $message,
                'edit_request_id' => '314a05dd-b329-471c-9675-0a76641bd907',
                'discard_subsequent' => false,
            ]
        )->assertOk();

        $this->assertSame($message, $ownerMessage->fresh()->content);
        $this->actingAsOwner($owner)->getJson('/api/ai/conversations/'.$conversation->id)
            ->assertOk()
            ->assertJsonPath('data.messages.0.content', $message);
    }

    public function test_editing_an_older_message_requires_confirmation_and_uses_only_preceding_context(): void
    {
        $owner = User::factory()->create();
        $conversation = $owner->aiConversations()->create(['title' => 'Original first message']);
        $contextOwner = $conversation->messages()->create(['role' => 'owner', 'content' => 'Earlier context']);
        $contextAssistant = $conversation->messages()->create([
            'role' => 'assistant', 'content' => 'Earlier response.', 'reply_to_id' => $contextOwner->id,
        ]);
        $firstOwner = $conversation->messages()->create(['role' => 'owner', 'content' => 'Original first message']);
        $firstAssistant = $conversation->messages()->create([
            'role' => 'assistant', 'content' => 'Original first response.', 'reply_to_id' => $firstOwner->id,
        ]);
        $laterOwner = $conversation->messages()->create(['role' => 'owner', 'content' => 'Later turn to replace']);
        $laterAssistant = $conversation->messages()->create([
            'role' => 'assistant', 'content' => 'Later response.', 'reply_to_id' => $laterOwner->id,
        ]);
        $prompts = [];
        $this->mock(GeminiService::class, function ($mock) use (&$prompts) {
            $mock->shouldReceive('generateContent')->twice()
                ->andReturnUsing(function (string $value) use (&$prompts): string {
                    $prompts[] = $value;

                    return count($prompts) === 1
                        ? '{"tool":"get_sales_summary","arguments":{"period":"7days"}}'
                        : 'Updated first response.';
                });
        });
        $endpoint = '/api/ai/conversations/'.$conversation->id.'/messages/'.$firstOwner->id.'/edit';
        $payload = [
            'message' => 'Edited first question',
            'edit_request_id' => '83854a71-f19d-47a2-a1fd-c764bb7792de',
            'discard_subsequent' => false,
        ];

        $this->actingAsOwner($owner)->postJson($endpoint, $payload)
            ->assertStatus(409)
            ->assertJsonPath('data.confirmation_required', true);
        $this->assertSame('Original first message', $conversation->fresh()->title);
        $this->assertSame('Later turn to replace', $laterOwner->fresh()->content);

        $this->actingAsOwner($owner)->postJson($endpoint, [
            ...$payload, 'discard_subsequent' => true,
        ])->assertOk()->assertJsonPath('data.answer', 'Updated first response.')
            ->assertJsonPath('data.tool_used', 'get_sales_summary');

        $this->assertSame('Edited first question', $firstOwner->fresh()->content);
        $this->assertSame('Updated first response.', $firstAssistant->fresh()->content);
        $this->assertDatabaseMissing('ai_messages', ['id' => $laterOwner->id]);
        $this->assertDatabaseMissing('ai_messages', ['id' => $laterAssistant->id]);
        $this->assertSame('Original first message', $conversation->fresh()->title);
        $this->assertCount(2, $prompts);
        foreach ($prompts as $prompt) {
            $this->assertStringContainsString('Earlier context', $prompt);
            $this->assertStringContainsString('Earlier response.', $prompt);
            $this->assertStringNotContainsString('Later turn to replace', $prompt);
            $this->assertStringNotContainsString('Later response.', $prompt);
        }
        $this->assertSame('Earlier context', $contextOwner->fresh()->content);
        $this->assertSame('Earlier response.', $contextAssistant->fresh()->content);
    }

    public function test_failed_edit_generation_preserves_original_message_and_all_later_history(): void
    {
        $owner = User::factory()->create();
        $conversation = $owner->aiConversations()->create(['title' => 'Keep history']);
        $ownerMessage = $conversation->messages()->create(['role' => 'owner', 'content' => 'Original question']);
        $assistant = $conversation->messages()->create([
            'role' => 'assistant', 'content' => 'Original answer.', 'reply_to_id' => $ownerMessage->id,
            'tool_data' => ['__ai_charts' => [['type' => 'sales_trend', 'title' => 'Sales Trend']]],
        ]);
        $laterMessage = $conversation->messages()->create(['role' => 'owner', 'content' => 'Later question']);
        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')->once()
                ->andThrow(new \RuntimeException('Synthetic Gemini failure.'));
        });

        $this->actingAsOwner($owner)->postJson(
            '/api/ai/conversations/'.$conversation->id.'/messages/'.$ownerMessage->id.'/edit',
            [
                'message' => 'Changed question',
                'edit_request_id' => '50493ee1-0d7d-4f39-a1b4-9b1ee01fc2d9',
                'discard_subsequent' => true,
            ]
        )->assertStatus(503)->assertJsonPath('message', 'The message could not be regenerated. Your conversation was not changed. Please try again.');

        $this->assertSame('Original question', $ownerMessage->fresh()->content);
        $this->assertSame('Original answer.', $assistant->fresh()->content);
        $this->assertSame('sales_trend', $assistant->fresh()->tool_data['__ai_charts'][0]['type']);
        $this->assertDatabaseHas('ai_messages', ['id' => $laterMessage->id, 'content' => 'Later question']);
    }

    public function test_owner_can_pin_unpin_and_rename_conversations(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $conversation = $owner->aiConversations()->create(['title' => 'Original title']);

        $this->actingAsOwner($owner)->patchJson('/api/ai/conversations/'.$conversation->id.'/pin', [
            'is_pinned' => true,
        ])->assertOk()->assertJsonPath('data.is_pinned', true);

        $this->actingAsOwner($owner)->patchJson('/api/ai/conversations/'.$conversation->id.'/pin', [
            'is_pinned' => true,
        ])->assertOk()->assertJsonPath('data.is_pinned', true);

        $this->assertSame(1, AIConversation::query()->where('user_id', $owner->id)->where('is_pinned', true)->count());
        $this->actingAsOwner($owner)->getJson('/api/ai/conversations')
            ->assertOk()->assertJsonPath('data.data.0.is_pinned', true);

        $this->actingAsOwner($owner)->patchJson('/api/ai/conversations/'.$conversation->id, [
            'title' => '  Updated title  ',
        ])->assertOk()->assertJsonPath('data.title', 'Updated title');

        $this->actingAsOwner($owner)->patchJson('/api/ai/conversations/'.$conversation->id, [
            'title' => '   ',
        ])->assertUnprocessable()->assertJsonValidationErrors('title');

        $this->actingAsOwner($owner)->patchJson('/api/ai/conversations/'.$conversation->id, [
            'title' => str_repeat('x', 101),
        ])->assertUnprocessable()->assertJsonValidationErrors('title');

        $this->actingAsOwner($otherOwner)->patchJson('/api/ai/conversations/'.$conversation->id.'/pin', [
            'is_pinned' => true,
        ])->assertNotFound();
        $this->actingAsOwner($otherOwner)->patchJson('/api/ai/conversations/'.$conversation->id, [
            'title' => 'Stolen title',
        ])->assertNotFound();

        $this->actingAsOwner($owner)->patchJson('/api/ai/conversations/'.$conversation->id.'/pin', [
            'is_pinned' => false,
        ])->assertOk()->assertJsonPath('data.is_pinned', false);
    }

    public function test_delete_is_owner_scoped_and_removes_conversation_messages(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $conversation = $owner->aiConversations()->create(['title' => 'Delete me']);
        $conversation->messages()->create(['role' => 'owner', 'content' => 'Message']);

        $this->actingAsOwner($otherOwner)->deleteJson('/api/ai/conversations/'.$conversation->id)
            ->assertNotFound();
        $this->assertDatabaseHas('ai_conversations', ['id' => $conversation->id]);

        $this->actingAsOwner($owner)->deleteJson('/api/ai/conversations/'.$conversation->id)
            ->assertOk()->assertJsonPath('data.id', $conversation->id);
        $this->assertDatabaseMissing('ai_conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('ai_messages', ['conversation_id' => $conversation->id]);
    }
}
