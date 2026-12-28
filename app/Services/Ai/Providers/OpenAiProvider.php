<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Exceptions\ProviderException;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Contracts\TextProvider;
use App\Services\Ai\Data\MediaResult;
use App\Services\Ai\Data\TextRequest;
use App\Services\Ai\Data\TextResult;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * OpenAI Responses and Images APIs. Speech and video are left out on purpose:
 * the Videos API closed on 2026-09-24 and the speech models close on 2027-01-06.
 */
final class OpenAiProvider implements ImageProvider, TextProvider
{
    private const BASE = 'https://api.openai.com/v1';

    public function testConnection(string $apiKey): void
    {
        $response = $this->http($apiKey, 20)->get(self::BASE.'/models');
        if ($response->failed()) {
            throw ProviderException::fromResponse('OpenAI', $response);
        }
    }

    public function generate(string $apiKey, string $model, TextRequest $request): TextResult
    {
        $body = [
            'model' => $model,
            'instructions' => $request->instructions,
            'input' => $request->input,
            'max_output_tokens' => $request->maxOutputTokens,
            'store' => false,
            'text' => ['format' => ['type' => 'json_schema', 'name' => $request->schemaName, 'schema' => $request->schema, 'strict' => true]],
        ];
        if ($request->webSearch) {
            $body['tools'] = [['type' => 'web_search']];
            $body['include'] = ['web_search_call.action.sources'];
        }

        $response = $this->http($apiKey, 240)->post(self::BASE.'/responses', $body);
        if ($response->failed()) {
            throw ProviderException::fromResponse('OpenAI', $response);
        }
        if ($response->json('status') === 'incomplete') {
            throw new ProviderException('The model stopped before finishing its answer.', 'incomplete_output', true);
        }

        [$text, $sources] = ['', []];
        foreach ((array) $response->json('output') as $item) {
            foreach ($item['action']['sources'] ?? [] as $source) {
                $sources[$source['url'] ?? ''] = $source['title'] ?? '';
            }
            foreach (($item['type'] ?? '') === 'message' ? $item['content'] ?? [] : [] as $part) {
                if (($part['type'] ?? '') === 'refusal') {
                    throw new ProviderException('The model declined this request.', 'refused');
                }
                $text .= ($part['type'] ?? '') === 'output_text' ? $part['text'] : '';
                foreach ($part['annotations'] ?? [] as $note) {
                    if (($note['type'] ?? '') === 'url_citation') {
                        $sources[$note['url']] = $note['title'] ?? '';
                    }
                }
            }
        }
        unset($sources['']);

        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new ProviderException('The model returned an unreadable answer.', 'invalid_output', true);
        }

        return new TextResult(
            $data,
            (int) $response->json('usage.input_tokens', 0),
            (int) $response->json('usage.output_tokens', 0),
            array_map(fn (string $url, string $title): array => ['url' => $url, 'title' => $title], array_map(strval(...), array_keys($sources)), array_values($sources)),
        );
    }

    public function image(string $apiKey, string $model, string $prompt, bool $portrait, string $targetPath): MediaResult
    {
        $response = $this->http($apiKey, 240)->post(self::BASE.'/images/generations', [
            'model' => $model, 'prompt' => $prompt, 'n' => 1, 'size' => $portrait ? '1024x1536' : '1536x1024', 'quality' => 'medium', 'output_format' => 'png',
        ]);
        if ($response->failed()) {
            throw ProviderException::fromResponse('OpenAI', $response);
        }
        $bytes = base64_decode((string) $response->json('data.0.b64_json'), true);
        if ($bytes === false || @getimagesizefromstring($bytes) === false) {
            throw new ProviderException('The image could not be read.', 'invalid_output', true);
        }
        file_put_contents($targetPath, $bytes);

        return new MediaResult('png', 'image/png', (int) $response->json('usage.input_tokens', 0), (int) $response->json('usage.output_tokens', 0));
    }

    private function http(string $apiKey, int $timeout): PendingRequest
    {
        return Http::withToken($apiKey)->acceptJson()->connectTimeout(10)->timeout($timeout);
    }
}
