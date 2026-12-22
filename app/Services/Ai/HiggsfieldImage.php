<?php

namespace App\Services\Ai;

use App\Support\AiSettings;
use App\Support\SafeHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Image generation with the Higgsfield platform API (api.higgsfield.ai).
 *
 * A request is queued with POST /{model path}, then its status URL is polled until it is
 * completed and the image is downloaded. Auth is "Authorization: Key {api_key}:{api_secret}".
 */
class HiggsfieldImage implements ImageGenerator
{
    public const BASE_URL = 'https://api.higgsfield.ai';

    /** Seconds between status checks, and how long to wait in total (tests lower these). */
    public float $pollDelay = 2.0;

    public int $maxWait = 150;

    public function provider(): string
    {
        return 'higgsfield';
    }

    public function model(): string
    {
        return trim(AiSettings::get('ai_higgsfield_model'), '/') ?: 'bytedance/seedream/v4/text-to-image';
    }

    public function generate(string $prompt, string $aspect): string
    {
        $extra = json_decode(AiSettings::get('ai_higgsfield_arguments') ?: '{}', true);
        $arguments = array_merge(is_array($extra) ? $extra : [], ['prompt' => $prompt, 'aspect_ratio' => $aspect]);

        $queued = $this->send(fn (PendingRequest $http) => $http->post(self::BASE_URL.'/'.$this->model(), $arguments));
        $statusUrl = (string) ($queued->json('status_url') ?: self::BASE_URL.'/requests/'.$queued->json('request_id').'/status');
        $this->assertOwnUrl($statusUrl); // our key is only ever sent to api.higgsfield.ai

        $deadline = microtime(true) + $this->maxWait;
        do {
            usleep((int) ($this->pollDelay * 1_000_000));
            $status = $this->send(fn (PendingRequest $http) => $http->get($statusUrl));

            switch ($status->json('status')) {
                case 'completed':
                    $url = $status->json('images.0.url') ?? $status->json('image.url');
                    if (! $url) {
                        throw new AiException('Higgsfield finished but returned no image.');
                    }

                    return $this->download($url);
                case 'nsfw':
                    throw new AiException('Higgsfield blocked the result as unsafe content. Change the prompt and try again.');
                case 'failed':
                case 'canceled':
                    throw new AiException('Higgsfield could not generate the image ('.$status->json('status').'). Try again or change the prompt.');
            }
        } while (microtime(true) < $deadline);

        throw new AiException('Higgsfield is still working on the image. Try again in a minute.');
    }

    protected function download(string $url): string
    {
        try {
            $file = SafeHttp::get($url, 20 * 1024 * 1024);
        } catch (Throwable $e) {
            throw new AiException('The generated image could not be downloaded: '.Str::limit($e->getMessage(), 150));
        }

        return $file['body'];
    }

    private function assertOwnUrl(string $url): void
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== parse_url(self::BASE_URL, PHP_URL_HOST)) {
            throw new AiException('Higgsfield returned an unexpected status address.');
        }
    }

    private function send(callable $fn): Response
    {
        $key = AiSettings::secret('higgsfield_key');
        $secret = AiSettings::secret('higgsfield_secret');
        if (! $key || ! $secret) {
            throw new AiException('Add your Higgsfield API key and secret in AI settings first.');
        }

        try {
            $response = $fn(Http::withHeaders(['Authorization' => 'Key '.$key.':'.$secret])
                ->acceptJson()->connectTimeout(10)->timeout(60));
        } catch (ConnectionException) {
            throw new AiException('Could not reach the Higgsfield API (api.higgsfield.ai). Check the server\'s internet access.');
        }

        if ($response->successful()) {
            return $response;
        }

        $detail = $response->json('detail') ?? $response->json('message') ?? '';
        $detail = Str::limit(is_string($detail) ? $detail : (string) json_encode($detail, JSON_UNESCAPED_UNICODE), 200);
        throw new AiException(match (true) {
            in_array($response->status(), [401, 403], true) => 'Higgsfield rejected the API key or secret. Check them in AI settings.',
            $response->status() === 402 => 'Not enough Higgsfield credits. Top up your Higgsfield account.',
            $response->status() === 404 => 'Higgsfield does not know the model "'.$this->model().'". Check the model path in AI settings.',
            $response->status() === 422 => 'Higgsfield rejected the request settings'.($detail ? ": $detail" : '.').' Check the extra arguments in AI settings.',
            $response->status() === 429 => 'Higgsfield rate limit reached. Wait a minute and try again.',
            default => 'Higgsfield API error '.$response->status().($detail ? ": $detail" : '.'),
        });
    }
}
