<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TenantRole;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Identity record: always reach it through a tenant or a user relation. */
class TenantMember extends PlatformModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => TenantRole::class];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
