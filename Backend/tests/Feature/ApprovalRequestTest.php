<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ApprovalRequestTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    private function product(User $owner, array $overrides = []): Product
    {
        return $owner->products()->create(array_merge([
            'name' => 'Approval Product',
            'sku' => 'APR-'.$owner->id.'-'.uniqid(),
            'description' => 'Product for approval tests.',
            'cost_price' => '4.00',
            'selling_price' => '10.00',
            'stock' => 5,
            'minimum_stock' => 2,
            'unit' => 'pcs',
            'is_active' => true,
        ], $overrides));
    }

    private function requestPayload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'product_id' => $product->id,
            'action_type' => 'price_adjustment',
            'target_field' => 'selling_price',
            'proposed_value' => '12.50',
            'reason' => 'The current supplier cost and price review supports this change.',
        ], $overrides);
    }

    private function createApproval(User $owner, Product $product, array $overrides = []): ApprovalRequest
    {
        return $owner->approvalRequests()->create(array_merge([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'action_type' => 'price_adjustment',
            'target_field' => 'selling_price',
            'current_value' => $product->selling_price,
            'proposed_value' => '12.50',
            'reason' => 'Approved test adjustment.',
            'status' => 'pending',
        ], $overrides));
    }

    public function test_owner_can_create_and_approve_a_price_adjustment_request(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);

        $created = $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($product))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.current_value', '10.00')
            ->assertJsonPath('data.proposed_value', '12.50')
            ->assertJsonPath('data.target_field', 'selling_price');
        $requestId = $created->json('data.id');

        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$requestId.'/approve')
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame('12.50', $product->fresh()->selling_price);
        $this->assertSame('4.00', $product->fresh()->cost_price);
        $this->assertSame(0, $owner->stockAdjustments()->count());
        $this->assertNotNull(ApprovalRequest::findOrFail($requestId)->approved_at);
    }

    public function test_owner_can_approve_stock_adjustment_and_it_is_audited_atomically(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $response = $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($product, [
            'action_type' => 'stock_adjustment',
            'target_field' => 'stock',
            'proposed_value' => 12,
        ]))->assertCreated();
        $requestId = $response->json('data.id');

        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$requestId.'/approve')
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame(12, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_adjustments', [
            'user_id' => $owner->id,
            'product_id' => $product->id,
            'approval_request_id' => $requestId,
            'previous_stock' => 5,
            'new_stock' => 12,
            'reason' => 'The current supplier cost and price review supports this change.',
        ]);
        $this->assertSame(1, StockAdjustment::query()->where('approval_request_id', $requestId)->count());
    }

    public function test_rejection_never_changes_product_and_finalized_requests_cannot_be_reused(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $request = $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($product, [
            'action_type' => 'stock_adjustment', 'target_field' => 'stock', 'proposed_value' => 1,
        ]))->assertCreated();
        $id = $request->json('data.id');

        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$id.'/reject', ['decision_note' => 'Keep current stock.'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame(0, StockAdjustment::query()->count());
        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$id.'/approve')->assertStatus(409);
        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$id.'/reject')->assertStatus(409);
    }

    public function test_owner_isolation_applies_to_targets_requests_and_source_recommendations(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $foreignProduct = $this->product($other);
        $foreignRecommendation = $other->businessRecommendations()->create([
            'recommendation_type' => 'low_stock', 'title' => 'Private recommendation',
            'description' => 'Private', 'reasoning' => 'Private', 'priority' => 'low', 'status' => 'pending',
            'supporting_data' => [], 'data_snapshot_at' => now(), 'finding_hash' => hash('sha256', 'approval-foreign-rec'),
        ]);

        $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($foreignProduct))->assertNotFound();
        $ownedProduct = $this->product($owner);
        $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($ownedProduct, [
            'source_recommendation_id' => $foreignRecommendation->id,
        ]))->assertNotFound();

        $request = $this->createApproval($other, $foreignProduct);
        $this->actingAsOwner($owner)->getJson('/api/approval-requests/'.$request->id)->assertNotFound();
        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$request->id.'/approve')->assertNotFound();
        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$request->id.'/reject')->assertNotFound();
        $this->actingAsOwner($owner)->getJson('/api/approval-requests?status=pending')->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_invalid_action_values_and_duplicate_pending_requests_are_rejected(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $endpoint = '/api/approval-requests';
        $this->actingAsOwner($owner)->postJson($endpoint, $this->requestPayload($product, [
            'action_type' => 'stock_adjustment', 'target_field' => 'selling_price', 'proposed_value' => 4,
        ]))->assertUnprocessable();
        $this->actingAsOwner($owner)->postJson($endpoint, $this->requestPayload($product, ['proposed_value' => '-1.00']))
            ->assertUnprocessable()->assertJsonValidationErrors('proposed_value');
        $this->actingAsOwner($owner)->postJson($endpoint, $this->requestPayload($product, ['proposed_value' => '10.001']))
            ->assertUnprocessable()->assertJsonValidationErrors('proposed_value');
        $this->actingAsOwner($owner)->postJson($endpoint, $this->requestPayload($product, ['proposed_value' => '10.00']))
            ->assertUnprocessable()->assertJsonValidationErrors('proposed_value');
        $this->actingAsOwner($owner)->postJson($endpoint, $this->requestPayload($product, [
            'action_type' => 'stock_adjustment', 'target_field' => 'stock', 'proposed_value' => 1.5,
        ]))->assertUnprocessable();

        $payload = $this->requestPayload($product);
        $this->actingAsOwner($owner)->postJson($endpoint, $payload)->assertCreated();
        $this->actingAsOwner($owner)->postJson($endpoint, $payload)->assertStatus(409);
        $this->assertSame(1, $owner->approvalRequests()->count());
    }

    public function test_stale_product_value_blocks_approval_without_mutating_product(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $response = $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($product))->assertCreated();
        $id = $response->json('data.id');
        $product->forceFill(['selling_price' => '11.00'])->save();

        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$id.'/approve')->assertStatus(409);
        $this->assertSame('11.00', $product->fresh()->selling_price);
        $this->assertSame('pending', ApprovalRequest::findOrFail($id)->status);
        $this->assertSame(0, StockAdjustment::query()->count());
    }

    public function test_source_recommendation_review_status_remains_separate_from_approval_status(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $recommendation = $owner->businessRecommendations()->create([
            'recommendation_type' => 'top_products', 'title' => 'Review pricing', 'description' => 'Review pricing.',
            'reasoning' => 'Saved data.', 'priority' => 'low', 'status' => 'pending', 'supporting_data' => [],
            'data_snapshot_at' => now(), 'finding_hash' => hash('sha256', 'approval-source'),
        ]);
        $response = $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($product, [
            'source_recommendation_id' => $recommendation->id,
        ]))->assertCreated();
        $id = $response->json('data.id');

        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$id.'/approve')->assertOk();
        $this->assertSame('pending', $recommendation->fresh()->status);
    }

    public function test_audit_failure_rolls_back_product_and_approval_status(): void
    {
        $owner = User::factory()->create();
        $product = $this->product($owner);
        $response = $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($product, [
            'action_type' => 'stock_adjustment', 'target_field' => 'stock', 'proposed_value' => 15,
        ]))->assertCreated();
        $id = $response->json('data.id');
        StockAdjustment::creating(static function (): void {
            throw new RuntimeException('Synthetic audit storage failure.');
        });

        $this->actingAsOwner($owner)->postJson('/api/approval-requests/'.$id.'/approve')->assertServerError();
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame('pending', ApprovalRequest::findOrFail($id)->status);
        $this->assertSame(0, StockAdjustment::query()->count());
    }

    public function test_approval_request_endpoints_require_authentication_and_support_filters(): void
    {
        $this->getJson('/api/approval-requests')->assertUnauthorized();
        $this->postJson('/api/approval-requests')->assertUnauthorized();
        $this->getJson('/api/approval-requests/1')->assertUnauthorized();
        $this->postJson('/api/approval-requests/1/approve')->assertUnauthorized();
        $this->postJson('/api/approval-requests/1/reject')->assertUnauthorized();

        $owner = User::factory()->create();
        $product = $this->product($owner);
        $request = $this->actingAsOwner($owner)->postJson('/api/approval-requests', $this->requestPayload($product))->assertCreated();
        $this->actingAsOwner($owner)->getJson('/api/approval-requests?status=pending&action_type=price_adjustment&per_page=1')
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $request->json('data.id'));
        $this->actingAsOwner($owner)->getJson('/api/approval-requests?status=reviewed')->assertUnprocessable();
        $this->actingAsOwner($owner)->getJson('/api/approval-requests?action_type=arbitrary')->assertUnprocessable();
    }
}
