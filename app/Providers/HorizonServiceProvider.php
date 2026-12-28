<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (User $user): bool => $user->is_super_admin);
    }

    /** Horizon opens itself to everyone in the local environment by default; keep it closed there too. */
    protected function authorization(): void
    {
        $this->gate();
        Horizon::auth(fn ($request): bool => $request->user()?->is_super_admin === true);
    }
}
