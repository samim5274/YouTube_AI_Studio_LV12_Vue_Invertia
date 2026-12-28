<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BillingController;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Plans', ['plans' => SubscriptionPlan::query()->orderBy('sort_order')->get()->map(BillingController::planData(...))]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $plan = SubscriptionPlan::query()->create($this->validated($request));
        $audit->record('admin.plan_created', 'subscription_plan', $plan->id, ['code' => $plan->code], 'admin');

        return back()->with('success', 'Plan created.');
    }

    public function update(Request $request, SubscriptionPlan $plan, AuditLogger $audit): RedirectResponse
    {
        $plan->update($this->validated($request, $plan));
        $audit->record('admin.plan_updated', 'subscription_plan', $plan->id, ['changed' => array_keys($plan->getChanges())], 'admin');

        return back()->with('success', 'Plan saved. Limits apply right away.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SubscriptionPlan $plan = null): array
    {
        $count = ['required', 'integer', 'min:0', 'max:1000000000'];

        return $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('subscription_plans')->ignore($plan?->id)], 'name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:500'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'monthly_price_minor' => $count, 'annual_price_minor' => $count, 'trial_days' => ['required', 'integer', 'between:0,90'], 'max_channels' => $count, 'max_members' => ['required', 'integer', 'min:1', 'max:100000'], 'daily_video_limit' => $count,
            'monthly_credits' => $count, 'storage_limit_mb' => $count, 'max_video_duration_seconds' => ['required', 'integer', 'between:15,43200'], 'max_concurrent_jobs' => ['required', 'integer', 'between:1,1000'],
            'analytics_access' => ['required', 'boolean'], 'mcp_access' => ['required', 'boolean'], 'allowed_providers' => ['nullable', 'array'], 'allowed_providers.*' => ['string', Rule::exists('ai_providers', 'code')],
            'features' => ['nullable', 'array'], 'features.*' => ['string', 'max:50'], 'is_active' => ['required', 'boolean'], 'sort_order' => ['required', 'integer', 'between:0,1000'],
        ]);
    }
}
