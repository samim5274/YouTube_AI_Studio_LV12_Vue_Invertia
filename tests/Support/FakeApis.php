<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Media\SafeHttpClient;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Stands in for every paid or remote API. Nothing here ever reaches the network. */
trait FakeApis
{
    /** @var list<string> "METHOD path" of each call, in order */
    protected array $calls = [];

    protected string $audio = '';

    protected string $image = '';

    /** @param array<string, Closure(Request): mixed> $overrides URL fragment => response */
    protected function fakeApis(array $overrides = []): void
    {
        $this->app->bind(SafeHttpClient::class, fn (): SafeHttpClient => new class extends SafeHttpClient
        {
            protected function resolve(string $host): array
            {
                return ['93.184.215.14'];
            }
        });
        Http::fake(function (Request $r) use ($overrides) {
            $this->calls[] = $r->method().' '.parse_url($r->url(), PHP_URL_PATH);
            foreach ($overrides as $fragment => $response) {
                if (str_contains($r->method().' '.$r->url(), $fragment) && ($answer = $response($r)) !== null) {
                    return $answer;
                }
            }

            return match (true) {
                str_contains($r->url(), 'api.openai.com/v1/responses') => $this->textAnswer($r),
                str_contains($r->url(), 'api.openai.com/v1/images') => Http::response(['data' => [['b64_json' => base64_encode($this->image)]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 1000]]),
                str_contains($r->url(), 'api.elevenlabs.io') => Http::response($this->audio, 200, ['Content-Type' => 'audio/mpeg']),
                str_contains($r->url(), 'sources.example.org') => Http::response('<html>ok</html>'),
                str_contains($r->url(), 'uploadType=resumable') => Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/session-1']),
                str_contains($r->url(), 'upload/session-1') => Http::response(['id' => 'dQw4w9WgXcQ'], 201),
                str_contains($r->url(), 'thumbnails/set') => Http::response(['items' => []]),
                $r->method() === 'GET' && str_contains($r->url(), 'youtube/v3/videos') => $this->remoteVideo(),
                $r->method() === 'PUT' && str_contains($r->url(), 'youtube/v3/videos') => Http::response(['status' => $r['status']]),
                default => null,
            };
        });
    }

    /** @param array<string, mixed> $status */
    protected function remoteVideo(array $status = [], string $processing = 'succeeded'): mixed
    {
        return Http::response(['items' => [['id' => 'dQw4w9WgXcQ', 'status' => ['uploadStatus' => 'processed', 'privacyStatus' => 'private', ...$status], 'processingDetails' => ['processingStatus' => $processing]]]]);
    }

    /** @param array<string, mixed> $data */
    protected function text(array $data): mixed
    {
        return Http::response(['status' => 'completed', 'usage' => ['input_tokens' => 1000, 'output_tokens' => 500], 'output' => [
            ['type' => 'web_search_call', 'action' => ['sources' => [['url' => 'https://sources.example.org/a', 'title' => 'A'], ['url' => 'https://sources.example.org/b', 'title' => 'B']]]],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($data), 'annotations' => []]]],
        ]]);
    }

    private function textAnswer(Request $r): mixed
    {
        return $this->text(match ($r['text']['format']['name']) {
            'research' => ['summary' => 'Tides follow the moon.', 'key_facts' => [
                ['fact' => 'The moon causes tides.', 'source_url' => 'https://sources.example.org/a'], ['fact' => 'There are two tides a day.', 'source_url' => 'https://sources.example.org/b'],
                ['fact' => 'Invented.', 'source_url' => 'https://never-searched.example.org/x'],
            ]],
            'video_script' => ['title' => 'Why the sea moves', 'scenes' => [
                ['narration' => 'Twice a day the sea climbs the beach.', 'visual_prompt' => 'Waves on a beach'], ['narration' => 'The moon is pulling it towards space.', 'visual_prompt' => 'Moon over the ocean'], ['narration' => 'That pull is what we call the tide.', 'visual_prompt' => 'Harbour at low tide'],
            ], 'claims' => [['claim' => 'The moon causes tides.', 'source_url' => 'https://sources.example.org/a']]],
            'video_metadata' => ['title' => 'Why the sea moves', 'description' => 'A short look at how the moon pulls the sea and makes the tides.', 'tags' => ['tides', 'moon']],
            'safety_review' => ['unsupported_claims' => [], 'policy_issues' => []],
        });
    }
}
