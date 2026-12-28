<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends PlatformModel
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['credit_balance' => 'integer', 'onboarded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<TenantMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(TenantMember::class);
    }

    /** @return HasMany<TenantInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(TenantInvitation::class);
    }

    /** @return HasOne<TenantSubscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(TenantSubscription::class);
    }
}
