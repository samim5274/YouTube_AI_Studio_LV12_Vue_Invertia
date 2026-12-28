<?php

declare(strict_types=1);

use App\Tenancy\TenantSchema as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform catalogue.
        Schema::create('ai_providers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code', 40)->unique();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            // Set by an admin once the platform account's plan is known to allow commercial use.
            $t->timestamp('commercial_use_confirmed_at')->nullable();
            $t->string('health_status', 20)->default('unknown');
            $t->string('health_message')->nullable();
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ai_models', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('provider_id')->constrained('ai_providers')->cascadeOnDelete();
            $t->string('code', 100);
            $t->string('capability', 20);
            // Micro-USD per unit: 1M tokens, 1K characters, one image or one second.
            $t->unsignedBigInteger('input_price_micros')->default(0);
            $t->unsignedBigInteger('output_price_micros')->default(0);
            $t->string('price_unit', 20)->default('token');
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['provider_id', 'code', 'capability']);
        });

        Schema::create('tenant_ai_settings', function (Blueprint $t) {
            T::base($t);
            $t->foreignUuid('provider_id')->constrained('ai_providers')->cascadeOnDelete();
            $t->string('mode', 10)->default('platform');
            $t->text('credentials')->nullable();
            $t->string('key_last4', 4)->nullable();
            $t->json('models')->nullable();
            $t->timestamp('commercial_use_confirmed_at')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->unsignedSmallInteger('priority')->default(10);
            $t->string('test_status', 20)->nullable();
            $t->timestamp('last_tested_at')->nullable();
            $t->timestamp('rotated_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'provider_id']);
        });
        Schema::create('ai_prompt_templates', function (Blueprint $t) {
            T::base($t);
            $t->string('key', 60);
            $t->text('instructions');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['tenant_id', 'key']);
        });

        Schema::create('youtube_channels', function (Blueprint $t) {
            T::base($t);
            $t->string('youtube_channel_id', 64)->index();
            $t->string('title');
            $t->string('thumbnail_url', 500)->nullable();
            $t->string('status', 20)->default('connected');
            $t->string('last_error')->nullable();
            $t->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['tenant_id', 'youtube_channel_id']);
        });
        Schema::create('youtube_channel_tokens', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            $t->text('access_token');
            $t->text('refresh_token');
            $t->json('scopes')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->unique('youtube_channel_id');
        });
        Schema::create('voice_profiles', function (Blueprint $t) {
            T::base($t);
            $t->string('name');
            $t->string('provider', 40);
            $t->string('voice_id', 100);
            $t->string('language', 10)->default('en');
            $t->json('settings')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('youtube_channel_settings', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            T::reference($t, 'voice_profile_id', 'voice_profiles', nullable: true);
            $t->string('language', 10)->default('en');
            $t->string('timezone', 64)->default('Asia/Dhaka');
            $t->string('privacy', 10)->default('public');
            $t->string('category_id', 10)->default('27');
            $t->boolean('made_for_kids')->default(false);
            $t->boolean('automation_enabled')->default(false);
            $t->string('visual_mode', 10)->default('image');
            $t->string('visual_style')->nullable();
            $t->boolean('burn_subtitles')->default(true);
            $t->timestamps();
            $t->unique('youtube_channel_id');
        });
        Schema::create('publishing_schedules', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            $t->string('format', 10);
            $t->unsignedTinyInteger('day_of_week')->nullable();
            $t->string('time', 5);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('niches', function (Blueprint $t) {
            T::base($t);
            $t->string('name', 100);
            $t->text('description')->nullable();
            $t->json('keywords')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['tenant_id', 'name']);
        });
        Schema::create('channel_niches', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            T::reference($t, 'niche_id', 'niches');
            $t->timestamp('last_used_at', 6)->nullable();
            $t->timestamps();
            $t->unique(['youtube_channel_id', 'niche_id']);
        });
        Schema::create('content_plans', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            $t->string('title');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('status', 20)->default('active');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('content_topics', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            T::reference($t, 'niche_id', 'niches', nullable: true);
            T::reference($t, 'content_plan_id', 'content_plans', nullable: true);
            $t->string('title');
            $t->text('angle')->nullable();
            $t->string('topic_hash', 64);
            $t->string('format', 10)->default('long');
            $t->unsignedTinyInteger('score')->default(0);
            $t->json('score_breakdown')->nullable();
            $t->date('scheduled_for')->nullable();
            $t->string('status', 20)->default('suggested')->index();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['tenant_id', 'youtube_channel_id', 'topic_hash'], 'content_topics_dedupe_uq');
        });
        Schema::create('topic_researches', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'content_topic_id', 'content_topics');
            $t->text('summary');
            $t->json('key_facts')->nullable();
            $t->string('provider', 40)->nullable();
            $t->string('model', 100)->nullable();
            $t->timestamps();
        });
        Schema::create('research_sources', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'topic_research_id', 'topic_researches');
            $t->string('url', 2000);
            $t->string('title', 500)->nullable();
            $t->boolean('is_valid')->default(false);
            $t->string('validation_note')->nullable();
            $t->timestamp('accessed_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['research_sources', 'topic_researches', 'content_topics', 'content_plans', 'channel_niches', 'niches', 'publishing_schedules', 'youtube_channel_settings', 'voice_profiles', 'youtube_channel_tokens', 'youtube_channels', 'ai_prompt_templates', 'tenant_ai_settings', 'ai_models', 'ai_providers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
