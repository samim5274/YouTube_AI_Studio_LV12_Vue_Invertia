<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Exceptions\ProviderException;
use App\Services\Ai\Contracts\VideoProvider;
use App\Services\Ai\Data\MediaResult;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** Text-to-video through Replicate predictions. Inputs follow prunaai/p-video. */
final class ReplicateProvider implements VideoProvider
{
    private const BASE = 'https://api.replicate.com/v1';

    public function testConnection(string $apiKey): void
    {
        $response = $this->http($apiKey)->get(self::BASE.'/account');
        if ($response->failed()) {
            throw ProviderException::fromResponse('Replicate', $response);
        }
    }

    public function video(string $apiKey, string $model, string $prompt, int $seconds, bool $portrait, string $targetPath, Closure $heartbeat): MediaResult
    {
        if (preg_match('#^[a-z0-9._-]+/[a-z0-9._-]+$#i', $model) !== 1) {
            throw new ProviderException('The video model name is not valid.', 'invalid_model');
        }
        $seconds = max(1, min(10, $seconds));
        $response = $this->http($apiKey)->post(self::BASE.'/models/'.$model.'/predictions', ['input' => [
            'prompt' => $prompt, 'duration' => $seconds, 'aspect_ratio' => $portrait ? '9:16' : '16:9', 'resolution' => '720p',
        ]]);

        $deadline = now()->addMinutes(12);
        while (true) {
            if ($response->failed()) {
                throw ProviderException::fromResponse('Replicate', $response);
            }
            $status = $response->json('status');
            if ($status === 'succeeded') {
                break;
            }
            if (in_array($status, ['failed', 'canceled'], true)) {
                throw new ProviderException('The video model could not finish this scene.', 'generation_failed');
            }
            if (now()->greaterThan($deadline)) {
                throw new ProviderException('The video model took too long.', 'timeout', true);
            }
            $heartbeat();
            Sleep::for(5)->seconds();
            $response = $this->http($apiKey)->get(self::BASE.'/predictions/'.rawurlencode((string) $response->json('id')));
        }

        $output = $response->json('output');
        $url = is_array($output) ? reset($output) : $output;
        $host = is_string($url) ? (string) parse_url($url, PHP_URL_HOST) : '';
        // The token is sent with the download, so only Replicate's own hosts qualify.
        if (! is_string($url) || ! str_starts_with($url, 'https://') || preg_match('/(^|\.)replicate\.(delivery|com)$/', $host) !== 1) {
            throw new ProviderException('The video result could not be located.', 'invalid_output');
        }
        $download = Http::withToken($apiKey)->withOptions(['sink' => $targetPath, 'allow_redirects' => false])->timeout(300)->get($url);
        if ($download->failed() || $download->redirect()) {
            throw new ProviderException('The video result could not be downloaded.', 'download_failed', true);
        }

        return new MediaResult('mp4', 'video/mp4', 0, $seconds, (string) $response->json('id'));
    }

    private function http(string $apiKey): PendingRequest
    {
        return Http::withToken($apiKey)->acceptJson()->connectTimeout(10)->timeout(60);
    }
}
