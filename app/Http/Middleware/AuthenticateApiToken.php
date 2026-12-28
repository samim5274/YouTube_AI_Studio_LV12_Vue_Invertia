<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\McpAccessToken;
use App\Services\Billing\EntitlementService;
use App\Services\Tenancy\TenantAuthorizationService;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs in an MCP or REST client. The token alone fixes the workspace and user;
 * membership, role and plan are checked again on every request.
 */
final class AuthenticateApiToken
{
    public function __construct(private readonly TenantContext $context, private readonly TenantAuthorizationService $authorization, private readonly EntitlementService $entitlements) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Counts failures only, so normal traffic is limited per workspace instead.
        $failures = 'api-auth:'.$request->ip();
        if (RateLimiter::tooManyAttempts($failures, 30)) {
            return response()->json(['message' => 'Too many attempts.'], 429)->header('Retry-After', (string) RateLimiter::availableIn($failures));
        }
        $plain = (string) $request->bearerToken();
        $token = $plain === '' ? null : $this->context->runAsPlatform(fn () => McpAccessToken::query()->with(['client.user', 'tenant'])
            ->where('token_hash', hash('sha256', $plain))->whereNull('revoked_at')->where('expires_at', '>', now())->first());
        $user = $token?->client?->user;
        if ($token?->tenant === null || $user === null || $token->client->revoked_at !== null || $token->tenant->status !== 'active' || $this->authorization->membership($user, $token->tenant) === null) {
            RateLimiter::hit($failures);

            return response()->json(['message' => 'Unauthenticated.'], 401)->header('WWW-Authenticate', 'Bearer');
        }

        $this->context->set($token->tenant);
        Auth::setUser($user);
        if (! $this->entitlements->isUsable() || ! $this->entitlements->hasFeature('mcp')) {
            return response()->json(['message' => 'An active plan with API and MCP access is required.'], 403);
        }
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
