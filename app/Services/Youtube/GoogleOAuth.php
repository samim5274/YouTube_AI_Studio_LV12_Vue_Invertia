<?php

declare(strict_types=1);

namespace App\Services\Youtube;

use App\Exceptions\DomainException;
use App\Models\YoutubeChannel;
use App\Models\YoutubeChannelToken;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Google OAuth 2.0 web server flow with state and PKCE. */
final class GoogleOAuth
{
    public const SCOPES = [
        'https://www.googleapis.com/auth/youtube.upload',
        'https://www.googleapis.com/auth/youtube',
        'https://www.googleapis.com/auth/youtube.readonly',
        'https://www.googleapis.com/auth/yt-analytics.readonly',
    ];

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SESSION_KEY = 'youtube_oauth';

    public function __construct(private readonly TenantContext $context) {}

    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function authorizationUrl(Request $request): string
    {
        if (! $this->isConfigured()) {
            throw new DomainException('YouTube connection is not set up on this platform yet.', 'google_not_configured');
        }
        $verifier = Str::random(96);
        $state = Str::random(48);
        // The callback must come back to the same browser, user and workspace.
        $request->session()->put(self::SESSION_KEY, [
            'state' => $state, 'verifier' => $verifier, 'tenant_id' => $this->context->id(), 'user_id' => $request->user()?->id, 'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'), 'redirect_uri' => route('channels.callback'), 'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES), 'state' => $state, 'access_type' => 'offline', 'prompt' => 'consent',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]);
    }

    /** @return array{access_token: string, refresh_token: string, expires_in: int, scope: string} */
    public function exchange(Request $request): array
    {
        /** @var array<string, mixed>|null $saved */
        $saved = $request->session()->pull(self::SESSION_KEY);
        $state = $request->query('state');
        if ($saved === null || ! is_string($state) || ! hash_equals((string) $saved['state'], $state) || $saved['expires'] < now()->timestamp
            || $saved['user_id'] !== $request->user()?->id || $saved['tenant_id'] !== $this->context->id()) {
            throw new DomainException('The YouTube connection expired. Please start again.', 'invalid_oauth_state');
        }
        $code = $request->query('code');
        if (! is_string($code)) {
            throw new DomainException('YouTube access was not granted.', 'oauth_denied');
        }

        $response = Http::asForm()->timeout(30)->post(self::TOKEN_URL, [
            'client_id' => config('services.google.client_id'), 'client_secret' => config('services.google.client_secret'),
            'code' => $code, 'code_verifier' => $saved['verifier'], 'grant_type' => 'authorization_code', 'redirect_uri' => route('channels.callback'),
        ]);
        if ($response->failed() || ! is_string($response->json('refresh_token'))) {
            throw new DomainException('Google did not complete the connection. Please try again.', 'oauth_failed');
        }
        $granted = explode(' ', (string) $response->json('scope'));
        if (! in_array(self::SCOPES[0], $granted, true) || ! in_array(self::SCOPES[1], $granted, true)) {
            throw new DomainException('Please allow every requested YouTube permission so videos can be uploaded.', 'missing_scopes');
        }

        return $response->json();
    }

    public function accessToken(YoutubeChannel $channel): string
    {
        $token = $this->tokenFor($channel);
        if ($token->expires_at->copy()->subMinutes(5)->isFuture()) {
            return $token->access_token;
        }

        return Cache::lock('youtube-refresh:'.$channel->id, 30)->block(20, function () use ($channel): string {
            $token = $this->tokenFor($channel);
            if ($token->expires_at->copy()->subMinutes(5)->isFuture()) {
                return $token->access_token;
            }
            $response = Http::asForm()->timeout(30)->post(self::TOKEN_URL, [
                'client_id' => config('services.google.client_id'), 'client_secret' => config('services.google.client_secret'),
                'refresh_token' => $token->refresh_token, 'grant_type' => 'refresh_token',
            ]);
            if ($response->json('error') === 'invalid_grant') {
                $channel->update(['status' => 'reauth_required', 'last_error' => 'Google access was revoked or has expired.']);
                throw new YoutubeException('Reconnect this YouTube channel to continue.', 'reauth_required');
            }
            if ($response->failed()) {
                throw YoutubeException::fromResponse('Google', $response);
            }
            $token->update(['access_token' => $response->json('access_token'), 'expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600))]);

            return $token->access_token;
        });
    }

    public function revoke(YoutubeChannelToken $token): void
    {
        rescue(fn () => Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/revoke', ['token' => $token->refresh_token]), report: false);
    }

    private function tokenFor(YoutubeChannel $channel): YoutubeChannelToken
    {
        return $channel->token()->first() ?? throw new YoutubeException('Reconnect this YouTube channel to continue.', 'reauth_required');
    }
}
