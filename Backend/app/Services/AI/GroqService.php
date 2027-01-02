<?php

namespace App\Services\AI;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class GroqService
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
        if (strlen($prompt) > self::MAX_PROMPT_BYTES) {
            throw new GeminiRequestException(
                'Groq prompt is too large.',
                'prompt_too_large'
            );
        }

        $apiKey = config('services.groq.api_key');
        $model = config('services.groq.model');

        if (empty($apiKey)) {
            throw new GeminiRequestException(
                'Groq API key is not configured.',
                'configuration_error'
            );
        }

        if (empty($model)) {
            throw new GeminiRequestException(
                'Groq model is not configured.',
                'configuration_error'
            );
        }

        $payload = [
            'model' => $model,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $prompt,
                ],
            ],
            'temperature' => $jsonMode ? 0.1 : 0.7,
            'max_tokens' => 1024,
        ];

        if ($jsonMode) {
            $payload['response_format'] = [
                'type' => 'json_object',
            ];
        }

        $response = $this->sendRequest(
            'https://api.groq.com/openai/v1/chat/completions',
            $apiKey,
            $payload,
            $deadlineAtNanoseconds
        );

        $stream = $response->getBody();

        try {
            if ($response->failed()) {
                throw new GeminiRequestException(
                    'Groq API request failed.',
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
                throw new GeminiRequestException(
                    'Groq API response is too large.',
                    'response_too_large'
                );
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
                    throw new GeminiRequestException(
                        'Groq API response is too large.',
                        'response_too_large'
                    );
                }
            }

            if (
                is_string($contentLength) &&
                ctype_digit($contentLength) &&
                strlen($rawBody) !== (int) $contentLength
            ) {
                throw new GeminiRequestException(
                    'Groq API returned an invalid response.',
                    'invalid_provider_response'
                );
            }

            $decoded = json_decode($rawBody, true);
            $text = data_get($decoded, 'choices.0.message.content');

            if (
                ! is_string($text) ||
                trim($text) === '' ||
                mb_strlen($text) > 12000
            ) {
                throw new GeminiRequestException(
                    'Groq API returned an invalid response.',
                    'invalid_provider_response'
                );
            }

            return trim($text);
        } catch (GeminiRequestException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $details = $this->transportFailureDetails($exception);

            if ($details !== null) {
                throw new GeminiRequestException(
                    'Groq API request failed.',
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
                'Groq API returned an invalid response.',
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
                    'Groq request budget is exhausted.',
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
                return Http::acceptJson()
                    ->withToken($apiKey)
                    ->connectTimeout(
                        min(self::CONNECT_TIMEOUT_SECONDS, $requestTimeout)
                    )
                    ->timeout($requestTimeout)
                    ->withOptions(['stream' => true])
                    ->post($url, $payload);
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
                                'Groq API request failed.',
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
                    'Groq API request failed.',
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
            'Groq API request failed.',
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

            if (
                $errno === null &&
                preg_match(
                    '/cURL error\s+(\d+)/i',
                    $transportException->getMessage(),
                    $matches
                ) === 1
            ) {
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

        $retryable = in_array($errno, [6, 7], true)
            || ($errno === 28 && $connectPhase);

        $code = is_int($transportException->getCode())
            ? $transportException->getCode()
            : null;

        return [
            'category' => $category,
            'exception_class' => $transportException::class,
            'code' => $code,
            'errno' => $errno,
            'retryable' => $retryable,
        ];
    }
}