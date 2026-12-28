<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\McpClient;
use App\Services\ApiTokenService;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class McpController extends Controller
{
    public function index(Request $request, EntitlementService $entitlements): Response
    {
        return Inertia::render('Settings/Mcp', [
            'endpoint' => url('/mcp'), 'allowed' => $entitlements->hasFeature('mcp'), 'scopes' => array_keys(ApiTokenService::SCOPES),
            'clients' => McpClient::query()->with(['tokens', 'user:id,name'])->whereNull('revoked_at')->latest()->get()->map(fn (McpClient $c): array => [
                'id' => $c->id, 'name' => $c->name, 'user' => $c->user?->name, 'prefix' => $c->tokens->first()?->token_prefix, 'scopes' => $c->tokens->first()->scopes ?? [],
                'expires_at' => $c->tokens->first()?->expires_at->toIso8601String(), 'last_used_at' => $c->tokens->first()?->last_used_at?->toIso8601String(),
            ]),
            // Flashed once, straight after creation. Only its hash is stored.
            'newToken' => $request->session()->get('new_token'),
        ]);
    }

    public function store(Request $request, ApiTokenService $tokens, EntitlementService $entitlements): RedirectResponse
    {
        $entitlements->assertFeature('mcp');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'scopes' => ['required', 'array', 'min:1'], 'scopes.*' => [Rule::in(array_keys(ApiTokenService::SCOPES))], 'days' => ['required', 'integer', 'in:30,90,365'],
        ]);
        $issued = $tokens->issue($request->user(), $data['name'], $data['scopes'], (int) $data['days']);

        return back()->with('success', 'Token created. Copy it now; it will not be shown again.')->with('new_token', $issued['token']);
    }

    public function destroy(McpClient $client, ApiTokenService $tokens): RedirectResponse
    {
        $tokens->revoke($client);

        return back()->with('success', 'Access revoked.');
    }
}
