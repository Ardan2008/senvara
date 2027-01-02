<?php

namespace App\Services\AI;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeminiService
{
    public const MAX_PROMPT_BYTES = 262144;

    public const CONNECT_TIMEOUT_SECONDS = 5;

    public const REQUEST_TIMEOUT_SECONDS = 30;

    private const MAX_RESPONSE_BYTES = 262144;


    public function generateContent(
        string $prompt,
        bool $jsonMode = false,
        ?int $deadlineAtNanoseconds = null
    ): string {
        try {
            return $this->generateWithGemini(
                $prompt,
                $jsonMode,
                $deadlineAtNanoseconds
            );
        } catch (GeminiRequestException $exception) {
            if (
                app()->environment('testing') ||
                ! config('services.groq.fallback_enabled') ||
                ! $this->shouldUseGroqFallback($exception)
            ) {
                throw $exception;
            }

            if (empty(config('services.groq.api_key'))) {
                throw $exception;
            }

            Log::warning('Gemini failed. Trying Groq fallback.', [
                'failure_category' => $exception->failureCategory,
                'provider_http_status' => $exception->providerHttpStatus,
            ]);

            try {
                $answer = app(GroqService::class)->generateContent(
                    $prompt,
                    $jsonMode,
                    $deadlineAtNanoseconds
                );

                Log::info('Groq fallback succeeded.');

                return $answer;
            } catch (Throwable $fallbackException) {
                Log::error('Both Gemini and Groq requests failed.', [
                    'gemini_failure_category' => $exception->failureCategory,
                    'groq_failure_category' => $fallbackException instanceof GeminiRequestException
                        ? $fallbackException->failureCategory
                        : 'unexpected_error',
                ]);

                throw $exception;
            }
        }
    }

    private function shouldUseGroqFallback(
        GeminiRequestException $exception
    ): bool {
        if ($exception->failureCategory === 'provider_http_error') {
            return in_array(
                $exception->providerHttpStatus,
                [408, 429, 500, 502, 503, 504],
                true
            );
        }

        return in_array(
            $exception->failureCategory,
            [
                'connection_failure',
                'connection_timeout',
                'response_timeout',
                'invalid_provider_response',
            ],
            true
        );
    }
    private function generateWithGemini(
        string $prompt,
        bool $jsonMode = false,
        ?int $deadlineAtNanoseconds = null
    ): string {
        if (strlen($prompt) > self::MAX_PROMPT_BYTES) {
            throw new GeminiRequestException('Gemini prompt is too large.', 'prompt_too_large');
        }

        $apiKey = config('services.gemini.api_key');
        $model = config('services.gemini.model');

        if (empty($apiKey)) {
            throw new GeminiRequestException('Gemini API key is not configured.', 'configuration_error');
        }

        if (empty($model)) {
            throw new GeminiRequestException('Gemini model is not configured.', 'configuration_error');
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $generationConfig = [
            'temperature' => $jsonMode ? 0.1 : 0.7,
            'maxOutputTokens' => 1024,
        ];

        if ($jsonMode) {
            $generationConfig['responseMimeType'] = 'application/json';
        }

        $response = $this->sendRequest($url, $apiKey, [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt],
                    ],
                ],
            ],
            'generationConfig' => $generationConfig,
        ], $deadlineAtNanoseconds);

        $stream = $response->getBody();

        try {
            if ($response->failed()) {
                // Provider messages can contain request details. Keep them out of exceptions/logs.
                throw new GeminiRequestException(
                    'Gemini API request failed.',
                    'provider_http_error',
                    $response->status()
                );
            }

            $contentLength = $response->header('Content-Length');

            if (
                is_string($contentLength) &&
                ctype_digit($contentLength) &&
                (int) $contentLength > self::MAX_RESPONSE_BYTES
            ) {
                throw new GeminiRequestException('Gemini API response is too large.', 'response_too_large');
            }

            $rawBody = '';

            while (! $stream->eof()) {
                $remaining = self::MAX_RESPONSE_BYTES - strlen($rawBody);
                $chunk = $stream->read(min(8192, $remaining + 1));

                if ($chunk === '') {
                    break;
                }

                $rawBody .= $chunk;

                if (strlen($rawBody) > self::MAX_RESPONSE_BYTES) {
                    throw new GeminiRequestException('Gemini API response is too large.', 'response_too_large');
                }
            }

            if (
                is_string($contentLength) &&
                ctype_digit($contentLength) &&
                strlen($rawBody) !== (int) $contentLength
            ) {
                throw new GeminiRequestException('Gemini API returned an invalid response.', 'invalid_provider_response');
            }

            $decoded = json_decode($rawBody, true);
            $text = data_get($decoded, 'candidates.0.content.parts.0.text');

            if (! is_string($text) || trim($text) === '' || mb_strlen($text) > 12000) {
                throw new GeminiRequestException('Gemini API returned an invalid response.', 'invalid_provider_response');
            }

            return trim($text);
        } catch (GeminiRequestException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $details = $this->transportFailureDetails($exception);

            if ($details !== null) {
                throw new GeminiRequestException(
                    'Gemini API request failed.',
                    $details['category'],
                    null,
                    $details['exception_class'],
                    $details['code'],
                    $details['errno'],
                    false,
                    0,
                    $exception
                );
            }

            throw new GeminiRequestException(
                'Gemini API returned an invalid response.',
                'invalid_provider_response',
                null,
                null,
                null,
                null,
                false,
                0,
                $exception
            );
        } finally {
            $stream->close();
        }
    }

    private function sendRequest(
        string $url,
        string $apiKey,
        array $payload,
        ?int $deadlineAtNanoseconds
    ): Response {
        $maxAttempts = 2;

        $backoffMicroseconds = [
            500_000,
        ];

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $remainingSeconds = $deadlineAtNanoseconds === null
                ? self::REQUEST_TIMEOUT_SECONDS
                : ($deadlineAtNanoseconds - hrtime(true)) / 1_000_000_000;

            if ($remainingSeconds <= 0.1) {
                throw new GeminiRequestException(
                    'Gemini request budget is exhausted.',
                    'request_budget_exhausted',
                    null,
                    null,
                    null,
                    null,
                    false,
                    $attempt
                );
            }

            $requestTimeout = min(
                self::REQUEST_TIMEOUT_SECONDS,
                $remainingSeconds
            );

            try {
                $response = Http::acceptJson()
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->connectTimeout(min(self::CONNECT_TIMEOUT_SECONDS, $requestTimeout))
                    ->timeout($requestTimeout)
                    ->withOptions(['stream' => true])
                    ->post($url, $payload);

                return $response;
            } catch (ConnectionException $exception) {
                $details = $this->transportFailureDetails($exception);
                $retryable = $details['retryable'] ?? false;

                if ($attempt < $maxAttempts - 1 && $retryable) {
                    $delay = $backoffMicroseconds[$attempt];

                    if ($deadlineAtNanoseconds !== null) {
                        $remainingSeconds = (
                            $deadlineAtNanoseconds - hrtime(true)
                        ) / 1_000_000_000;

                        if ($remainingSeconds <= ($delay / 1_000_000) + 0.1) {
                            throw new GeminiRequestException(
                                'Gemini API request failed.',
                                $details['category'] ?? 'connection_failure',
                                null,
                                $details['exception_class'] ?? $exception::class,
                                $details['code'] ?? null,
                                $details['errno'] ?? null,
                                true,
                                $attempt,
                                $exception
                            );
                        }
                    }

                    usleep($delay);
                    continue;
                }

                throw new GeminiRequestException(
                    'Gemini API request failed.',
                    $details['category'] ?? 'connection_failure',
                    null,
                    $details['exception_class'] ?? $exception::class,
                    $details['code'] ?? (
                        is_int($exception->getCode())
                        ? $exception->getCode()
                        : null
                    ),
                    $details['errno'] ?? null,
                    $retryable,
                    $attempt,
                    $exception
                );
            }
        }

        throw new GeminiRequestException(
            'Gemini API request failed.',
            'connection_failure'
        );
    }

    /** @return array{category:string,exception_class:string,code:?int,errno:?int,retryable:bool}|null */
    private function transportFailureDetails(Throwable $exception): ?array
    {
        $transportException = $exception;
        $errno = null;

        while ($transportException !== null) {
            if (method_exists($transportException, 'getHandlerContext')) {
                $handlerContext = $transportException->getHandlerContext();
                $candidateErrno = $handlerContext['errno'] ?? null;
                if (is_int($candidateErrno)) {
                    $errno = $candidateErrno;
                }
            }

            if ($errno === null && preg_match('/cURL error\s+(\d+)/i', $transportException->getMessage(), $matches) === 1) {
                $errno = (int) $matches[1];
            }

            if ($transportException->getPrevious() === null) {
                break;
            }
            $transportException = $transportException->getPrevious();
        }

        $message = strtolower($exception->getMessage());
        $isTransportException = $exception instanceof ConnectionException
            || is_a($exception, TransferException::class)
            || $errno !== null
            || str_contains($message, 'connection reset');

        if (! $isTransportException) {
            return null;
        }

        $connectPhase = str_contains($message, 'failed to connect')
            || str_contains($message, 'connection timed out')
            || str_contains($message, 'connect timed out');
        $category = in_array($errno, [6, 7], true)
            ? 'connection_failure'
            : ($errno === 28
                ? ($connectPhase ? 'connection_timeout' : 'response_timeout')
                : ($connectPhase ? 'connection_timeout' : 'connection_failure'));
        $retryable = in_array($errno, [6, 7], true) || ($errno === 28 && $connectPhase);
        $code = is_int($transportException->getCode()) ? $transportException->getCode() : null;

        return [
            'category' => $category,
            'exception_class' => $transportException::class,
            'code' => $code,
            'errno' => $errno,
            'retryable' => $retryable,
        ];
    }
}
