<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Schema\Blueprint;

/**
 * Migration helpers. Child rows reference parents by (tenant_id, parent_id), so
 * the database itself refuses a row that points at another tenant's record.
 */
final class TenantSchema
{
    public static function base(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
        $table->unique(['tenant_id', 'id'], $table->getTable().'_tenant_uq');
    }

    public static function reference(Blueprint $table, string $column, string $parent, bool $nullable = false): void
    {
        $table->uuid($column)->nullable($nullable);
        $table->foreign(['tenant_id', $column], $table->getTable().'_'.$column.'_tfk')
            ->references(['tenant_id', 'id'])->on($parent)->cascadeOnDelete();
    }
}
