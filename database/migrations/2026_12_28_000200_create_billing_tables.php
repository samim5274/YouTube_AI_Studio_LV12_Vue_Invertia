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
        // Platform table. Money is stored in minor units (poisha/cents).
        Schema::create('subscription_plans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code', 40)->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->char('currency', 3)->default('BDT');
            $t->unsignedBigInteger('monthly_price_minor')->default(0);
            $t->unsignedBigInteger('annual_price_minor')->default(0);
            $t->unsignedSmallInteger('trial_days')->default(0);
            $t->unsignedInteger('max_channels');
            $t->unsignedInteger('max_members');
            $t->unsignedInteger('daily_video_limit');
            $t->unsignedBigInteger('monthly_credits');
            $t->unsignedBigInteger('storage_limit_mb');
            $t->unsignedInteger('max_video_duration_seconds');
            $t->unsignedInteger('max_concurrent_jobs');
            $t->boolean('analytics_access')->default(false);
            $t->boolean('mcp_access')->default(false);
            $t->json('allowed_providers')->nullable();
            $t->json('features')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('tenant_subscriptions', function (Blueprint $t) {
            TenantSchema::base($t);
            $t->unique('tenant_id');
            $t->foreignUuid('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $t->foreignUuid('pending_plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $t->string('status', 20)->index();
            $t->string('interval', 10)->default('monthly');
            $t->timestamp('trial_ends_at')->nullable();
            $t->timestamp('current_period_start');
            $t->timestamp('current_period_end')->index();
            $t->timestamp('credits_renew_at')->nullable()->index();
            $t->timestamp('grace_ends_at')->nullable();
            $t->boolean('cancel_at_period_end')->default(false);
            $t->timestamp('canceled_at')->nullable();
            $t->timestamps();
        });

        Schema::create('subscription_items', function (Blueprint $t) {
            TenantSchema::base($t);
            TenantSchema::reference($t, 'subscription_id', 'tenant_subscriptions');
            $t->string('type', 30);
            $t->string('description');
            $t->unsignedInteger('quantity')->default(1);
            $t->unsignedBigInteger('unit_price_minor')->default(0);
            $t->timestamps();
        });

        Schema::create('subscription_invoices', function (Blueprint $t) {
            TenantSchema::base($t);
            TenantSchema::reference($t, 'subscription_id', 'tenant_subscriptions');
            $t->foreignUuid('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $t->string('number', 30)->unique();
            $t->string('purpose', 20);
            $t->string('interval', 10);
            $t->string('status', 20)->default('open')->index();
            $t->char('currency', 3);
            $t->unsignedBigInteger('amount_minor');
            $t->timestamp('due_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $t) {
            TenantSchema::base($t);
            TenantSchema::reference($t, 'invoice_id', 'subscription_invoices');
            $t->string('gateway', 30);
            $t->string('gateway_reference', 120);
            $t->char('currency', 3);
            $t->unsignedBigInteger('amount_minor');
            $t->unsignedBigInteger('refunded_minor')->default(0);
            $t->string('status', 20);
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['gateway', 'gateway_reference']);
        });

        Schema::create('payment_refunds', function (Blueprint $t) {
            TenantSchema::base($t);
            TenantSchema::reference($t, 'payment_id', 'subscription_payments');
            $t->unsignedBigInteger('amount_minor');
            $t->string('reason');
            $t->string('gateway_reference', 120)->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // One row per gateway notification; the unique key makes webhooks idempotent.
        Schema::create('payment_transactions', function (Blueprint $t) {
            TenantSchema::base($t);
            TenantSchema::reference($t, 'invoice_id', 'subscription_invoices');
            $t->string('gateway', 30);
            $t->string('event_id', 150);
            $t->string('status', 20);
            $t->string('failure_reason')->nullable();
            $t->json('payload')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
            $t->unique(['gateway', 'event_id']);
        });

        Schema::create('subscription_events', function (Blueprint $t) {
            TenantSchema::base($t);
            TenantSchema::reference($t, 'subscription_id', 'tenant_subscriptions');
            $t->string('type', 40);
            $t->json('data')->nullable();
            $t->timestamps();
        });

        // Aggregates per metric and period, for limit checks.
        Schema::create('tenant_usage_records', function (Blueprint $t) {
            TenantSchema::base($t);
            $t->string('metric', 40);
            $t->date('period');
            $t->unsignedBigInteger('quantity')->default(0);
            $t->timestamps();
            $t->unique(['tenant_id', 'metric', 'period']);
        });

        // Append-only detail.
        Schema::create('usage_ledger', function (Blueprint $t) {
            TenantSchema::base($t);
            $t->string('metric', 40);
            $t->unsignedBigInteger('quantity');
            $t->uuid('video_project_id')->nullable();
            $t->string('idempotency_key', 150);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'idempotency_key']);
            $t->index(['tenant_id', 'metric', 'created_at']);
        });

        Schema::create('credit_transactions', function (Blueprint $t) {
            TenantSchema::base($t);
            $t->string('type', 20);
            $t->bigInteger('amount');
            $t->bigInteger('balance_after');
            $t->string('idempotency_key', 150);
            $t->uuid('reverses_id')->nullable()->unique();
            $t->uuid('video_project_id')->nullable();
            $t->string('description')->nullable();
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'idempotency_key']);
            $t->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['credit_transactions', 'usage_ledger', 'tenant_usage_records', 'subscription_events', 'payment_transactions', 'payment_refunds', 'subscription_payments', 'subscription_invoices', 'subscription_items', 'tenant_subscriptions', 'subscription_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
