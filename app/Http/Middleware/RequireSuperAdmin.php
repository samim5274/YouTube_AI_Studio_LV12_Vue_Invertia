<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->is_super_admin === true, 404);
        if (app()->isProduction() && $user->two_factor_confirmed_at === null) {
            return redirect()->route('settings.security')->with('error', 'Turn on two-factor authentication to use the admin panel.');
        }

        return $next($request);
    }
}
