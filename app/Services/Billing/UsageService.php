<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\TenantUsageRecord;
use App\Models\UsageLedgerEntry;
use Illuminate\Support\Facades\DB;

final class UsageService
{
    public function record(string $metric, int $quantity, string $key, ?string $projectId = null): void
    {
        if ($quantity <= 0) {
            return;
        }
        DB::transaction(function () use ($metric, $quantity, $key, $projectId): void {
            $entry = UsageLedgerEntry::query()->firstOrCreate(
                ['idempotency_key' => $key],
                ['metric' => $metric, 'quantity' => $quantity, 'video_project_id' => $projectId, 'created_at' => now()],
            );
            if (! $entry->wasRecentlyCreated) {
                return;
            }
            $record = TenantUsageRecord::query()->firstOrCreate(['metric' => $metric, 'period' => now()->startOfMonth()->toDateString()]);
            $record->increment('quantity', $quantity);
        });
    }

    /** @return array<string, int> */
    public function currentMonth(): array
    {
        return TenantUsageRecord::query()->whereDate('period', now()->startOfMonth())->pluck('quantity', 'metric')->map(fn ($q) => (int) $q)->all();
    }
}
