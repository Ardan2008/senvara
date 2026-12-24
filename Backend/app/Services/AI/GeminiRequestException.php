<?php

namespace App\Services\AI;

use RuntimeException;
use Throwable;

class GeminiRequestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $failureCategory,
        public readonly ?int $providerHttpStatus = null,
        public readonly ?string $transportExceptionClass = null,
        public readonly ?int $transportCode = null,
        public readonly ?int $transportErrno = null,
        public readonly bool $retryable = false,
        public readonly int $retryCount = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}
