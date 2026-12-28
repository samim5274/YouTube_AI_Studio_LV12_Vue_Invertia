<?php

namespace App\Providers;

use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped, so queue workers and Octane start each job or request without a tenant.
        $this->app->scoped(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Password::defaults(fn () => $this->app->isProduction() ? Password::min(10)->uncompromised() : Password::min(8));
        if (filled(config('automation.trusted_proxies'))) {
            TrustProxies::at(explode(',', (string) config('automation.trusted_proxies')));
        }
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Limits are per workspace, so one customer cannot use up another's allowance.
        RateLimiter::for('tenant-api', fn (Request $r) => Limit::perMinute(60)->by('tenant:'.(app(TenantContext::class)->has() ? app(TenantContext::class)->id() : $r->ip())));
        RateLimiter::for('ai-actions', fn (Request $r) => Limit::perMinute(20)->by('ai:'.(app(TenantContext::class)->has() ? app(TenantContext::class)->id() : $r->ip())));
    }
}
