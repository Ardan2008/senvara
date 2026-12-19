<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiService
{
    public function generateContent(
        string $prompt,
        bool $jsonMode = false
    ): string {
        $apiKey = config('services.gemini.api_key');
        $model = config('services.gemini.model');

        if (empty($apiKey)) {
            throw new RuntimeException(
                'Gemini API key is not configured.'
            );
        }

        if (empty($model)) {
            throw new RuntimeException(
                'Gemini model is not configured.'
            );
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $generationConfig = [
            'temperature' => $jsonMode ? 0.1 : 0.7,
            'maxOutputTokens' => 1024,
        ];

        if ($jsonMode) {
            $generationConfig['responseMimeType'] = 'application/json';
        }

        $response = Http::acceptJson()
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
            ->timeout(30)
            ->post($url, [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt],
                        ],
                    ],
                ],
                'generationConfig' => $generationConfig,
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                'Gemini API request failed: ' .
                $response->json('error.message', 'Unknown API error.')
            );
        }

        $text = $response->json('candidates.0.content.parts.0.text');

        if (!is_string($text) || trim($text) === '') {
            throw new RuntimeException(
                'Gemini API returned an empty response.'
            );
        }

        return trim($text);
    }
}
