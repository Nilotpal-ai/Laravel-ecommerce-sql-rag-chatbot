<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiChatService
{
    protected string $apiKey;
    protected string $model;
    protected string $baseUrl;
    protected int $timeout;

    public function __construct()
    {
        $this->apiKey  = (string) config('services.gemini.api_key');
        $this->model   = (string) config('services.gemini.model', 'gemini-3-flash-preview');
        $this->baseUrl = rtrim((string) config('services.gemini.base_url'), '/');
        $this->timeout = (int) config('services.gemini.timeout', 20);
    }

    /**
     * Send conversation history + system context to Gemini and return the reply text.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     */
    public function generateReply(array $history, string $systemInstruction): string
    {
        if (empty($this->apiKey)) {
            throw new RuntimeException('GEMINI_API_KEY is not configured in .env.');
        }

        // Gemini expects role 'user' or 'model' (not 'assistant')
        $contents = array_map(function (array $message) {
            return [
                'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [
                    ['text' => $message['content']],
                ],
            ];
        }, $history);

        $endpoint = "{$this->baseUrl}/models/{$this->model}:generateContent?key={$this->apiKey}";

        $response = Http::timeout($this->timeout)
            ->withoutVerifying()
            ->retry(2, 300)
            ->acceptJson()
            ->post($endpoint, [
                'system_instruction' => [
                    'parts' => [
                        ['text' => $systemInstruction],
                    ],
                ],
                'contents' => $contents,
                'generationConfig' => [
                    'temperature' => 0.4,
                    'maxOutputTokens' => 500,
                ],
            ]);

        if ($response->failed()) {
            Log::error('Gemini API error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Unable to get a response from the assistant right now.');
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');

        if (!is_string($text) || trim($text) === '') {
            Log::warning('Gemini API returned empty text', ['body' => $response->json()]);
            throw new RuntimeException('The assistant returned an empty response.');
        }

        return trim($text);
    }
}
