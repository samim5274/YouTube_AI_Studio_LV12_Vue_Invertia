<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Exceptions\DomainException;
use App\Models\AutomationSetting;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use App\Services\AuditLogger;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SubscriptionService
{
    private const EXPIRED_REASON = 'subscription_expired';

    public function __construct(
        private readonly TenantContext $context,
        private readonly CreditService $credits,
        private readonly AuditLogger $audit,
    ) {}

    /** First plan choice. Free plans and trials start now; anything else waits for payment. */
    public function subscribe(SubscriptionPlan $plan, string $interval): TenantSubscription
    {
        return DB::transaction(function () use ($plan, $interval): TenantSubscription {
            $this->context->tenant()->newQuery()->whereKey($this->context->id())->lockForUpdate()->first();
            if (TenantSubscription::query()->exists()) {
                throw new DomainException('This workspace already has a subscription.', 'already_subscribed');
            }

            $free = $this->price($plan, $interval) === 0;
            $trial = ! $free && $plan->trial_days > 0 && ! $this->ownerHasUsedTrial();
            $end = match (true) {
                $free => now()->addMonthNoOverflow(),
                $trial => now()->addDays($plan->trial_days),
                default => now(),
            };
            $subscription = TenantSubscription::query()->create([
                'plan_id' => $plan->id,
                'status' => $free ? SubscriptionStatus::Active : ($trial ? SubscriptionStatus::Trialing : SubscriptionStatus::Expired),
                'interval' => $interval,
                'trial_ends_at' => $trial ? $end : null,
                'current_period_start' => now(),
                'current_period_end' => $end,
                'credits_renew_at' => $free || $trial ? now()->addMonthNoOverflow() : null,
            ]);
            if ($free || $trial) {
                $this->credits->resetAllowance($plan->monthly_credits, 'start:'.$subscription->id);
            } else {
                $this->openInvoice($subscription, $plan, 'new', $interval);
            }
            $this->event($subscription, $trial ? 'trial_started' : 'subscribed', ['plan' => $plan->code]);

            return $subscription;
        });
    }

    /**
     * Upgrades start when their invoice is paid, with a full new period (no
     * proration). Downgrades wait for the end of the period already paid for.
     */
    public function changePlan(SubscriptionPlan $plan, string $interval): ?SubscriptionInvoice
    {
        $subscription = $this->current();
        if ($subscription->plan_id === $plan->id && $subscription->interval === $interval && $subscription->status === SubscriptionStatus::Active) {
            throw new DomainException('You are already on this plan.', 'same_plan');
        }

        $price = $this->price($plan, $interval);
        if ($price > 0 && ($price > $this->price($subscription->plan, $subscription->interval) || $subscription->status !== SubscriptionStatus::Active)) {
            return $this->openInvoice($subscription, $plan, 'upgrade', $interval);
        }
        if ($price === 0 && $subscription->status === SubscriptionStatus::Expired) {
            $subscription->update(['pending_plan_id' => $plan->id]);
            $this->rollToPlan($subscription, $plan);

            return null;
        }

        $subscription->update(['pending_plan_id' => $plan->id]);
        $this->event($subscription, 'downgrade_scheduled', ['plan' => $plan->code]);

        return null;
    }

    public function cancel(): void
    {
        $subscription = $this->current();
        $subscription->update(['cancel_at_period_end' => true, 'canceled_at' => now()]);
        $this->event($subscription, 'cancellation_scheduled');
    }

    public function resume(): void
    {
        $subscription = $this->current();
        if ($subscription->status === SubscriptionStatus::Expired) {
            throw new DomainException('This subscription has ended. Renew it instead.', 'subscription_inactive');
        }
        $subscription->update(['cancel_at_period_end' => false, 'canceled_at' => null, 'pending_plan_id' => null]);
        $this->event($subscription, 'cancellation_withdrawn');
    }

    public function renewalInvoice(): SubscriptionInvoice
    {
        $subscription = $this->current();
        $plan = $subscription->pendingPlan ?? $subscription->plan;
        if ($this->price($plan, $subscription->interval) === 0) {
            throw new DomainException('Free plans renew automatically.', 'free_plan');
        }

        return $this->openInvoice($subscription, $plan, 'renewal', $subscription->interval);
    }

    /** Applies a paid invoice. Callers must hold the invoice lock and have verified the payment. */
    public function applyPaidInvoice(SubscriptionInvoice $invoice): void
    {
        $subscription = $this->current();
        // Renewing early extends the current period; everything else starts a new one now.
        $start = $invoice->purpose === 'renewal' && $subscription->status === SubscriptionStatus::Active && $subscription->current_period_end->isFuture()
            ? CarbonImmutable::parse($subscription->current_period_end)
            : CarbonImmutable::now();
        $end = $invoice->interval === 'annual' ? $start->addYearNoOverflow() : $start->addMonthNoOverflow();
        $extending = $start->isFuture();

        $subscription->update([
            'plan_id' => $invoice->plan_id, 'pending_plan_id' => null, 'interval' => $invoice->interval,
            'status' => SubscriptionStatus::Active, 'trial_ends_at' => null, 'grace_ends_at' => null,
            'current_period_start' => $extending ? $subscription->current_period_start : $start, 'current_period_end' => $end,
            'credits_renew_at' => $extending ? $subscription->credits_renew_at : $start->addMonthNoOverflow(),
            'cancel_at_period_end' => false, 'canceled_at' => null,
        ]);
        if (! $extending) {
            $this->credits->resetAllowance(SubscriptionPlan::query()->findOrFail($invoice->plan_id)->monthly_credits, 'invoice:'.$invoice->id);
        }
        SubscriptionInvoice::query()->where('status', 'open')->whereKeyNot($invoice->id)->update(['status' => 'void']);
        AutomationSetting::query()->where('paused_reason', self::EXPIRED_REASON)->update(['paused_reason' => null]);
        $this->event($subscription, 'activated', ['invoice' => $invoice->number, 'purpose' => $invoice->purpose]);
    }

    /** Advances one subscription through its lifecycle. Safe to run as often as you like. */
    public function tick(): void
    {
        DB::transaction(function (): void {
            $subscription = TenantSubscription::query()->with(['plan', 'pendingPlan'])->lockForUpdate()->first();
            if ($subscription === null || $subscription->status === SubscriptionStatus::Expired) {
                return;
            }

            $target = $subscription->pendingPlan ?? $subscription->plan;
            $price = $this->price($target, $subscription->interval);
            $noticeDays = (int) config('automation.billing.invoice_days_before');

            if ($subscription->current_period_end->isPast()) {
                if ($subscription->cancel_at_period_end) {
                    $this->expire($subscription, 'canceled');
                } elseif ($price === 0) {
                    $this->rollToPlan($subscription, $target);
                } elseif ($subscription->status === SubscriptionStatus::Trialing) {
                    // The grace period is for paying customers; an unpaid trial simply ends.
                    $this->openInvoice($subscription, $target, 'renewal', $subscription->interval);
                    $this->expire($subscription, 'trial_ended');
                } elseif ($subscription->status !== SubscriptionStatus::PastDue) {
                    $subscription->update([
                        'status' => SubscriptionStatus::PastDue,
                        'grace_ends_at' => $subscription->current_period_end->copy()->addDays((int) config('automation.billing.grace_days')),
                    ]);
                    $this->openInvoice($subscription, $target, 'renewal', $subscription->interval);
                    $this->event($subscription, 'past_due');
                } elseif ($subscription->grace_ends_at?->isPast()) {
                    $this->expire($subscription, 'grace_period_ended');
                }

                return;
            }

            if ($price > 0 && ! $subscription->cancel_at_period_end && $subscription->current_period_end->copy()->subDays($noticeDays)->isPast()) {
                $this->openInvoice($subscription, $target, 'renewal', $subscription->interval);
            }
            // Annual plans still receive credits monthly.
            if ($subscription->credits_renew_at?->isPast() && $subscription->status === SubscriptionStatus::Active) {
                $this->credits->resetAllowance($subscription->plan->monthly_credits, 'cycle:'.$subscription->id.':'.$subscription->credits_renew_at->toDateString());
                $subscription->update(['credits_renew_at' => $subscription->credits_renew_at->copy()->addMonthNoOverflow()]);
            }
        });
    }

    public function price(SubscriptionPlan $plan, string $interval): int
    {
        return (int) ($interval === 'annual' ? $plan->annual_price_minor : $plan->monthly_price_minor);
    }

    private function current(): TenantSubscription
    {
        return TenantSubscription::query()->with(['plan', 'pendingPlan'])->first()
            ?? throw new DomainException('Choose a subscription plan first.', 'no_subscription');
    }

    private function rollToPlan(TenantSubscription $subscription, SubscriptionPlan $plan): void
    {
        $subscription->update([
            'plan_id' => $plan->id, 'pending_plan_id' => null, 'interval' => 'monthly', 'status' => SubscriptionStatus::Active, 'trial_ends_at' => null,
            'grace_ends_at' => null, 'current_period_start' => now(), 'current_period_end' => now()->addMonthNoOverflow(), 'credits_renew_at' => now()->addMonthNoOverflow(),
            'cancel_at_period_end' => false, 'canceled_at' => null,
        ]);
        // Keyed by day: leaving and rejoining a free plan cannot mint extra credits within it.
        $this->credits->resetAllowance($plan->monthly_credits, 'roll:'.$subscription->id.':'.now()->toDateString());
        $this->event($subscription, 'renewed', ['plan' => $plan->code]);
    }

    private function expire(TenantSubscription $subscription, string $reason): void
    {
        $subscription->update(['status' => SubscriptionStatus::Expired]);
        AutomationSetting::query()->whereNull('paused_reason')->update(['paused_reason' => self::EXPIRED_REASON]);
        $this->event($subscription, 'expired', ['reason' => $reason]);
    }

    private function openInvoice(TenantSubscription $subscription, SubscriptionPlan $plan, string $purpose, string $interval): SubscriptionInvoice
    {
        $amount = $this->price($plan, $interval);
        $existing = SubscriptionInvoice::query()->where('status', 'open')->where('plan_id', $plan->id)->where('interval', $interval)
            ->where('purpose', $purpose)->where('amount_minor', $amount)->first();

        return $existing ?? SubscriptionInvoice::query()->create([
            'subscription_id' => $subscription->id, 'plan_id' => $plan->id, 'purpose' => $purpose, 'interval' => $interval,
            'number' => 'INV-'.now()->format('ymd').'-'.Str::upper(Str::random(8)), 'currency' => $plan->currency,
            'amount_minor' => $amount, 'due_at' => $subscription->current_period_end,
        ]);
    }

    private function ownerHasUsedTrial(): bool
    {
        $ownerId = $this->context->tenant()->owner_id;

        return $this->context->runAsPlatform(fn (): bool => SubscriptionEvent::query()->where('type', 'trial_started')
            ->whereHas('tenant', fn ($q) => $q->withTrashed()->where('owner_id', $ownerId))->exists());
    }

    /** @param array<string, mixed> $data */
    private function event(TenantSubscription $subscription, string $type, array $data = []): void
    {
        SubscriptionEvent::query()->create(['subscription_id' => $subscription->id, 'type' => $type, 'data' => $data]);
        $this->audit->record('subscription.'.$type, 'subscription', $subscription->id, $data);
    }
}
