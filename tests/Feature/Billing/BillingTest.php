<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Enums\SubscriptionStatus;
use App\Exceptions\DomainException;
use App\Models\AutomationSetting;
use App\Models\CreditTransaction;
use App\Models\PaymentTransaction;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Automation\AutomationPlanner;
use App\Services\Billing\CreditService;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionService;
use App\Services\Production\ProjectService;
use App\Services\Tenancy\WorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase, StudioFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.sslcommerz' => ['store_id' => 'store', 'store_password' => 'pass', 'sandbox' => true]]);
    }

    public function test_a_paid_plan_starts_with_one_trial_per_owner(): void
    {
        $tenant = $this->workspace('pro');
        $this->assertSame('trialing', $tenant->subscription()->withoutGlobalScopes()->first()->status->value);
        $this->assertSame(25000, $tenant->credit_balance);

        $second = app(WorkspaceService::class)->create($tenant->owner, 'Again');
        $this->as($second, fn () => app(SubscriptionService::class)->subscribe($this->plan('pro'), 'monthly'));
        $this->as($second, function () use ($second): void {
            $this->assertFalse(app(EntitlementService::class)->isUsable());
            $this->assertSame(0, $second->refresh()->credit_balance);
            $this->assertSame(1, SubscriptionInvoice::query()->where('status', 'open')->count());
        });
    }

    public function test_an_unpaid_trial_ends_without_a_grace_period(): void
    {
        $tenant = $this->workspace('pro');
        $this->travel(8)->days();
        $this->as($tenant, function (): void {
            $this->assertFalse(app(EntitlementService::class)->isUsable());
            app(SubscriptionService::class)->tick();
            $this->assertSame(SubscriptionStatus::Expired, app(EntitlementService::class)->subscription()->status);
        });
    }

    public function test_the_paid_lifecycle_runs_from_active_to_grace_to_expired_and_back(): void
    {
        $tenant = $this->paidWorkspace();
        $this->as($tenant, function (): void {
            $subscriptions = app(SubscriptionService::class);
            $entitlements = app(EntitlementService::class);

            $this->travel(32)->days();
            $subscriptions->tick();
            $this->assertSame(SubscriptionStatus::PastDue, $entitlements->subscription()->status);
            $this->assertTrue($entitlements->isUsable());

            $this->travel(8)->days();
            $this->assertFalse($entitlements->isUsable(), 'Grace has ended even before the scheduler notices.');
            $subscriptions->tick();
            $this->assertSame(SubscriptionStatus::Expired, $entitlements->subscription()->status);
            $this->assertSame('subscription_expired', AutomationSetting::query()->value('paused_reason'));
            $this->assertSame(0, app(AutomationPlanner::class)->run());

            $this->pay(SubscriptionInvoice::query()->where('status', 'open')->first());
            $this->assertTrue($entitlements->isUsable());
            $this->assertNull(AutomationSetting::query()->value('paused_reason'));
        });
    }

    public function test_an_expired_workspace_keeps_its_data_and_billing_but_cannot_generate(): void
    {
        $tenant = $this->workspace('pro');
        $project = $this->project($tenant);
        $this->travel(8)->days();
        $this->as($tenant, fn () => app(SubscriptionService::class)->tick());
        $this->actingAs($tenant->owner);

        $this->get('/billing')->assertOk();
        $this->get("/projects/{$project->id}")->assertOk();
        $this->post('/projects', ['channel_id' => $project->youtube_channel_id, 'format' => 'short', 'auto_publish' => true])->assertSessionHas('error');
        $this->post("/projects/{$project->id}/start", ['from' => 'research'])->assertSessionHas('error');
    }

    public function test_plan_limits_come_from_the_database(): void
    {
        $tenant = $this->workspace('free');
        $channel = $this->channel($tenant);
        $this->as($tenant, function () use ($channel): void {
            $projects = app(ProjectService::class);
            $projects->create($channel, 'short');
            $this->assertRule('daily_limit', fn () => $projects->create($channel, 'short'));
            $this->plan('free')->update(['daily_video_limit' => 2]);
            $projects->create($channel, 'short');
            $this->plan('free')->update(['daily_video_limit' => 9]);
            $this->assertRule('duration_limit', fn () => $projects->create($channel, 'long', duration: 600));
            $this->assertRule('channel_limit', fn () => app(EntitlementService::class)->assertCanAddChannel());
        });
    }

    public function test_credits_are_idempotent_never_negative_and_refunded_once(): void
    {
        $tenant = $this->workspace('free');
        $this->as($tenant, function (): void {
            $credits = app(CreditService::class);
            $debit = $credits->debit(40, 'job-1', 'Work');
            $credits->debit(40, 'job-1', 'Work');
            $this->assertSame(110, $credits->balance());
            $this->assertRule('insufficient_credits', fn () => $credits->debit(111, 'job-2', 'Too much'));
            $credits->refund($debit, 'Failed');
            $credits->refund($debit, 'Failed');
            $this->assertSame(150, $credits->balance());
            $this->assertSame(150, (int) CreditTransaction::query()->sum('amount'), 'The ledger must add up to the balance.');
        });
    }

    public function test_unused_credits_do_not_roll_over(): void
    {
        $tenant = $this->workspace('free');
        $this->travel(32)->days();
        $this->as($tenant, function (): void {
            app(SubscriptionService::class)->tick();
            app(SubscriptionService::class)->tick();
            $this->assertSame(150, app(CreditService::class)->balance());
        });
    }

    public function test_a_downgrade_waits_for_the_period_to_end(): void
    {
        $tenant = $this->paidWorkspace();
        $this->as($tenant, function (): void {
            app(SubscriptionService::class)->changePlan($this->plan('free'), 'monthly');
            $this->assertSame('pro', app(EntitlementService::class)->plan()->code);
            $this->travel(32)->days();
            app(SubscriptionService::class)->tick();
            $this->assertSame('free', app(EntitlementService::class)->plan()->code);
        });
    }

    public function test_a_verified_webhook_activates_the_plan_exactly_once(): void
    {
        [$tenant, $invoice, $reference] = $this->startCheckout();
        $this->fakeValidation($reference, '5990.00');

        $this->post('/billing/webhook/sslcommerz', $this->ipn($reference))->assertOk()->assertJson(['status' => 'processed']);
        $this->post('/billing/webhook/sslcommerz', $this->ipn($reference))->assertOk()->assertJson(['status' => 'duplicate']);

        $this->as($tenant, function () use ($invoice): void {
            $this->assertSame('paid', $invoice->refresh()->status);
            $this->assertSame(1, SubscriptionPayment::query()->count());
            $this->assertSame(SubscriptionStatus::Active, app(EntitlementService::class)->subscription()->status);
            $this->assertSame(25000, app(CreditService::class)->balance());
        });
    }

    public function test_a_second_payment_for_a_paid_invoice_is_flagged_for_refund(): void
    {
        [$tenant, , $reference] = $this->startCheckout();
        $this->fakeValidation($reference, '5990.00');
        $this->post('/billing/webhook/sslcommerz', $this->ipn($reference));
        $this->post('/billing/webhook/sslcommerz', $this->ipn($reference, 'VAL2'))->assertJson(['status' => 'needs_refund']);
        $this->as($tenant, fn () => $this->assertSame(1, SubscriptionPayment::query()->count()));
    }

    public function test_forged_underpaid_and_unknown_notifications_change_nothing(): void
    {
        [$tenant, $invoice, $reference] = $this->startCheckout();
        $this->fakeValidation($reference, '1.00');

        $this->post('/billing/webhook/sslcommerz', [...$this->ipn($reference), 'verify_sign' => str_repeat('0', 32)])->assertStatus(400);
        $this->post('/billing/webhook/sslcommerz', ['tran_id' => $reference, 'status' => 'VALID', 'val_id' => 'V'])->assertStatus(400);
        $this->post('/billing/webhook/sslcommerz', $this->ipn($reference))->assertJson(['status' => 'mismatch']);
        $this->post('/billing/webhook/nonexistent', [])->assertNotFound();
        $this->as($tenant, fn () => $this->assertSame('open', $invoice->refresh()->status));
    }

    public function test_the_browser_return_never_activates_anything(): void
    {
        [$tenant, $invoice] = $this->startCheckout();
        $this->post('/billing/return/sslcommerz/success', ['status' => 'VALID'])->assertRedirect('/billing');
        $this->as($tenant, fn () => $this->assertSame('open', $invoice->refresh()->status));
    }

    public function test_card_data_and_store_secrets_are_not_kept(): void
    {
        [$tenant, , $reference] = $this->startCheckout();
        $this->fakeValidation($reference, '5990.00');
        $this->post('/billing/webhook/sslcommerz', $this->ipn($reference));
        $this->as($tenant, function (): void {
            $stored = PaymentTransaction::query()->get()->map(fn ($t) => $t->getRawOriginal('payload'))->implode('');
            $this->assertStringNotContainsString('411111', $stored);
            $this->assertStringNotContainsString('pass', $stored);
        });
    }

    public function test_a_manual_transfer_needs_admin_approval(): void
    {
        $tenant = $this->workspace('pro');
        $invoice = $this->as($tenant, fn () => app(SubscriptionService::class)->renewalInvoice());
        $this->actingAs($tenant->owner)->post("/billing/invoices/{$invoice->id}/manual", ['reference' => 'BANK12345'])->assertSessionHas('success');
        $transaction = $this->as($tenant, fn () => PaymentTransaction::query()->where('gateway', 'manual')->first());
        $this->as($tenant, fn () => $this->assertSame('open', $invoice->refresh()->status));

        $this->post("/admin/payments/{$transaction->id}/review", ['approve' => true])->assertNotFound();
        $tenant->owner->forceFill(['is_super_admin' => true])->save();
        $this->post("/admin/payments/{$transaction->id}/review", ['approve' => true])->assertSessionHas('success');
        $this->as($tenant, fn () => $this->assertSame('paid', $invoice->refresh()->status));

        $payment = $this->as($tenant, fn () => SubscriptionPayment::query()->first());
        $this->post("/admin/payments/{$payment->id}/refund", ['amount_minor' => 599001, 'reason' => 'x'])->assertSessionHas('error');
        $this->post("/admin/payments/{$payment->id}/refund", ['amount_minor' => 599000, 'reason' => 'x'])->assertSessionHas('success');
        $this->assertDatabaseHas('subscription_payments', ['id' => $payment->id, 'status' => 'refunded']);
    }

    private function plan(string $code): SubscriptionPlan
    {
        return SubscriptionPlan::query()->where('code', $code)->firstOrFail();
    }

    private function paidWorkspace(): Tenant
    {
        $tenant = $this->workspace('pro');
        $this->as($tenant, fn () => $this->pay(app(SubscriptionService::class)->renewalInvoice()));

        return $tenant;
    }

    private function pay(SubscriptionInvoice $invoice): void
    {
        $invoice->update(['status' => 'paid', 'paid_at' => now()]);
        app(SubscriptionService::class)->applyPaidInvoice($invoice);
    }

    /** @return array{Tenant, SubscriptionInvoice, string} */
    private function startCheckout(): array
    {
        $tenant = $this->workspace('pro');
        $invoice = $this->as($tenant, function (): SubscriptionInvoice {
            TenantSetting::query()->create(['key' => 'billing_profile', 'value' => ['name' => 'A', 'phone' => '01700000000', 'address' => 'Road 1', 'city' => 'Dhaka', 'postcode' => '1200', 'country' => 'Bangladesh']]);

            return app(SubscriptionService::class)->renewalInvoice();
        });
        Http::fake(['sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/1'])]);
        $this->actingAs($tenant->owner)->post("/billing/invoices/{$invoice->id}/checkout", ['gateway' => 'sslcommerz'])->assertRedirect('https://sandbox.sslcommerz.com/pay/1');
        $reference = '';
        Http::assertSent(function (Request $r) use (&$reference): bool {
            $reference = (string) $r['tran_id'];

            return $r['total_amount'] === '5990.00' && strlen($reference) <= 30;
        });

        return [$tenant, $invoice, $reference];
    }

    private function fakeValidation(string $reference, string $amount): void
    {
        Http::fake(['sandbox.sslcommerz.com/validator/*' => fn (Request $r) => Http::response([
            'status' => 'VALID', 'tran_id' => $reference, 'val_id' => $r['val_id'], 'amount' => $amount, 'currency_type' => 'BDT', 'bank_tran_id' => 'BANK-'.$r['val_id'], 'card_no' => '411111XXXX1111', 'risk_level' => '0',
        ])]);
    }

    /** @return array<string, string> Signed the way the official SDK describes */
    private function ipn(string $reference, string $valId = 'VAL1'): array
    {
        $data = ['amount' => '5990.00', 'status' => 'VALID', 'tran_id' => $reference, 'val_id' => $valId];
        $signed = [...$data, 'store_passwd' => md5('pass')];
        ksort($signed);
        $plain = implode('&', array_map(fn (string $k, string $v): string => "{$k}={$v}", array_keys($signed), $signed));

        return [...$data, 'verify_key' => 'amount,status,tran_id,val_id', 'verify_sign' => md5($plain)];
    }

    private function assertRule(string $code, callable $action): void
    {
        try {
            $action();
        } catch (DomainException $e) {
            $this->assertSame($code, $e->errorCode);

            return;
        }
        $this->fail("Expected the {$code} rule to stop this.");
    }
}
