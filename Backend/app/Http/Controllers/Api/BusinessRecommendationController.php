<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AI\BusinessRecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;

class BusinessRecommendationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = Validator::make($request->query(), [
            'status' => ['sometimes', 'in:pending,reviewed,dismissed'],
            'priority' => ['sometimes', 'in:low,medium,high'],
            'type' => ['sometimes', 'in:low_stock,top_products,sales_performance,profit_review,expense_management,promotion_opportunity'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ])->validate();

        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        $query = $owner->businessRecommendations()->latest('created_at')->latest('id');
        foreach (['status', 'priority'] as $filter) {
            if (isset($validated[$filter])) {
                $query->where($filter, $validated[$filter]);
            }
        }
        if (isset($validated['type'])) {
            $query->where('recommendation_type', $validated['type']);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Business recommendations retrieved successfully.',
            'data' => $query->paginate($validated['per_page'] ?? 20),
        ]);
    }

    public function show(Request $request, int $recommendation): JsonResponse
    {
        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        $record = $owner->businessRecommendations()->findOrFail($recommendation);

        return response()->json([
            'status' => 'success',
            'message' => 'Business recommendation retrieved successfully.',
            'data' => $record,
        ]);
    }

    public function generate(Request $request, BusinessRecommendationService $recommendations): JsonResponse
    {
        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        $created = $recommendations->generateCurrent($owner);

        return response()->json([
            'status' => 'success',
            'message' => $created->isEmpty()
                ? 'No new recommendations were found. Existing findings are unchanged or business data is insufficient.'
                : 'Business recommendations generated successfully.',
            'data' => ['created_count' => $created->count()],
        ]);
    }

    public function review(Request $request, int $recommendation): JsonResponse
    {
        return $this->transition($request, $recommendation, 'reviewed');
    }

    public function dismiss(Request $request, int $recommendation): JsonResponse
    {
        return $this->transition($request, $recommendation, 'dismissed');
    }

    private function transition(Request $request, int $id, string $status): JsonResponse
    {
        /** @var User $owner */
        $owner = JWTAuth::parseToken()->authenticate();
        $record = $owner->businessRecommendations()->findOrFail($id);
        if ($record->status !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Only pending recommendations can be updated.',
            ], 409);
        }

        $timestampField = $status === 'reviewed' ? 'reviewed_at' : 'dismissed_at';
        $updated = $owner->businessRecommendations()
            ->whereKey($id)
            ->where('status', 'pending')
            ->update(['status' => $status, $timestampField => Carbon::now('Asia/Jakarta'), 'updated_at' => now()]);

        if ($updated !== 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'This recommendation has already been updated.',
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => $status === 'reviewed' ? 'Recommendation marked as reviewed.' : 'Recommendation dismissed.',
            'data' => $owner->businessRecommendations()->findOrFail($id),
        ]);
    }
}
