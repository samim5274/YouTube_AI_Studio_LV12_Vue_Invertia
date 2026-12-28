<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Exceptions\ProviderException;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Ai\Data\MediaResult;
use Illuminate\Support\Facades\Http;

/** Bengali needs eleven_v4 or eleven_v3; the API's own default model does not speak it. */
final class ElevenLabsProvider implements SpeechProvider
{
    private const BASE = 'https://api.elevenlabs.io/v1';

    public function testConnection(string $apiKey): void
    {
        $response = Http::withHeaders(['xi-api-key' => $apiKey])->timeout(20)->get(self::BASE.'/user/subscription');
        if ($response->failed()) {
            throw ProviderException::fromResponse('ElevenLabs', $response);
        }
    }

    public function synthesize(string $apiKey, string $model, string $text, string $voiceId, string $language, array $settings, string $targetPath): MediaResult
    {
        if (preg_match('/^[A-Za-z0-9]{1,64}$/', $voiceId) !== 1) {
            throw new ProviderException('The voice ID is not valid.', 'invalid_voice');
        }
        $body = ['text' => $text, 'model_id' => $model, 'language_code' => $language];
        $voice = array_intersect_key($settings, array_flip(['stability', 'similarity_boost', 'style', 'speed', 'use_speaker_boost']));
        if ($voice !== []) {
            $body['voice_settings'] = $voice;
        }

        $response = Http::withHeaders(['xi-api-key' => $apiKey])->connectTimeout(10)->timeout(240)
            ->post(self::BASE.'/text-to-speech/'.$voiceId.'?output_format=mp3_44100_128', $body);
        if ($response->failed()) {
            throw ProviderException::fromResponse('ElevenLabs', $response);
        }
        if (strlen($response->body()) < 128 || str_contains((string) $response->header('Content-Type'), 'json')) {
            throw new ProviderException('No audio was returned.', 'invalid_output', true);
        }
        file_put_contents($targetPath, $response->body());

        return new MediaResult('mp3', 'audio/mpeg', mb_strlen($text));
    }
}
