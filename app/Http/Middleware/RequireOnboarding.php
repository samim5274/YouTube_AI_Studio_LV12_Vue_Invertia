<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Billing\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sends a workspace without a plan back to onboarding. Expired plans still reach the app and billing. */
final class RequireOnboarding
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->entitlements->subscription() === null ? redirect()->route('onboarding') : $next($request);
    }
}
