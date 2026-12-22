<?php

namespace App\Services\Ai;

use App\Support\AiSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Image generation with Google's Nano Banana models through the Gemini API (generateContent). */
class NanoBananaImage implements ImageGenerator
{
    public const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public function provider(): string
    {
        return 'nano_banana';
    }

    public function model(): string
    {
        return AiSettings::get('ai_nano_banana_model') ?: 'gemini-3-pro-image-preview';
    }

    /** Check the key and model without generating anything. */
    public function test(): string
    {
        $response = $this->send(fn (PendingRequest $http) => $http->get(self::BASE_URL.$this->model()));

        return (string) ($response->json('displayName') ?: $this->model());
    }

    public function generate(string $prompt, string $aspect): string
    {
        $response = $this->send(fn (PendingRequest $http) => $http->timeout(150)->post(self::BASE_URL.$this->model().':generateContent', [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
                'imageConfig' => ['aspectRatio' => $aspect],
            ],
        ]));

        foreach ($response->json('candidates.0.content.parts') ?? [] as $part) {
            $data = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
            if ($data && ($bytes = base64_decode($data, true)) !== false) {
                return $bytes;
            }
        }

        if ($reason = $response->json('promptFeedback.blockReason') ?: $response->json('candidates.0.finishReason')) {
            throw new AiException('Nano Banana returned no image ('.$reason.'). Rephrase the prompt and try again.');
        }

        throw new AiException('Nano Banana returned no image. Try again or rephrase the prompt.');
    }

    private function send(callable $fn): Response
    {
        $key = AiSettings::secret('gemini_key');
        if (! $key) {
            throw new AiException('Add your Google Gemini API key (Nano Banana) in AI settings first.');
        }

        try {
            $response = $fn(Http::withHeaders(['x-goog-api-key' => $key])->acceptJson()->connectTimeout(10)->timeout(20));
        } catch (ConnectionException) {
            throw new AiException('Could not reach the Gemini API (generativelanguage.googleapis.com). Check the server\'s internet access.');
        }

        if ($response->successful()) {
            return $response;
        }

        $detail = Str::limit((string) $response->json('error.message'), 200);
        throw new AiException(match (true) {
            in_array($response->status(), [401, 403], true) => 'Google rejected the Gemini API key. Check it in AI settings.'.($detail ? " ($detail)" : ''),
            $response->status() === 404 => 'The model "'.$this->model().'" was not found. Check the Nano Banana model ID in AI settings.',
            $response->status() === 429 => 'Gemini quota or rate limit reached. Wait a minute, or check billing in Google AI Studio.',
            default => 'Gemini API error '.$response->status().($detail ? ": $detail" : '.'),
        });
    }
}
