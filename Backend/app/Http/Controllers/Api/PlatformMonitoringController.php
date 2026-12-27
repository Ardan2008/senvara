<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformMonitoringService;
use Illuminate\Http\JsonResponse;

class PlatformMonitoringController extends Controller
{
    public function statistics(
        PlatformMonitoringService $service,
    ): JsonResponse {
        return response()->json([
            'status' => 'success',
            'data' => $service->statistics(),
        ]);
    }
}
