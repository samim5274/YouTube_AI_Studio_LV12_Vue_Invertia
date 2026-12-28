<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

final class AuditLogger
{
    public function __construct(private readonly TenantContext $context, private readonly SecretFilter $filter) {}

    /** @param array<string, mixed> $metadata */
    public function record(string $action, ?string $subjectType = null, int|string|null $subjectId = null, array $metadata = [], string $actor = 'user', ?string $tenantId = null): void
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        AuditLog::query()->create([
            'tenant_id' => $tenantId ?? ($this->context->has() ? $this->context->id() : null),
            'user_id' => Auth::id(),
            'actor_type' => Auth::id() === null && $actor === 'user' ? 'system' : $actor,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'metadata' => $this->filter->clean($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => Str::limit((string) $request?->userAgent(), 250, ''),
            'created_at' => now(),
        ]);
    }
}
