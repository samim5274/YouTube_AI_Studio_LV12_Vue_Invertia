<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Models\CreditTransaction;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\TenantSetting;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\SubscriptionService;
use App\Services\Billing\UsageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class BillingController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions, private readonly PaymentService $payments) {}

    public function index(EntitlementService $entitlements, UsageService $usage): Response
    {
        $subscription = $entitlements->subscription();

        return Inertia::render('Billing/Index', [
            'subscription' => [
                'plan' => self::planData($subscription->plan), 'status' => $subscription->status->value, 'interval' => $subscription->interval,
                'period_end' => $subscription->current_period_end->toIso8601String(), 'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                'cancel_at_period_end' => $subscription->cancel_at_period_end, 'pending_plan' => $subscription->pendingPlan?->name,
            ],
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->get()->map(self::planData(...)),
            'usage' => $usage->currentMonth(),
            'credits' => CreditTransaction::query()->latest('created_at')->latest('id')->limit(30)->get(['id', 'type', 'amount', 'balance_after', 'description', 'created_at']),
            'invoices' => SubscriptionInvoice::query()->with('plan:id,name')->latest()->limit(30)->get()->map(fn (SubscriptionInvoice $i): array => [
                'id' => $i->id, 'number' => $i->number, 'plan' => $i->plan->name, 'status' => $i->status, 'amount_minor' => $i->amount_minor, 'currency' => $i->currency, 'created_at' => $i->created_at->toIso8601String(), 'paid_at' => $i->paid_at?->toIso8601String(),
            ]),
            'payments' => SubscriptionPayment::query()->latest()->limit(30)->get(['id', 'gateway', 'gateway_reference', 'amount_minor', 'refunded_minor', 'currency', 'status', 'paid_at']),
            'gateways' => $this->payments->available(), 'profile' => TenantSetting::query()->where('key', 'billing_profile')->first()?->value,
        ]);
    }

    public function profile(Request $request): RedirectResponse
    {
        $rules = array_fill_keys(PaymentService::PROFILE_FIELDS, ['required', 'string', 'max:120']);
        $rules['phone'] = ['required', 'string', 'regex:/^\+?[0-9 \-]{6,20}$/'];
        TenantSetting::query()->updateOrCreate(['key' => 'billing_profile'], ['value' => $request->validate($rules)]);

        return back()->with('success', 'Billing details saved.');
    }

    public function change(Request $request): RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', 'string'], 'interval' => ['required', 'in:monthly,annual']]);
        $plan = SubscriptionPlan::query()->where('is_active', true)->where('code', $data['plan'])->firstOrFail();
        $invoice = $this->subscriptions->changePlan($plan, $data['interval']);

        return back()->with('success', $invoice ? 'Pay the new invoice to switch plans.' : 'Your plan change is set.');
    }

    public function cancel(): RedirectResponse
    {
        $this->subscriptions->cancel();

        return back()->with('success', 'Your plan will end with the current period.');
    }

    public function resume(): RedirectResponse
    {
        $this->subscriptions->resume();

        return back()->with('success', 'Your plan will continue.');
    }

    public function renew(): RedirectResponse
    {
        $this->subscriptions->renewalInvoice();

        return back()->with('success', 'Your renewal invoice is ready to pay.');
    }

    public function checkout(Request $request, SubscriptionInvoice $invoice): HttpResponse
    {
        $data = $request->validate(['gateway' => ['required', 'string', 'max:30']]);

        return Inertia::location($this->payments->checkout($invoice, $data['gateway'], $request->user()));
    }

    public function manual(Request $request, SubscriptionInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'regex:/^[A-Za-z0-9\-]{4,60}$/']]);
        $this->payments->submitManual($invoice, $data['reference']);

        return back()->with('success', 'Thanks. We will confirm your transfer soon.');
    }

    public function webhook(Request $request, string $gateway): JsonResponse
    {
        try {
            return response()->json(['status' => $this->payments->handleWebhook($gateway, $request)]);
        } catch (DomainException $e) {
            return response()->json(['status' => 'rejected', 'code' => $e->errorCode], 400);
        }
    }

    /** The customer's browser returning. Only the verified webhook changes anything. */
    public function returned(string $gateway, string $result): RedirectResponse
    {
        return redirect()->route('billing.index')->with(...match ($result) {
            'success' => ['success', 'Thank you. Your plan activates as soon as the payment is confirmed.'],
            'cancelled' => ['error', 'The payment was cancelled.'],
            default => ['error', 'The payment did not go through.'],
        });
    }

    /** @return array<string, mixed> */
    public static function planData(SubscriptionPlan $p): array
    {
        return $p->only(['id', 'code', 'name', 'description', 'currency', 'monthly_price_minor', 'annual_price_minor', 'trial_days', 'max_channels', 'max_members', 'daily_video_limit', 'monthly_credits', 'storage_limit_mb', 'max_video_duration_seconds', 'max_concurrent_jobs', 'analytics_access', 'mcp_access', 'allowed_providers', 'features', 'is_active', 'sort_order']);
    }
}
