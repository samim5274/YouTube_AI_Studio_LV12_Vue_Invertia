<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\Billing\SubscriptionService;
use App\Services\Tenancy\TenantResolver;
use App\Services\Tenancy\WorkspaceService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    public function show(Request $request, TenantResolver $resolver, TenantContext $context): Response|RedirectResponse
    {
        $tenant = $resolver->resolve($request, $request->user())?->tenant;
        if ($tenant !== null && $context->run($tenant, fn (): bool => $tenant->subscription()->exists())) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Onboarding/Index', [
            'workspaceName' => $tenant?->name,
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->get()->map(BillingController::planData(...)),
        ]);
    }

    public function workspace(Request $request, WorkspaceService $workspaces): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $workspaces->create($request->user(), $data['name']);

        return redirect()->route('onboarding');
    }

    public function plan(Request $request, SubscriptionService $subscriptions, TenantContext $context): RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', 'string'], 'interval' => ['required', 'in:monthly,annual']]);
        $plan = SubscriptionPlan::query()->where('is_active', true)->where('code', $data['plan'])->firstOrFail();
        $subscription = $subscriptions->subscribe($plan, $data['interval']);
        Tenant::query()->whereKey($context->id())->update(['onboarded_at' => now()]);

        return $subscription->status->allowsUsage()
            ? redirect()->route('dashboard')->with('success', 'Your workspace is ready. Connect a YouTube channel to begin.')
            : redirect()->route('billing.index')->with('success', 'Pay the open invoice to activate your plan.');
    }
}
