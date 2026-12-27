<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Platform\PlatformBusinessAccountQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlatformBusinessAccountController extends Controller
{
    public function index(
        Request $request,
        PlatformBusinessAccountQueryService $service
    ): JsonResponse {
        return response()->json([
            'status' => 'success',
            'data' => $service->paginate(
                $request->only([
                    'search',
                    'status',
                    'page',
                    'per_page',
                ])
            ),
        ]);
    }

    public function show(
        int $id,
        PlatformBusinessAccountQueryService $service
    ): JsonResponse {
        $account = $service->findDetails($id);

        if (! $account) {
            return response()->json([
                'status' => 'error',
                'message' => 'Business account not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $account,
        ]);
    }

    public function updateStatus(
        Request $request,
        int $id,
        PlatformBusinessAccountQueryService $service
    ): JsonResponse {
        $validator = Validator::make($request->all(), [
            'status' => [
                'required',
                'string',
                'in:'.User::STATUS_ACTIVE.','.User::STATUS_INACTIVE,
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $status = $validator->validated()['status'];

        $account = $service->updateStatus($id, $status);

        if (! $account) {
            return response()->json([
                'status' => 'error',
                'message' => 'Business account not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => $status === User::STATUS_ACTIVE
                ? 'Business account activated successfully.'
                : 'Business account deactivated successfully.',
            'data' => $account,
        ]);
    }
}
