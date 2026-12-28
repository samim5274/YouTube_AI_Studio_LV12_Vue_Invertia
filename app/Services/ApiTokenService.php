<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Permission;
use App\Models\McpClient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ApiTokenService
{
    /** Scope => the workspace permission its owner must also hold. */
    public const SCOPES = [
        'account:read' => Permission::ViewWorkspace, 'channels:read' => Permission::ViewContent, 'analytics:read' => Permission::ViewAnalytics,
        'content:read' => Permission::ViewContent, 'content:write' => Permission::EditContent, 'publishing:write' => Permission::Publish,
        'automation:read' => Permission::ViewContent, 'automation:write' => Permission::ManageAutomation, 'billing:read' => Permission::ViewBilling,
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $scopes
     * @return array{client: McpClient, token: string} The token is only ever available here
     */
    public function issue(User $user, string $name, array $scopes, int $days): array
    {
        return DB::transaction(function () use ($user, $name, $scopes, $days): array {
            $plain = 'ytmcp_'.Str::random(48);
            $client = McpClient::query()->create(['user_id' => $user->id, 'name' => $name]);
            $client->tokens()->create(['token_hash' => hash('sha256', $plain), 'token_prefix' => substr($plain, 0, 12), 'scopes' => array_values($scopes), 'expires_at' => now()->addDays($days)]);
            $this->audit->record('mcp.client_created', 'mcp_client', $client->id, ['name' => $name, 'scopes' => $scopes]);

            return ['client' => $client, 'token' => $plain];
        });
    }

    public function revoke(McpClient $client): void
    {
        $client->update(['revoked_at' => now()]);
        $client->tokens()->update(['revoked_at' => now()]);
        $this->audit->record('mcp.client_revoked', 'mcp_client', $client->id, ['name' => $client->name]);
    }
}
