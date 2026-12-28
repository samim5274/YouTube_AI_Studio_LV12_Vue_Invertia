<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\ApiTokenService;
use App\Services\Tenancy\TenantAuthorizationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireTokenScope
{
    public function __construct(private readonly TenantAuthorizationService $authorization) {}

    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $token = $request->attributes->get('api_token');
        abort_unless(in_array($scope, $token->scopes ?? [], true), 403, "This token lacks the {$scope} scope.");
        $this->authorization->authorize($request->user(), ApiTokenService::SCOPES[$scope]);

        return $next($request);
    }
}
