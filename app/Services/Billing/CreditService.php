<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Exceptions\DomainException;
use App\Models\CreditTransaction;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Credit ledger. Every change locks the tenant row, writes one ledger line and
 * updates the balance together. Idempotency keys make retries harmless.
 */
final class CreditService
{
    public function __construct(private readonly TenantContext $context) {}

    public function balance(): int
    {
        return (int) Tenant::query()->whereKey($this->context->id())->value('credit_balance');
    }

    public function grant(int $amount, string $key, string $description, string $type = 'grant'): CreditTransaction
    {
        return $this->apply($type, $amount, $key, $description);
    }

    public function debit(int $amount, string $key, string $description, ?string $projectId = null): CreditTransaction
    {
        return $this->apply('debit', -$amount, $key, $description, $projectId);
    }

    /** Gives back a debit once. The unique reverses_id column blocks a second refund. */
    public function refund(CreditTransaction $debit, string $description): CreditTransaction
    {
        return $this->apply('refund', -$debit->amount, 'refund:'.$debit->id, $description, $debit->video_project_id, $debit->id);
    }

    /** Unused credits do not roll over: replace the balance with the new allowance. */
    public function resetAllowance(int $allowance, string $key): void
    {
        DB::transaction(function () use ($allowance, $key): void {
            $tenant = $this->lockTenant();
            if (CreditTransaction::query()->where('idempotency_key', 'grant:'.$key)->exists()) {
                return;
            }
            if ($tenant->credit_balance > 0) {
                $this->apply('expiry', -$tenant->credit_balance, 'expiry:'.$key, 'Unused credits expired');
            }
            $this->apply('grant', $allowance, 'grant:'.$key, 'Plan credit allowance');
        });
    }

    private function apply(string $type, int $amount, string $key, string $description, ?string $projectId = null, ?string $reverses = null): CreditTransaction
    {
        return DB::transaction(function () use ($type, $amount, $key, $description, $projectId, $reverses): CreditTransaction {
            $tenant = $this->lockTenant();
            $existing = CreditTransaction::query()->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return $existing;
            }

            $balance = $tenant->credit_balance + $amount;
            if ($balance < 0) {
                throw new DomainException('You do not have enough credits for this step.', 'insufficient_credits');
            }
            $tenant->update(['credit_balance' => $balance]);

            return CreditTransaction::query()->create([
                'type' => $type, 'amount' => $amount, 'balance_after' => $balance, 'idempotency_key' => $key,
                'reverses_id' => $reverses, 'video_project_id' => $projectId, 'description' => $description, 'created_at' => now(),
            ]);
        });
    }

    private function lockTenant(): Tenant
    {
        return Tenant::query()->whereKey($this->context->id())->lockForUpdate()->firstOrFail();
    }
}
