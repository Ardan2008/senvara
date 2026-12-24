<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\AI\GeminiService;
use App\Services\ApprovalRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AIActionProposalTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    private function product(User $owner, string $name = 'Tea'): Product
    {
        return $owner->products()->create([
            'name' => $name,
            'sku' => 'SKU-'.$owner->id.'-'.str_replace(' ', '-', $name).'-'.($owner->products()->count() + 1),
            'description' => 'Product for proposal tests.',
            'cost_price' => '5.00',
            'selling_price' => '10.00',
            'stock' => 4,
            'minimum_stock' => 1,
            'unit' => 'unit',
            'is_active' => true,
        ]);
    }

    private function proposalTool(string $action, string $product, string $value, string $reason): string
    {
        return json_encode([
            'tool' => 'propose_product_adjustment',
            'arguments' => (object) [
                'product_name' => $product,
                'action_type' => $action,
                'proposed_value' => $value,
                'reason' => $reason,
            ],
        ], JSON_THROW_ON_ERROR);
    }

    public function test_explicit_price_proposal_creates_pending_request_without_changing_product(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->twice()->andReturn(
            $this->proposalTool('price_adjustment', 'Tea', '20.25', 'supplier costs increased'),
            'A pending request was created. Owner approval is required; the product has not changed.'
        ));

        $response = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Prepare a price adjustment for Tea to 20.25 because supplier costs increased.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.approval_proposal.action_type', 'price_adjustment')
            ->assertJsonPath('data.approval_proposal.current_value', '10.00')
            ->assertJsonPath('data.approval_proposal.proposed_value', '20.25')
            ->assertJsonPath('data.approval_proposal.request_status', 'pending')
            ->assertJsonPath('data.approval_proposal.requires_owner_approval', true)
            ->assertJsonPath('data.approval_proposal.product_changed', false);
        $this->assertSame('10.00', $product->fresh()->selling_price);
        $this->assertSame(0, StockAdjustment::query()->count());
        $request = ApprovalRequest::query()->sole();
        $this->assertSame('selling_price', $request->target_field);
        $this->assertSame($response->json('data.user_message_id'), $request->source_message_id);
        $this->assertSame($response->json('data.conversation_id'), $request->source_conversation_id);
    }

    public function test_exact_sku_price_proposal_prompt_calls_tool_and_matches_grouped_idr_value(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner, 'Coffee');
        $product->forceFill(['sku' => 'COFFEE-001'])->save();
        $initialPrompt = null;
        $prompts = [];
        $this->mock(GeminiService::class, function ($mock) use (&$initialPrompt, &$prompts) {
            $mock->shouldReceive('generateContent')->twice()->andReturnUsing(function (string $prompt) use (&$initialPrompt, &$prompts) {
                $prompts[] = $prompt;
                if ($initialPrompt === null) {
                    $initialPrompt = $prompt;

                    return $this->proposalTool(
                        'price_adjustment',
                        'COFFEE-001',
                        '20000.00',
                        'supplier costs have increased'
                    );
                }

                return 'A pending price adjustment request was created. Owner approval is required; no product change has been applied.';
            });
        });

        $response = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Propose changing the selling price of the product with SKU COFFEE-001 to IDR 20,000 because supplier costs have increased.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.approval_proposal.action_type', 'price_adjustment')
            ->assertJsonPath('data.approval_proposal.product_id', $product->id)
            ->assertJsonPath('data.approval_proposal.product_name', 'Coffee')
            ->assertJsonPath('data.approval_proposal.current_value', '10.00')
            ->assertJsonPath('data.approval_proposal.proposed_value', '20000.00')
            ->assertJsonPath('data.approval_proposal.request_status', 'pending');

        $this->assertIsString($initialPrompt);
        $this->assertStringContainsString('propose_product_adjustment', $initialPrompt);
        $this->assertStringContainsString('MANDATORY PROPOSAL TOOL RULE', $initialPrompt);
        $this->assertStringContainsString('MUST call propose_product_adjustment', $initialPrompt);
        $this->assertStringContainsString('exact SKU', $initialPrompt);
        $this->assertStringContainsString('propose_product_adjustment', $initialPrompt);
        foreach ($prompts as $prompt) {
            $this->assertStringContainsString('LANGUAGE RULE — highest priority for every natural-language response:', $prompt);
            $this->assertStringContainsString('approval proposal descriptions', $prompt);
            $this->assertStringContainsString('Never default to Indonesian or any other language', $prompt);
        }
        $this->assertSame('10.00', $product->fresh()->selling_price);
        $this->assertSame(1, ApprovalRequest::query()->count());
    }

    public function test_exact_25000_sku_price_proposal_prompt_calls_tool_and_creates_pending_request(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner, 'Coffee');
        $product->forceFill(['sku' => 'COFFEE-001'])->save();
        $initialPrompt = null;
        $prompts = [];
        $this->mock(GeminiService::class, function ($mock) use (&$initialPrompt, &$prompts) {
            $mock->shouldReceive('generateContent')->twice()->andReturnUsing(function (string $prompt) use (&$initialPrompt, &$prompts) {
                $prompts[] = $prompt;
                if ($initialPrompt === null) {
                    $initialPrompt = $prompt;

                    return $this->proposalTool(
                        'price_adjustment',
                        'COFFEE-001',
                        '25000.00',
                        'supplier costs have increased'
                    );
                }

                return 'The pending request requires owner approval.';
            });
        });

        $response = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Propose changing the selling price of the product with SKU COFFEE-001 to IDR 25,000 because supplier costs have increased.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.approval_proposal.action_type', 'price_adjustment')
            ->assertJsonPath('data.approval_proposal.product_id', $product->id)
            ->assertJsonPath('data.approval_proposal.proposed_value', '25000.00')
            ->assertJsonPath('data.approval_proposal.request_status', 'pending');
        $this->assertIsString($initialPrompt);
        $this->assertStringContainsString('propose_product_adjustment', $initialPrompt);
        $this->assertStringContainsString('MANDATORY PROPOSAL TOOL RULE', $initialPrompt);
        $this->assertStringContainsString('MUST call propose_product_adjustment', $initialPrompt);
        foreach ($prompts as $prompt) {
            $this->assertStringContainsString('LANGUAGE RULE — highest priority for every natural-language response:', $prompt);
            $this->assertStringContainsString('approval proposal descriptions', $prompt);
        }
        $this->assertSame('10.00', $product->fresh()->selling_price);
        $this->assertSame(1, ApprovalRequest::query()->count());
    }

    public function test_explicit_sku_proposal_fallback_recovers_when_gemini_does_not_select_the_tool(): void
    {
        $amounts = [
            ['20,000', '20000.00'],
            ['25,000', '25000.00'],
            ['25,000.00', '25000.00'],
            ['1,234.56', '1234.56'],
            ['1234.5', '1234.50'],
        ];
        $initialPrompts = [];
        $finalPrompts = [];
        $this->mock(GeminiService::class, function ($mock) use (&$initialPrompts, &$finalPrompts) {
            $mock->shouldReceive('generateContent')->times(10)->andReturnUsing(function (string $prompt) use (&$initialPrompts, &$finalPrompts) {
                if (str_contains($prompt, 'Only use the following allowlisted tools:')) {
                    $initialPrompts[] = $prompt;

                    return 'I do not have a product pricing proposal tool available.';
                }

                $finalPrompts[] = $prompt;

                return 'A pending proposal request has been created for owner review.';
            });
        });

        foreach ($amounts as [$amount, $expected]) {
            $owner = User::factory()->create();
            $product = $this->product($owner, 'Coffee');
            $product->forceFill(['sku' => 'COFFEE-001'])->save();
            $response = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
                'message' => "Propose changing the selling price of the product with SKU COFFEE-001 to IDR {$amount} because supplier costs have increased.",
            ]);

            $response->assertOk()
                ->assertJsonPath('data.approval_proposal.request_status', 'pending')
                ->assertJsonPath('data.approval_proposal.proposed_value', $expected);
            $this->assertStringContainsString('propose_product_adjustment', end($initialPrompts));
            $this->assertStringContainsString('MANDATORY PROPOSAL TOOL RULE', end($initialPrompts));
            $this->assertStringContainsString('LANGUAGE RULE — highest priority for every natural-language response:', end($initialPrompts));
            $this->assertSame('10.00', $product->fresh()->selling_price);
            $this->assertSame(1, ApprovalRequest::query()->where('user_id', $owner->id)->count());
        }

        foreach ($finalPrompts as $prompt) {
            $this->assertStringContainsString('LANGUAGE RULE — highest priority for every natural-language response:', $prompt);
            $this->assertStringContainsString('fallback answers after tool execution.', $prompt);
        }
    }

    public function test_indonesian_price_proposal_uses_language_rule_in_both_gemini_stages(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner, 'Coffee');
        $product->forceFill(['sku' => 'COFFEE-001'])->save();
        $prompts = [];
        $this->mock(GeminiService::class, function ($mock) use (&$prompts) {
            $mock->shouldReceive('generateContent')->twice()->andReturnUsing(function (string $prompt) use (&$prompts) {
                $prompts[] = $prompt;

                return count($prompts) === 1
                    ? $this->proposalTool('price_adjustment', 'COFFEE-001', '25000.00', 'biaya pemasok meningkat')
                    : 'Permintaan perubahan harga menunggu persetujuan pemilik. Harga produk belum berubah.';
            });
        });

        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Usulkan perubahan harga jual produk dengan SKU COFFEE-001 menjadi IDR 25,000 karena biaya pemasok meningkat.',
        ])->assertOk()
            ->assertJsonPath('data.approval_proposal.request_status', 'pending')
            ->assertJsonPath('data.answer', 'Permintaan perubahan harga menunggu persetujuan pemilik. Harga produk belum berubah.');

        $this->assertSame('10.00', $product->fresh()->selling_price);
        $this->assertCount(2, $prompts);
        foreach ($prompts as $prompt) {
            $this->assertStringContainsString('LANGUAGE RULE — highest priority for every natural-language response:', $prompt);
            $this->assertStringContainsString('Automatically identify the primary language of the user\'s latest message', $prompt);
        }
    }

    public function test_refusal_fallback_does_not_create_request_when_explicit_reason_is_missing(): void
    {
        $owner = User::factory()->create();
        $this->product($owner, 'Coffee')->forceFill(['sku' => 'COFFEE-001'])->save();
        $initialPrompt = null;
        $this->mock(GeminiService::class, function ($mock) use (&$initialPrompt) {
            $mock->shouldReceive('generateContent')->once()->andReturnUsing(function (string $prompt) use (&$initialPrompt) {
                $initialPrompt = $prompt;

                return 'I cannot create that request without a reason.';
            });
        });

        $response = $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Propose changing the selling price of the product with SKU COFFEE-001 to IDR 25,000.',
        ]);

        $response->assertOk()->assertJsonPath('data.approval_proposal', null);
        $this->assertStringContainsString('propose_product_adjustment', (string) $initialPrompt);
        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_proposal_value_match_uses_exact_decimal_normalization_for_idr_grouping(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner, 'Coffee');
        $product->forceFill(['sku' => 'COFFEE-001'])->save();
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->twice()->andReturn(
            $this->proposalTool('price_adjustment', 'COFFEE-001', '20000.00', 'supplier costs have increased'),
            'The request is pending owner approval.'
        ));

        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Propose changing the selling price of the product with SKU COFFEE-001 to IDR 20,000 because supplier costs have increased.',
        ])->assertOk();

        $request = ApprovalRequest::query()->sole();
        $this->assertSame('20000.00', $request->proposed_value);
        $this->assertSame('10.00', $product->fresh()->selling_price);
    }

    public function test_explicit_stock_proposal_creates_pending_request_and_does_not_adjust_stock(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->twice()->andReturn(
            $this->proposalTool('stock_adjustment', 'Tea', '12', 'a physical count'),
            'The stock request is pending owner approval.'
        ));

        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Create a stock adjustment request for Tea to 12 units after a physical count.',
        ])->assertOk()->assertJsonPath('data.approval_proposal.action_type', 'stock_adjustment');

        $this->assertSame(4, $product->fresh()->stock);
        $this->assertSame('stock', ApprovalRequest::query()->sole()->target_field);
        $this->assertSame(0, StockAdjustment::query()->count());
    }

    public function test_informational_questions_cannot_create_requests_even_if_model_returns_proposal_tool(): void
    {
        $owner = User::factory()->create();
        $this->product($owner);
        $initialPrompt = null;
        $this->mock(GeminiService::class, function ($mock) use (&$initialPrompt) {
            $mock->shouldReceive('generateContent')->twice()->andReturnUsing(function (string $prompt, bool $jsonMode = false) use (&$initialPrompt) {
                if (! $jsonMode && str_contains($prompt, 'Only use the following allowlisted tools:')) {
                    $initialPrompt = $prompt;
                    if (str_contains($prompt, 'propose_product_adjustment')) {
                        throw new \RuntimeException('The proposal tool should not be available for informational prompts.');
                    }

                    return json_encode([
                        'tool' => 'propose_product_adjustment',
                        'arguments' => (object) [
                            'product_name' => 'Tea', 'action_type' => 'price_adjustment',
                            'proposed_value' => '20.00', 'reason' => 'Suggested change.',
                        ],
                    ], JSON_THROW_ON_ERROR);
                }

                return 'Please ask explicitly if you want a request prepared.';
            });
        });

        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'What would happen if I increased the selling price of product SKU COFFEE-001 to IDR 25,000?',
        ])->assertOk()
            ->assertJsonPath('data.answer', 'Please ask explicitly if you want a request prepared.')
            ->assertJsonPath('data.approval_proposal', null);
        $this->assertIsString($initialPrompt);
        $this->assertStringNotContainsString('propose_product_adjustment', $initialPrompt);
        $this->assertStringContainsString('RESPONSE LANGUAGE: English.', $initialPrompt);
        $this->assertStringContainsString('A question about what would happen after a price change is informational', $initialPrompt);
        $this->assertStringContainsString('LANGUAGE RULE — highest priority for every natural-language response:', $initialPrompt);
        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_ambiguous_or_foreign_product_requires_clarification(): void
    {
        $owner = User::factory()->create();
        $this->product($owner, 'Tea');
        $this->product($owner, 'Tea');
        $foreign = User::factory()->create();
        $this->product($foreign, 'Foreign Tea');
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->times(4)->andReturn(
            $this->proposalTool('price_adjustment', 'Tea', '20.00', 'Supplier costs changed.'),
            'Please specify which Tea product you mean.',
            $this->proposalTool('stock_adjustment', 'Foreign Tea', '8', 'a count'),
            'I could not find that product in your catalog.'
        ));

        foreach ([
            'Prepare a price adjustment for Tea as suppliers changed prices.',
            'Prepare a stock adjustment for Foreign Tea after a count.',
        ] as $message) {
            $this->actingAsOwner($owner)->postJson('/api/ai/chat', ['message' => $message])->assertOk();
        }
        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_source_recommendation_is_owner_scoped_and_saved_when_valid(): void
    {
        $owner = User::factory()->create();
        $foreignOwner = User::factory()->create();
        $this->product($owner);
        $ownedRecommendation = $owner->businessRecommendations()->create([
            'recommendation_type' => 'pricing', 'title' => 'Review Tea price', 'description' => 'Price opportunity.',
            'reasoning' => 'Owner data.', 'priority' => 'medium', 'status' => 'pending', 'supporting_data' => [],
            'data_snapshot_at' => now(), 'finding_hash' => hash('sha256', 'owned-ai-proposal'),
        ]);
        $foreignRecommendation = $foreignOwner->businessRecommendations()->create([
            'recommendation_type' => 'pricing', 'title' => 'Foreign review', 'description' => 'Foreign data.',
            'reasoning' => 'Foreign data.', 'priority' => 'medium', 'status' => 'pending', 'supporting_data' => [],
            'data_snapshot_at' => now(), 'finding_hash' => hash('sha256', 'foreign-ai-proposal'),
        ]);
        $validTool = json_decode($this->proposalTool('price_adjustment', 'Tea', '20.00', 'Supplier costs changed.'), true);
        $validTool['arguments']['source_recommendation_id'] = $ownedRecommendation->id;
        $foreignTool = json_decode($this->proposalTool('price_adjustment', 'Tea', '30.00', 'Supplier costs changed.'), true);
        $foreignTool['arguments']['source_recommendation_id'] = $foreignRecommendation->id;
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->times(4)->andReturn(
            json_encode($validTool, JSON_THROW_ON_ERROR),
            'Request saved.',
            json_encode($foreignTool, JSON_THROW_ON_ERROR),
            'I could not associate that request with your recommendation.'
        ));

        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Prepare a price adjustment for Tea to 20.00 because supplier costs changed.',
        ])->assertOk()->assertJsonPath('data.approval_proposal.request_status', 'pending');
        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Prepare a price adjustment for Tea to 30.00 because supplier costs changed.',
        ])->assertOk()->assertJsonPath('data.approval_proposal', null);

        $this->assertSame(1, ApprovalRequest::query()->count());
        $this->assertSame($ownedRecommendation->id, ApprovalRequest::query()->sole()->source_recommendation_id);
        $this->assertSame('pending', $ownedRecommendation->fresh()->status);
    }

    public function test_ai_retry_reuses_proposal_and_history_restores_reference(): void
    {
        $owner = User::factory()->create();
        $this->product($owner);
        $clientMessageId = 'bc37ddf7-4b52-44fd-9cc7-8fd911edb837';
        $calls = 0;
        $this->mock(GeminiService::class, function ($mock) use (&$calls) {
            $mock->shouldReceive('generateContent')->times(4)->andReturnUsing(function () use (&$calls) {
                $calls++;
                if ($calls === 1 || $calls === 3) {
                    return $this->proposalTool('price_adjustment', 'Tea', '20.00', 'Supplier costs changed.');
                }
                if ($calls === 2) {
                    throw new \RuntimeException('Synthetic final response failure.');
                }

                return 'A pending request exists and requires owner approval.';
            });
        });

        $payload = [
            'message' => 'Prepare a price adjustment for Tea to 20.00 because supplier costs changed.',
            'client_message_id' => $clientMessageId,
        ];
        $this->actingAsOwner($owner)->postJson('/api/ai/chat', $payload)->assertStatus(503);
        $retry = $this->actingAsOwner($owner)->postJson('/api/ai/chat', $payload)->assertOk();
        $this->assertSame(1, ApprovalRequest::query()->count());
        $requestId = ApprovalRequest::query()->sole()->id;
        $retry->assertJsonPath('data.approval_proposal.request_id', $requestId);

        $history = $this->actingAsOwner($owner)->getJson('/api/ai/conversations/'.$retry->json('data.conversation_id'));
        $history->assertOk()->assertJsonPath('data.messages.1.approval_proposal.request_id', $requestId);
    }

    public function test_invalid_values_and_unsupported_approval_tools_do_not_write(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->once()->andReturn(
            $this->proposalTool('stock_adjustment', 'Tea', '2.5', 'a physical count')
        ));

        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Prepare a stock adjustment for Tea to 2.5 after a physical count.',
        ])->assertUnprocessable();
        $this->assertSame(0, ApprovalRequest::query()->count());
        $this->assertSame(4, $product->fresh()->stock);

        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_missing_reason_or_owner_proposed_value_requires_clarification(): void
    {
        $owner = User::factory()->create();
        $this->product($owner);
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->times(4)->andReturn(
            $this->proposalTool('price_adjustment', 'Tea', '20.00', 'a price adjustment'),
            'Please provide a reason for the adjustment.',
            $this->proposalTool('price_adjustment', 'Tea', '30.00', 'supplier costs increased'),
            'Please confirm the proposed price value.',
        ));

        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Prepare a price adjustment for Tea to 20.00.',
        ])->assertOk()->assertJsonPath('data.approval_proposal', null);
        $this->actingAsOwner($owner)->postJson('/api/ai/chat', [
            'message' => 'Prepare a price adjustment for Tea because supplier costs increased.',
        ])->assertOk()->assertJsonPath('data.approval_proposal', null);

        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_ai_cannot_approve_or_reject_requests_through_tool_calls(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $request = app(ApprovalRequestService::class)->create($owner, [
            'product_id' => $product->id,
            'action_type' => 'price_adjustment',
            'target_field' => 'selling_price',
            'proposed_value' => '20.00',
            'reason' => 'Test pending request.',
        ]);
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->once()->andReturn(
            json_encode(['tool' => 'approve_approval_request', 'arguments' => (object) ['request_id' => $request->id]], JSON_THROW_ON_ERROR)
        ));

        $response = $this->actingAsOwner($owner)->postJson('/api/ai/chat', ['message' => 'Hello.']);
        $this->assertNotSame(201, $response->getStatusCode());
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame('10.00', $product->fresh()->selling_price);
    }

    public function test_message_edit_cannot_create_an_action_proposal(): void
    {
        $owner = User::factory()->create();
        $this->product($owner);
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->once()->andReturn('Initial answer.'));
        $chat = $this->actingAsOwner($owner)->postJson('/api/ai/chat', ['message' => 'Hello.'])->assertOk();
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('generateContent')->twice()->andReturn(
            $this->proposalTool('price_adjustment', 'Tea', '20.00', 'Supplier costs changed.'),
            'I have not created or approved a request during message editing.'
        ));

        $this->actingAsOwner($owner)->postJson('/api/ai/conversations/'.$chat->json('data.conversation_id').'/messages/'.$chat->json('data.user_message_id').'/edit', [
            'message' => 'Prepare a price adjustment for Tea to 20.00 because supplier costs changed.',
            'edit_request_id' => '9080fc1a-a573-4d31-a3e2-418e9f63cf6c',
            'discard_subsequent' => true,
        ])->assertOk();
        $this->assertSame(0, ApprovalRequest::query()->count());
    }
}
