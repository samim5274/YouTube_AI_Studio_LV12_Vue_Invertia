<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Models\TenantMember;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $membership = $request->attributes->get('membership');
        abort_unless($membership instanceof TenantMember && $membership->role->can(Permission::from($permission)), 403, 'Your role does not allow this action.');

        return $next($request);
    }
}
