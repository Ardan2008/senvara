<?php

namespace App\Services\AI;

use App\Models\AIRequestLog;
use Illuminate\Support\Facades\Log;
use Throwable;

class AIRequestLoggingService
{
    public function record(
        string $requestId,
        ?int $userId,
        string $operation,
        string $outcome,
        int $httpStatus,
        float $durationMs,
        ?string $failureCategory = null,
        ?int $providerHttpStatus = null,
        bool $retryable = false,
        int $retryCount = 0
    ): void {
        try {
            AIRequestLog::create([
                'request_id' => $requestId,
                'user_id' => $userId,
                'operation' => $operation,
                'outcome' => $outcome,
                'http_status' => $httpStatus,
                'duration_ms' => max(0, (int) round($durationMs)),
                'failure_category' => $failureCategory,
                'provider_http_status' => $providerHttpStatus,
                'retryable' => $retryable,
                'retry_count' => max(0, $retryCount),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Failed to persist AI request metrics.', [
                'request_id' => $requestId,
                'exception' => $exception::class,
            ]);
        }
    }
}
