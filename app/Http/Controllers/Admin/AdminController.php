<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectController;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\AuditLog;
use App\Models\PaymentTransaction;
use App\Models\PipelineStage;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPayment;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Models\VideoProject;
use App\Models\VideoPublication;
use App\Services\AuditLogger;
use App\Services\Billing\CreditService;
use App\Services\Billing\PaymentService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Platform administration. Shows totals and account data; customer content stays
 * hidden unless that workspace has granted time-limited support access.
 */
class AdminController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function dashboard(): Response
    {
        return Inertia::render('Admin/Dashboard', $this->context->runAsPlatform(function (): array {
            $month = now()->startOfMonth();
            $revenue = TenantSubscription::query()->with('plan')->whereIn('status', ['active', 'past_due'])->get()->groupBy(fn ($s): string => $s->plan->currency)
                ->map(fn ($group): int => (int) $group->sum(fn ($s): float => $s->interval === 'annual' ? $s->plan->annual_price_minor / 12 : $s->plan->monthly_price_minor));

            return [
                'stats' => [
                    'users' => User::query()->count(), 'tenants' => Tenant::query()->count(),
                    'active_subscriptions' => TenantSubscription::query()->whereIn('status', ['active', 'trialing', 'past_due'])->count(), 'expired_subscriptions' => TenantSubscription::query()->where('status', 'expired')->count(),
                    'published_videos' => VideoPublication::query()->where('status', 'published')->count(), 'running_jobs' => PipelineStage::query()->where('status', 'running')->count(),
                    'queued_jobs' => PipelineStage::query()->where('status', 'queued')->count(), 'failed_jobs' => PipelineStage::query()->where('status', 'failed')->count(),
                    'pending_payments' => PaymentTransaction::query()->where('status', 'pending_review')->count(),
                ],
                'mrr' => $revenue,
                // Customer keys are billed to the customer, so only platform keys count as cost.
                'ai_cost_micros' => (int) AiUsageLog::query()->where('mode', 'platform')->where('created_at', '>=', $month)->sum('cost_micros'),
                'cost_by_provider' => AiUsageLog::query()->where('mode', 'platform')->where('created_at', '>=', $month)->groupBy('provider')->selectRaw('provider, sum(cost_micros) as cost, count(*) as calls, sum(case when success then 0 else 1 end) as failures')->toBase()->get(),
                'providers' => AiProvider::query()->orderBy('name')->get(['id', 'name', 'code', 'health_status', 'health_message', 'last_checked_at']),
                'failures' => PipelineStage::query()->with('tenant:id,name')->where('status', 'failed')->latest('updated_at')->limit(15)->get()
                    ->map(fn (PipelineStage $s): array => ['id' => $s->id, 'tenant' => $s->tenant?->name, 'stage' => $s->stage->value, 'at' => $s->updated_at?->toIso8601String()]),
                'health' => $this->health(),
            ];
        }));
    }

    public function users(Request $request): Response
    {
        $search = (string) $request->query('search', '');

        return Inertia::render('Admin/Users', ['search' => $search, 'users' => User::query()->withCount('memberships')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))->latest()->paginate(30)->withQueryString()
            ->through(fn (User $u): array => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'verified' => $u->hasVerifiedEmail(), 'two_factor' => $u->two_factor_confirmed_at !== null, 'admin' => $u->is_super_admin, 'workspaces' => $u->memberships_count, 'last_login_at' => $u->last_login_at?->toIso8601String(), 'deletion_requested_at' => $u->deletion_requested_at?->toIso8601String()])]);
    }

    public function tenants(Request $request): Response
    {
        $search = (string) $request->query('search', '');

        return Inertia::render('Admin/Tenants', $this->context->runAsPlatform(fn (): array => ['search' => $search, 'tenants' => Tenant::query()->with(['owner:id,name,email', 'subscription.plan'])->withCount('members')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))->latest()->paginate(30)->withQueryString()
            ->through(fn (Tenant $t): array => ['id' => $t->id, 'name' => $t->name, 'owner' => $t->owner->email, 'status' => $t->status, 'credits' => $t->credit_balance, 'members' => $t->members_count, 'plan' => $t->subscription?->plan->name, 'subscription' => $t->subscription?->status->value])]));
    }

    public function tenant(Tenant $tenant): Response
    {
        return $this->context->run($tenant, function () use ($tenant): Response {
            $grant = SupportAccessGrant::query()->whereNull('revoked_at')->where('expires_at', '>', now())->latest()->first();
            if ($grant !== null) {
                $this->audit->record('support.content_viewed', 'support_grant', $grant->id, actor: 'admin');
            }
            $subscription = $tenant->subscription()->with('plan')->first();

            return Inertia::render('Admin/Tenant', [
                'tenant' => ['id' => $tenant->id, 'name' => $tenant->name, 'status' => $tenant->status, 'credits' => $tenant->credit_balance, 'owner' => $tenant->owner->email, 'plan' => $subscription?->plan->name, 'subscription' => $subscription?->status->value, 'period_end' => $subscription?->current_period_end->toIso8601String()],
                'counts' => ['projects' => VideoProject::query()->count(), 'published' => VideoPublication::query()->where('status', 'published')->count()],
                'grant' => $grant?->only(['reason', 'expires_at']),
                'projects' => $grant === null ? null : VideoProject::query()->with(['channel:id,title', 'stages'])->latest()->limit(50)->get()->map(ProjectController::row(...)),
            ]);
        });
    }

    public function updateTenant(Request $request, Tenant $tenant, CreditService $credits): RedirectResponse
    {
        $data = $request->validate(['status' => ['sometimes', 'in:active,suspended'], 'credits' => ['sometimes', 'integer', 'between:1,1000000'], 'reason' => ['required', 'string', 'max:200'], 'request_id' => ['required_with:credits', 'uuid']]);
        $this->context->run($tenant, function () use ($tenant, $data, $credits): void {
            if (isset($data['status'])) {
                $tenant->update(['status' => $data['status']]);
            }
            if (isset($data['credits'])) {
                $credits->grant((int) $data['credits'], 'admin:'.$data['request_id'], 'Added by support: '.$data['reason'], 'adjustment');
            }
            $this->audit->record('admin.tenant_updated', 'tenant', $tenant->id, $data, 'admin');
        });

        return back()->with('success', 'Workspace updated.');
    }

    public function payments(): Response
    {
        return Inertia::render('Admin/Payments', $this->context->runAsPlatform(fn (): array => [
            'transactions' => PaymentTransaction::query()->with(['tenant:id,name', 'invoice'])->where('status', '!=', 'initiated')->latest()->paginate(30)->through(fn (PaymentTransaction $t): array => [
                'id' => $t->id, 'tenant' => $t->tenant?->name, 'gateway' => $t->gateway, 'status' => $t->status, 'reason' => $t->failure_reason, 'reference' => $t->payload['reference'] ?? $t->payload['bank_tran_id'] ?? null, 'invoice' => $t->invoice?->number, 'amount_minor' => $t->invoice?->amount_minor, 'currency' => $t->invoice?->currency, 'at' => $t->created_at?->toIso8601String(),
            ]),
            'payments' => SubscriptionPayment::query()->with(['tenant:id,name', 'invoice:id,tenant_id,number'])->latest()->limit(30)->get()->map(fn (SubscriptionPayment $p): array => [
                ...$p->only(['id', 'gateway', 'gateway_reference', 'amount_minor', 'refunded_minor', 'currency', 'status']), 'tenant' => $p->tenant?->name, 'invoice' => $p->invoice?->number,
            ]),
        ]));
    }

    public function reviewPayment(Request $request, string $transaction, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean']]);
        $record = $this->context->runAsPlatform(fn () => PaymentTransaction::query()->with('tenant')->findOrFail($transaction));
        $this->context->run($record->tenant, fn () => $payments->review($record, (bool) $data['approve']));

        return back()->with('success', 'Payment reviewed.');
    }

    public function refund(Request $request, string $payment, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['amount_minor' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:200'], 'reference' => ['nullable', 'string', 'max:120']]);
        $record = $this->context->runAsPlatform(fn () => SubscriptionPayment::query()->with('tenant')->findOrFail($payment));
        $this->context->run($record->tenant, fn () => $payments->recordRefund($record, (int) $data['amount_minor'], $data['reason'], $data['reference'] ?? null, $request->user()));

        return back()->with('success', 'Refund recorded.');
    }

    public function settings(): Response
    {
        return Inertia::render('Admin/Settings', [
            'creditCosts' => [...config('automation.credit_costs'), ...PlatformSetting::read('credit_costs', [])],
            'providers' => AiProvider::query()->with('models')->orderBy('name')->get()->map(fn (AiProvider $p): array => [
                ...$p->only(['id', 'code', 'name', 'is_active', 'health_status', 'health_message']), 'configured' => filled(config('services.ai.'.$p->code)), 'commercial_use' => $p->commercial_use_confirmed_at !== null,
                'models' => $p->models->map->only(['id', 'code', 'capability', 'input_price_micros', 'output_price_micros', 'price_unit', 'is_active', 'is_default'])->values(),
            ]),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $keys = array_keys(config('automation.credit_costs'));
        $data = $request->validate(['credit_costs' => ['required', 'array:'.implode(',', $keys)], 'credit_costs.*' => ['required', 'integer', 'between:0,100000']]);
        PlatformSetting::query()->updateOrCreate(['key' => 'credit_costs'], ['value' => array_map(intval(...), $data['credit_costs'])]);
        $this->audit->record('admin.credit_costs_updated', metadata: $data, actor: 'admin');

        return back()->with('success', 'Credit prices saved.');
    }

    public function updateProvider(Request $request, AiProvider $provider): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'], 'commercial_use' => ['required', 'boolean'], 'models' => ['array'], 'models.*.id' => ['required', Rule::exists('ai_models', 'id')->where('provider_id', $provider->id)],
            'models.*.code' => ['required', 'string', 'max:100'], 'models.*.input_price_micros' => ['required', 'integer', 'min:0'], 'models.*.output_price_micros' => ['required', 'integer', 'min:0'], 'models.*.is_active' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($provider, $data): void {
            $provider->update(['is_active' => $data['is_active'], 'commercial_use_confirmed_at' => $data['commercial_use'] ? ($provider->commercial_use_confirmed_at ?? now()) : null]);
            foreach ($data['models'] ?? [] as $model) {
                $provider->models()->whereKey($model['id'])->update(collect($model)->only(['code', 'input_price_micros', 'output_price_micros', 'is_active'])->all());
            }
        });
        $this->audit->record('admin.provider_updated', 'ai_provider', $provider->id, ['active' => $data['is_active'], 'commercial_use' => $data['commercial_use']], 'admin');

        return back()->with('success', "{$provider->name} saved.");
    }

    public function audit(): Response
    {
        return Inertia::render('Admin/Audit', ['logs' => AuditLog::query()->with('user:id,name')->latest('created_at')->paginate(50)
            ->through(fn (AuditLog $l): array => ['id' => $l->id, 'tenant_id' => $l->tenant_id, 'action' => $l->action, 'user' => $l->user?->name, 'actor' => $l->actor_type, 'ip' => $l->ip_address, 'at' => $l->created_at->toIso8601String()])]);
    }

    /** @return array<string, bool> */
    private function health(): array
    {
        $check = function (callable $test): bool {
            try {
                return (bool) $test();
            } catch (Throwable) {
                return false;
            }
        };

        return [
            'database' => $check(fn () => DB::select('select 1')), 'redis' => $check(fn () => Redis::connection()->ping()),
            'ffmpeg' => $check(fn () => Process::timeout(5)->run([config('automation.ffmpeg'), '-version'])->successful()),
            'disk_space' => $check(fn () => disk_free_space(storage_path()) > 5 * 1024 ** 3),
        ];
    }
}
