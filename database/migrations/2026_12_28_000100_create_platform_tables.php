<?php

declare(strict_types=1);

use App\Tenancy\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->boolean('is_super_admin')->default(false);
            $t->uuid('current_tenant_id')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->timestamp('deletion_requested_at')->nullable();
        });

        Schema::create('tenants', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('slug')->unique();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('status', 20)->default('active')->index();
            $t->bigInteger('credit_balance')->default(0);
            $t->timestamp('onboarded_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        // Identity tables: they decide which tenant a user may enter, so they are
        // read before a tenant context exists and carry no global scope.
        Schema::create('tenant_members', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('role', 20);
            $t->timestamps();
            $t->unique(['tenant_id', 'user_id']);
        });

        Schema::create('tenant_invitations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->string('email')->index();
            $t->string('role', 20);
            $t->string('token_hash', 64)->unique();
            $t->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('tenant_domains', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->string('domain')->unique();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });

        Schema::create('tenant_settings', function (Blueprint $t) {
            TenantSchema::base($t);
            $t->string('key', 100);
            $t->json('value')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'key']);
        });

        Schema::create('support_access_grants', function (Blueprint $t) {
            TenantSchema::base($t);
            $t->foreignId('granted_by')->constrained('users')->cascadeOnDelete();
            $t->string('reason');
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });

        // Platform tables.
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('actor_type', 20)->default('user');
            $t->string('action', 100);
            $t->string('subject_type', 60)->nullable();
            $t->string('subject_id', 60)->nullable();
            $t->json('metadata')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at')->index();
            $t->index(['tenant_id', 'created_at']);
        });

        Schema::create('login_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('event', 20);
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at')->index();
        });

        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key', 100)->primary();
            $t->json('value')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['platform_settings', 'login_activities', 'audit_logs', 'support_access_grants', 'tenant_settings', 'tenant_domains', 'tenant_invitations', 'tenant_members', 'tenants'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'is_super_admin', 'current_tenant_id', 'last_login_at', 'deletion_requested_at']));
    }
};
