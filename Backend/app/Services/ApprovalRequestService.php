<?php

namespace App\Services;

use App\Models\AIMessage;
use App\Models\ApprovalRequest;
use App\Models\BusinessRecommendation;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalRequestService
{
    public function create(User $owner, array $attributes): ApprovalRequest
    {
        return DB::transaction(function () use ($owner, $attributes): ApprovalRequest {
            $sourceMessageId = $attributes['source_message_id'] ?? null;
            if ($sourceMessageId !== null) {
                $sourceMessage = AIMessage::query()
                    ->whereKey($sourceMessageId)
                    ->where('role', 'owner')
                    ->whereHas('conversation', fn ($query) => $query->where('user_id', $owner->id))
                    ->lockForUpdate()
                    ->firstOrFail();
                $existing = $owner->approvalRequests()->where('source_message_id', $sourceMessage->id)->first();
                if ($existing !== null) {
                    return $existing;
                }
                if (isset($attributes['source_conversation_id']) && (int) $attributes['source_conversation_id'] !== (int) $sourceMessage->conversation_id) {
                    throw new ModelNotFoundException;
                }
                $attributes['source_conversation_id'] = $sourceMessage->conversation_id;
            }

            $product = $owner->products()
                ->whereKey($attributes['product_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $field = $this->targetField($attributes['action_type'], $attributes['target_field']);
            $proposedValue = $this->normalizeValue($attributes['action_type'], $attributes['proposed_value']);
            $currentValue = $this->currentValue($product, $field);

            if ($this->valuesEqual($attributes['action_type'], $currentValue, $proposedValue)) {
                throw ValidationException::withMessages([
                    'proposed_value' => ['The proposed value must differ from the current product value.'],
                ]);
            }

            $duplicate = $owner->approvalRequests()
                ->where('product_id', $product->id)
                ->where('target_field', $field)
                ->where('status', 'pending')
                ->where('proposed_value', $proposedValue)
                ->exists();
            if ($duplicate) {
                throw new ApprovalRequestConflict('A matching pending approval request already exists.');
            }

            $sourceRecommendationId = $attributes['source_recommendation_id'] ?? null;
            if ($sourceRecommendationId !== null) {
                BusinessRecommendation::query()
                    ->where('user_id', $owner->id)
                    ->whereKey($sourceRecommendationId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            return $owner->approvalRequests()->create([
                'product_id' => $product->id,
                'source_recommendation_id' => $sourceRecommendationId,
                'source_conversation_id' => $attributes['source_conversation_id'] ?? null,
                'source_message_id' => $sourceMessageId,
                'product_name' => $product->name,
                'action_type' => $attributes['action_type'],
                'target_field' => $field,
                'current_value' => $currentValue,
                'proposed_value' => $proposedValue,
                'reason' => trim($attributes['reason']),
                'status' => 'pending',
            ]);
        });
    }

    /** @return array{status:string,reason?:string,candidates?:list<string>,request?:ApprovalRequest} */
    public function createFromAIProposal(User $owner, array $arguments, int $sourceMessageId): array
    {
        $sourceMessage = AIMessage::query()
            ->whereKey($sourceMessageId)
            ->where('role', 'owner')
            ->whereHas('conversation', fn ($query) => $query->where('user_id', $owner->id))
            ->firstOrFail();

        $existing = $owner->approvalRequests()->where('source_message_id', $sourceMessage->id)->first();
        if ($existing !== null) {
            return ['status' => 'existing', 'request' => $existing->load('product:id,name,sku')];
        }

        $name = trim($arguments['product_name']);
        $matches = $owner->products()
            ->where(fn ($query) => $query->where('name', $name)->orWhere('sku', $name))
            ->limit(2)
            ->get(['id', 'name', 'sku']);

        if ($matches->isEmpty()) {
            return ['status' => 'clarification_required', 'reason' => 'product_not_found'];
        }
        if ($matches->count() > 1) {
            return [
                'status' => 'clarification_required',
                'reason' => 'product_ambiguous',
                'candidates' => $matches->map(fn ($product) => $product->name.' ('.$product->sku.')')->all(),
            ];
        }

        $actionType = $arguments['action_type'];
        $targetField = match ($actionType) {
            'price_adjustment' => 'selling_price',
            'stock_adjustment' => 'stock',
            default => throw ValidationException::withMessages([
                'action_type' => ['Only selling price and stock adjustment proposals are supported.'],
            ]),
        };

        if (isset($arguments['source_recommendation_id'])) {
            $recommendationExists = $owner->businessRecommendations()
                ->whereKey($arguments['source_recommendation_id'])
                ->exists();
            if (! $recommendationExists) {
                return ['status' => 'clarification_required', 'reason' => 'recommendation_not_found'];
            }
        }

        try {
            $request = $this->create($owner, [
                'product_id' => $matches->first()->id,
                'action_type' => $actionType,
                'target_field' => $targetField,
                'proposed_value' => $arguments['proposed_value'],
                'reason' => $arguments['reason'],
                'source_recommendation_id' => $arguments['source_recommendation_id'] ?? null,
                'source_conversation_id' => $sourceMessage->conversation_id,
                'source_message_id' => $sourceMessage->id,
            ]);
        } catch (ApprovalRequestConflict $exception) {
            $duplicate = $owner->approvalRequests()
                ->where('product_id', $matches->first()->id)
                ->where('target_field', $targetField)
                ->where('status', 'pending')
                ->get()
                ->first(fn (ApprovalRequest $candidate) => $this->valuesEqual(
                    $actionType,
                    (string) $candidate->proposed_value,
                    (string) $arguments['proposed_value']
                ));
            if ($duplicate === null) {
                throw $exception;
            }
            $request = $duplicate;
        }

        return [
            'status' => $request->source_message_id === $sourceMessage->id ? 'created' : 'existing',
            'request' => $request->load('product:id,name,sku'),
        ];
    }

    public function approve(User $owner, int $id): ApprovalRequest
    {
        return DB::transaction(function () use ($owner, $id): ApprovalRequest {
            $request = $owner->approvalRequests()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'pending') {
                throw new ApprovalRequestConflict('Only pending approval requests can be approved.');
            }

            $product = $request->product_id === null
                ? null
                : $owner->products()->whereKey($request->product_id)->lockForUpdate()->first();
            if ($product === null) {
                throw new ApprovalRequestConflict('The target product is no longer available to this owner.');
            }

            $field = $this->targetField($request->action_type, $request->target_field);
            $currentValue = $this->currentValue($product, $field);
            if (! $this->valuesEqual($request->action_type, $currentValue, (string) $request->current_value)) {
                throw new ApprovalRequestConflict('The product value changed after this request was created. Reject this request and create a new one.');
            }

            $proposedValue = $this->normalizeValue($request->action_type, (string) $request->proposed_value);
            if ($this->valuesEqual($request->action_type, $currentValue, $proposedValue)) {
                throw new ApprovalRequestConflict('The proposed value no longer changes the product.');
            }

            $product->forceFill([$field => $request->action_type === 'stock_adjustment' ? (int) $proposedValue : $proposedValue])->save();

            if ($request->action_type === 'stock_adjustment') {
                $owner->stockAdjustments()->create([
                    'product_id' => $product->id,
                    'approval_request_id' => $request->id,
                    'product_name' => $product->name,
                    'previous_stock' => (int) $currentValue,
                    'new_stock' => (int) $proposedValue,
                    'reason' => $request->reason,
                ]);
            }

            $request->forceFill([
                'status' => 'approved',
                'approved_at' => Carbon::now('Asia/Jakarta'),
            ])->save();

            return $request->fresh()->load('product:id,name,sku');
        });
    }

    public function reject(User $owner, int $id, ?string $decisionNote = null): ApprovalRequest
    {
        return DB::transaction(function () use ($owner, $id, $decisionNote): ApprovalRequest {
            $request = $owner->approvalRequests()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'pending') {
                throw new ApprovalRequestConflict('Only pending approval requests can be rejected.');
            }

            $request->forceFill([
                'status' => 'rejected',
                'rejected_at' => Carbon::now('Asia/Jakarta'),
                'decision_note' => $decisionNote === null ? null : trim($decisionNote),
            ])->save();

            return $request->fresh()->load('product:id,name,sku');
        });
    }

    private function targetField(string $actionType, string $field): string
    {
        if ($actionType === 'price_adjustment' && in_array($field, ['selling_price', 'cost_price'], true)) {
            return $field;
        }
        if ($actionType === 'stock_adjustment' && $field === 'stock') {
            return 'stock';
        }

        throw ValidationException::withMessages([
            'target_field' => ['The target field does not match the selected action type.'],
        ]);
    }

    private function normalizeValue(string $actionType, mixed $value): string
    {
        if ($actionType === 'stock_adjustment') {
            if (
                (! is_int($value) && (! is_string($value) || ! preg_match('/^(?:0|[1-9]\d*)(?:\.00)?$/', $value))) ||
                (int) $value < 0 ||
                (int) $value > 4294967295
            ) {
                throw ValidationException::withMessages([
                    'proposed_value' => ['Stock must be a whole number from 0 to 4294967295.'],
                ]);
            }

            return number_format((int) $value, 2, '.', '');
        }

        try {
            $cents = Money::toCents(is_float($value) ? (string) $value : $value);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([
                'proposed_value' => ['Price must be a non-negative amount with no more than two decimal places.'],
            ]);
        }
        if (Money::exceedsMaximum($cents)) {
            throw ValidationException::withMessages([
                'proposed_value' => ['Price exceeds the supported maximum.'],
            ]);
        }

        return Money::fromCents($cents);
    }

    private function currentValue(Product $product, string $field): string
    {
        return $field === 'stock'
            ? number_format($product->stock, 2, '.', '')
            : Money::fromCents(Money::toSignedCents($product->{$field}));
    }

    private function valuesEqual(string $actionType, string $left, string $right): bool
    {
        if ($actionType === 'stock_adjustment') {
            return (int) $left === (int) $right;
        }

        return Money::toSignedCents($left)->isEqualTo(Money::toSignedCents($right));
    }
}
