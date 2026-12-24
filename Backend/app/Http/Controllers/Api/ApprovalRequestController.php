<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ApprovalRequestConflict;
use App\Services\ApprovalRequestService;
use App\Support\Money;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tymon\JWTAuth\Facades\JWTAuth;

class ApprovalRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = Validator::make($request->query(), [
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'action_type' => ['sometimes', 'in:price_adjustment,stock_adjustment'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ])->validate();

        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        $query = $owner->approvalRequests()->with('product:id,name,sku')->latest('created_at')->latest('id');
        foreach (['status', 'action_type'] as $filter) {
            if (isset($validated[$filter])) {
                $query->where($filter, $validated[$filter]);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Approval requests retrieved successfully.',
            'data' => $query->paginate($validated['per_page'] ?? 20),
        ]);
    }

    public function store(Request $request, ApprovalRequestService $approvals): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'product_id' => ['required', 'integer', 'min:1'],
            'action_type' => ['required', 'in:price_adjustment,stock_adjustment'],
            'target_field' => ['required', 'string', 'max:32'],
            'proposed_value' => ['required'],
            'reason' => ['required', 'string', 'min:1', 'max:2000'],
            'source_recommendation_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $attributes = $validator->validated();
        $valueRules = $attributes['action_type'] === 'stock_adjustment'
            ? ['required', 'integer', 'min:0', 'max:4294967295']
            : [
                'required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_float($value) && (! is_finite($value) || abs($value) >= Money::MAX_SAFE_FLOAT)) {
                        $fail('Large monetary values must be provided as a string to preserve precision.');
                    }
                },
            ];
        $valueValidator = Validator::make(['proposed_value' => $attributes['proposed_value']], [
            'proposed_value' => $valueRules,
        ]);
        if ($valueValidator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $valueValidator->errors(),
            ], 422);
        }

        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        try {
            $record = $approvals->create($owner, $attributes)->load('product:id,name,sku');
        } catch (ApprovalRequestConflict $exception) {
            return response()->json(['status' => 'error', 'message' => $exception->getMessage()], 409);
        } catch (ValidationException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $exception->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json(['status' => 'error', 'message' => 'The selected product or source recommendation was not found.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Approval request created successfully.',
            'data' => $record,
        ], 201);
    }

    public function show(int $approvalRequest): JsonResponse
    {
        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        $record = $owner->approvalRequests()->with('product:id,name,sku')->findOrFail($approvalRequest);

        return response()->json([
            'status' => 'success',
            'message' => 'Approval request retrieved successfully.',
            'data' => $record,
        ]);
    }

    public function approve(int $approvalRequest, ApprovalRequestService $approvals): JsonResponse
    {
        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        try {
            $record = $approvals->approve($owner, $approvalRequest);
        } catch (ApprovalRequestConflict $exception) {
            return response()->json(['status' => 'error', 'message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Approval request approved and the proposed action was applied.',
            'data' => $record,
        ]);
    }

    public function reject(Request $request, int $approvalRequest, ApprovalRequestService $approvals): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'decision_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        try {
            $record = $approvals->reject($owner, $approvalRequest, $validator->validated()['decision_note'] ?? null);
        } catch (ApprovalRequestConflict $exception) {
            return response()->json(['status' => 'error', 'message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Approval request rejected. No product data was changed.',
            'data' => $record,
        ]);
    }
}
