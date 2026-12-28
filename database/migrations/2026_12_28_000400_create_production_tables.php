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
        Schema::create('automation_settings', function (Blueprint $t) {
            T::base($t);
            $t->unique('tenant_id');
            $t->boolean('enabled')->default(false);
            $t->unsignedSmallInteger('daily_video_target')->default(3);
            $t->unsignedSmallInteger('long_form_target')->default(1);
            $t->unsignedSmallInteger('shorts_target')->default(2);
            $t->unsignedInteger('daily_credit_budget')->nullable();
            $t->boolean('auto_publish')->default(true);
            $t->string('timezone', 64)->default('Asia/Dhaka');
            $t->string('paused_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('video_projects', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            T::reference($t, 'niche_id', 'niches', nullable: true);
            T::reference($t, 'content_topic_id', 'content_topics', nullable: true);
            $t->string('title');
            $t->string('format', 10);
            $t->string('status', 20)->default('draft');
            $t->string('current_stage', 20)->nullable();
            $t->string('stop_after', 20)->nullable();
            $t->boolean('auto_publish')->default(true);
            $t->unsignedInteger('target_duration_seconds');
            $t->string('language', 10)->default('en');
            $t->timestamp('scheduled_publish_at')->nullable();
            $t->string('failure_code', 60)->nullable();
            $t->text('failure_message')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['tenant_id', 'status']);
        });

        Schema::create('automation_runs', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            T::reference($t, 'video_project_id', 'video_projects', nullable: true);
            $t->date('run_date');
            $t->string('slot', 20);
            $t->string('status', 20);
            $t->string('note')->nullable();
            $t->timestamps();
            // Overlapping schedulers cannot create the same slot twice.
            $t->unique(['tenant_id', 'run_date', 'slot']);
        });

        Schema::create('pipeline_stages', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects');
            $t->string('stage', 20);
            $t->string('status', 20)->default('queued');
            $t->unsignedInteger('run')->default(1);
            $t->unsignedInteger('attempts')->default(0);
            $t->unsignedTinyInteger('progress')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('heartbeat_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['video_project_id', 'stage']);
            $t->index(['status', 'heartbeat_at']);
        });

        Schema::create('workflow_logs', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects');
            $t->string('stage', 20);
            $t->string('level', 10);
            $t->text('message');
            $t->timestamp('created_at');
        });

        Schema::create('video_scripts', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects');
            $t->unsignedInteger('current_version')->default(0);
            $t->timestamps();
            $t->unique('video_project_id');
        });
        Schema::create('video_script_versions', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_script_id', 'video_scripts');
            $t->unsignedInteger('version');
            $t->string('title');
            $t->longText('full_text');
            $t->json('scenes');
            $t->json('claims')->nullable();
            $t->string('content_hash', 64);
            $t->string('origin', 10)->default('ai');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['video_script_id', 'version']);
            $t->index(['tenant_id', 'content_hash']);
        });

        Schema::create('video_assets', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects');
            $t->string('kind', 20);
            $t->string('disk', 30);
            $t->string('path', 500);
            $t->string('mime', 100);
            $t->unsignedBigInteger('bytes');
            $t->string('checksum', 64);
            $t->string('source', 20);
            $t->string('provider', 40)->nullable();
            $t->string('model', 100)->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('asset_licenses', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_asset_id', 'video_assets');
            $t->string('license_type', 40);
            $t->string('source_reference', 500)->nullable();
            $t->string('terms_url', 500)->nullable();
            $t->boolean('commercial_use')->default(false);
            $t->foreignId('attested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique('video_asset_id');
        });
        Schema::create('video_scenes', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects');
            T::reference($t, 'script_version_id', 'video_script_versions');
            T::reference($t, 'voice_asset_id', 'video_assets', nullable: true);
            T::reference($t, 'visual_asset_id', 'video_assets', nullable: true);
            $t->unsignedSmallInteger('position');
            $t->text('narration');
            $t->text('visual_prompt');
            $t->unsignedInteger('duration_ms')->nullable();
            $t->timestamps();
            $t->unique(['script_version_id', 'position']);
        });
        Schema::create('voice_generations', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_scene_id', 'video_scenes');
            T::reference($t, 'voice_profile_id', 'voice_profiles');
            T::reference($t, 'video_asset_id', 'video_assets');
            $t->unsignedInteger('characters');
            $t->timestamps();
        });
        Schema::create('video_render_jobs', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects');
            T::reference($t, 'video_asset_id', 'video_assets', nullable: true);
            $t->string('status', 20);
            $t->unsignedTinyInteger('progress')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });
        Schema::create('video_metadata', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects');
            $t->string('title', 100);
            $t->text('description');
            $t->json('tags')->nullable();
            $t->string('category_id', 10);
            $t->boolean('contains_synthetic_media')->default(true);
            $t->timestamps();
            $t->unique('video_project_id');
        });
        Schema::create('video_publications', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects');
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            $t->string('status', 20)->index();
            $t->string('youtube_video_id', 32)->nullable()->unique();
            $t->text('upload_session')->nullable();
            $t->boolean('bytes_sent')->default(false);
            $t->string('render_checksum', 64)->nullable();
            $t->string('privacy', 10);
            $t->boolean('thumbnail_set')->default(false);
            $t->timestamp('publish_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->string('last_error', 500)->nullable();
            $t->timestamps();
            // One publication per project, ever: the last line against double uploads.
            $t->unique('video_project_id');
        });

        foreach (['content_reviews', 'copyright_checks', 'quality_checks'] as $name) {
            Schema::create($name, function (Blueprint $t) {
                T::base($t);
                T::reference($t, 'video_project_id', 'video_projects');
                $t->string('check', 40);
                $t->string('result', 20);
                $t->json('details')->nullable();
                // Fingerprint of the exact content checked; stale results never count.
                $t->string('fingerprint', 64);
                $t->timestamps();
                $t->unique(['video_project_id', 'check']);
            });
        }

        Schema::create('ai_usage_logs', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_project_id', 'video_projects', nullable: true);
            $t->string('provider', 40);
            $t->string('model', 100);
            $t->string('capability', 20);
            $t->string('mode', 10);
            $t->unsignedBigInteger('input_units')->default(0);
            $t->unsignedBigInteger('output_units')->default(0);
            $t->unsignedBigInteger('cost_micros')->default(0);
            $t->boolean('success');
            $t->string('error_code', 60)->nullable();
            $t->unsignedInteger('latency_ms')->default(0);
            $t->timestamp('created_at')->index();
        });

        Schema::create('channel_analytics', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'youtube_channel_id', 'youtube_channels');
            $t->date('date');
            $t->unsignedBigInteger('views')->default(0);
            $t->unsignedBigInteger('minutes_watched')->default(0);
            $t->unsignedInteger('average_view_seconds')->default(0);
            $t->unsignedInteger('subscribers_gained')->default(0);
            $t->unsignedInteger('subscribers_lost')->default(0);
            $t->timestamps();
            $t->unique(['youtube_channel_id', 'date']);
        });
        Schema::create('video_analytics', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'video_publication_id', 'video_publications');
            $t->date('date');
            $t->unsignedBigInteger('views')->default(0);
            $t->unsignedBigInteger('minutes_watched')->default(0);
            $t->unsignedInteger('average_view_seconds')->default(0);
            $t->timestamps();
            $t->unique(['video_publication_id', 'date']);
        });

        Schema::create('mcp_clients', function (Blueprint $t) {
            T::base($t);
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('name', 100);
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('mcp_access_tokens', function (Blueprint $t) {
            T::base($t);
            T::reference($t, 'mcp_client_id', 'mcp_clients');
            $t->string('token_hash', 64)->unique();
            $t->string('token_prefix', 12);
            $t->json('scopes');
            $t->timestamp('expires_at');
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['mcp_access_tokens', 'mcp_clients', 'video_analytics', 'channel_analytics', 'ai_usage_logs', 'quality_checks', 'copyright_checks', 'content_reviews', 'video_publications', 'video_metadata', 'video_render_jobs', 'voice_generations', 'video_scenes', 'asset_licenses', 'video_assets', 'video_script_versions', 'video_scripts', 'workflow_logs', 'pipeline_stages', 'automation_runs', 'video_projects', 'automation_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
