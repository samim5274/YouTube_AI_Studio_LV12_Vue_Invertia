<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireOnboarding;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\RequireSuperAdmin;
use App\Http\Middleware\RequireTokenScope;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'permission' => RequirePermission::class,
            'onboarded' => RequireOnboarding::class,
            'super-admin' => RequireSuperAdmin::class,
            'api-token' => AuthenticateApiToken::class,
            'token-scope' => RequireTokenScope::class,
        ]);
        // The tenant must be known before per-tenant rate limits run and before route models are loaded.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: ResolveTenant::class);
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: AuthenticateApiToken::class);
        // Payment gateways post here from outside; each request is verified with the gateway.
        $middleware->validateCsrfTokens(except: ['billing/webhook/*', 'billing/return/*']);
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(DomainException::class);
        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*', 'mcp') || ($request->expectsJson() && ! $request->hasHeader('X-Inertia'))) {
                return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 422);
            }

            return back()->with('error', $e->getMessage());
        });
    })->create();
