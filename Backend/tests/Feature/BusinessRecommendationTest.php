<?php

namespace Tests\Feature;

use App\Models\BusinessRecommendation;
use App\Models\User;
use App\Services\AI\BusinessRecommendationService;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class BusinessRecommendationTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    private function createExpense(User $user, string $name = 'Packaging'): void
    {
        $user->expenses()->create([
            'name' => $name,
            'category' => 'Operations',
            'description' => 'Business supplies.',
            'amount' => '1250.00',
            'expense_date' => now()->toDateString(),
            'payment_method' => 'cash',
        ]);
    }

    public function test_generate_creates_owner_scoped_recommendation_from_verified_expense_data_and_deduplicates(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->createExpense($owner);
        $this->createExpense($other, 'Other expense');

        $generated = $this->actingAsOwner($owner)->postJson('/api/recommendations/generate')
            ->assertOk()
            ->assertJsonPath('data.created_count', 1);
        $record = BusinessRecommendation::query()->where('user_id', $owner->id)->firstOrFail();

        $this->assertSame('expense_management', $record->recommendation_type);
        $this->assertSame('1250.00', $record->supporting_data['total_expenses']);
        $this->assertSame('pending', $record->status);
        $this->assertNull($record->source_message_id);
        $this->assertSame(1, BusinessRecommendation::query()->where('user_id', $owner->id)->count());

        $this->actingAsOwner($owner)->postJson('/api/recommendations/generate')
            ->assertOk()->assertJsonPath('data.created_count', 0);
        $this->assertSame(1, BusinessRecommendation::query()->where('user_id', $owner->id)->count());
        $this->assertSame(0, BusinessRecommendation::query()->where('user_id', $other->id)->count());
        $this->assertSame(1, $owner->expenses()->count());
        $this->assertSame(1, $other->expenses()->count());
    }

    public function test_empty_or_insufficient_data_creates_no_recommendations(): void
    {
        $owner = User::factory()->create();

        $this->actingAsOwner($owner)->postJson('/api/recommendations/generate')
            ->assertOk()->assertJsonPath('data.created_count', 0);
        $this->assertSame(0, BusinessRecommendation::query()->count());
    }

    public function test_generation_uses_verified_sales_stock_cost_and_profit_findings(): void
    {
        $owner = User::factory()->create();
        $lowStock = $owner->products()->create([
            'name' => 'Low Stock Tea', 'sku' => 'TEA-LOW', 'cost_price' => '400.00', 'selling_price' => '800.00',
            'stock' => 2, 'minimum_stock' => 5, 'unit' => 'pack', 'is_active' => true,
        ]);
        $readyProduct = $owner->products()->create([
            'name' => 'Popular Coffee', 'sku' => 'COF-POPULAR', 'cost_price' => '500.00', 'selling_price' => '1000.00',
            'stock' => 20, 'minimum_stock' => 2, 'unit' => 'bag', 'is_active' => true,
        ]);
        $sale = $owner->sales()->create([
            'invoice_number' => 'REC-001', 'sold_at' => now(), 'subtotal' => '2000.00', 'discount' => '0.00',
            'total' => '2000.00', 'total_cost' => '1000.00', 'gross_profit' => '1000.00',
        ]);
        $sale->items()->create([
            'product_id' => $readyProduct->id, 'product_name' => $readyProduct->name, 'sku' => $readyProduct->sku,
            'cost_price' => '500.00', 'selling_price' => '1000.00', 'quantity' => 2,
            'subtotal' => '2000.00', 'discount_amount' => '0.00', 'total_cost' => '1000.00', 'gross_profit' => '1000.00',
        ]);
        $beforeStock = [$lowStock->fresh()->stock, $readyProduct->fresh()->stock];

        $this->actingAsOwner($owner)->postJson('/api/recommendations/generate')->assertOk();

        $types = BusinessRecommendation::query()->where('user_id', $owner->id)->pluck('recommendation_type')->all();
        $this->assertContains('low_stock', $types);
        $this->assertContains('top_products', $types);
        $this->assertContains('sales_performance', $types);
        $this->assertContains('profit_review', $types);
        $this->assertContains('promotion_opportunity', $types);
        $this->assertSame($beforeStock, [$lowStock->fresh()->stock, $readyProduct->fresh()->stock]);
        $this->assertSame(1, $owner->sales()->count());
        $this->assertSame(1, $owner->sales()->first()->items()->count());
    }

    public function test_owner_can_filter_paginate_review_and_dismiss_pending_recommendations_only(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $review = $owner->businessRecommendations()->create([
            'recommendation_type' => 'expense_management', 'title' => 'Review expenses',
            'description' => 'Review the current period.', 'reasoning' => 'Expenses were recorded.',
            'priority' => 'medium', 'status' => 'pending', 'supporting_data' => ['total_expenses' => '10.00'],
            'data_snapshot_at' => now('Asia/Jakarta'), 'finding_hash' => hash('sha256', 'review'),
        ]);
        $dismiss = $owner->businessRecommendations()->create([
            'recommendation_type' => 'low_stock', 'title' => 'Review stock',
            'description' => 'Check stock.', 'reasoning' => 'Inventory snapshot.',
            'priority' => 'high', 'status' => 'pending', 'supporting_data' => ['total' => 1],
            'data_snapshot_at' => now('Asia/Jakarta'), 'finding_hash' => hash('sha256', 'dismiss'),
        ]);
        $foreign = $other->businessRecommendations()->create([
            'recommendation_type' => 'low_stock', 'title' => 'Private', 'description' => 'Private',
            'reasoning' => 'Private', 'priority' => 'low', 'status' => 'pending', 'supporting_data' => [],
            'data_snapshot_at' => now('Asia/Jakarta'), 'finding_hash' => hash('sha256', 'foreign'),
        ]);

        $this->actingAsOwner($owner)->getJson('/api/recommendations?status=pending&priority=medium&type=expense_management&per_page=1')
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $review->id);
        $this->actingAsOwner($owner)->getJson('/api/recommendations/'.$foreign->id)->assertNotFound();
        $this->actingAsOwner($other)->patchJson('/api/recommendations/'.$review->id.'/review')->assertNotFound();

        $this->actingAsOwner($owner)->patchJson('/api/recommendations/'.$review->id.'/review')
            ->assertOk()->assertJsonPath('data.status', 'reviewed');
        $this->actingAsOwner($owner)->patchJson('/api/recommendations/'.$review->id.'/review')->assertStatus(409);
        $this->actingAsOwner($owner)->patchJson('/api/recommendations/'.$review->id.'/dismiss')->assertStatus(409);
        $this->actingAsOwner($owner)->patchJson('/api/recommendations/'.$dismiss->id.'/dismiss')
            ->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->actingAsOwner($owner)->patchJson('/api/recommendations/'.$dismiss->id.'/review')->assertStatus(409);

        $this->assertNotNull($review->fresh()->reviewed_at);
        $this->assertNotNull($dismiss->fresh()->dismissed_at);
    }

    public function test_recommendation_endpoints_require_authentication_and_validate_filters(): void
    {
        $this->getJson('/api/recommendations')->assertUnauthorized();
        $this->postJson('/api/recommendations/generate')->assertUnauthorized();

        $owner = User::factory()->create();
        $this->actingAsOwner($owner)->getJson('/api/recommendations?status=unknown')->assertUnprocessable();
        $this->actingAsOwner($owner)->getJson('/api/recommendations?priority=urgent')->assertUnprocessable();
        $this->actingAsOwner($owner)->getJson('/api/recommendations?type=unknown')->assertUnprocessable();
    }

    public function test_completed_ai_tool_response_captures_source_and_retry_does_not_duplicate(): void
    {
        $owner = User::factory()->create();
        $this->createExpense($owner);
        $clientMessageId = '3e350c1e-ad9a-42a8-87d5-28a5fc0d70a1';
        $calls = 0;
        $this->mock(GeminiService::class, function ($mock) use (&$calls) {
            $mock->shouldReceive('generateContent')->twice()->andReturnUsing(function () use (&$calls) {
                $calls++;

                return $calls === 1
                    ? '{"tool":"get_expense_summary","arguments":{"period":"7days"}}'
                    : 'Review the recorded expense activity.';
            });
        });

        $payload = ['message' => 'Summarize my expenses.', 'client_message_id' => $clientMessageId];
        $response = $this->actingAsOwner($owner)->postJson('/api/ai/chat', $payload)->assertOk();
        $this->actingAsOwner($owner)->postJson('/api/ai/chat', $payload)->assertOk();

        $recommendation = BusinessRecommendation::query()->where('user_id', $owner->id)->firstOrFail();
        $this->assertSame($response->json('data.conversation_id'), $recommendation->source_conversation_id);
        $this->assertSame($response->json('data.assistant_message_id'), $recommendation->source_message_id);
        $this->assertSame(1, BusinessRecommendation::query()->count());
    }

    public function test_foreign_source_messages_are_ignored_when_capturing_recommendations(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $conversation = $other->aiConversations()->create(['title' => 'Foreign']);
        $message = $conversation->messages()->create([
            'role' => 'assistant', 'content' => 'Private', 'tool_used' => 'get_expense_summary',
            'tool_data' => ['total_transactions' => 1, 'total_expenses' => '9.00', 'categories' => []],
        ]);

        $this->assertTrue(app(BusinessRecommendationService::class)->captureAssistantMessage($owner, $message)->isEmpty());
        $this->assertSame(0, BusinessRecommendation::query()->count());
    }
}
