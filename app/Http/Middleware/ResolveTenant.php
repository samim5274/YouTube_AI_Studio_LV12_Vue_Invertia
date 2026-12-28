<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Tenancy\TenantResolver;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Runs before route model binding, so every bound record is already tenant scoped. */
final class ResolveTenant
{
    public function __construct(private readonly TenantResolver $resolver, private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $membership = $this->resolver->resolve($request, $request->user());
        if ($membership?->tenant === null) {
            return $request->expectsJson() && ! $request->hasHeader('X-Inertia') ? abort(403) : redirect()->route('onboarding');
        }
        abort_if($membership->tenant->status === 'suspended', 403, 'This workspace is suspended. Contact support.');

        $this->context->set($membership->tenant);
        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
