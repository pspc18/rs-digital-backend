<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publishing_jobs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('social_account_id')->constrained()->cascadeOnDelete();
            $table->string('idempotency_key', 128)->unique();
            $table->string('status', 24)->default('queued')->index(); // queued | publishing | published | failed | cancelled
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('scheduled_for')->nullable()->index();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('published_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publishing_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('social_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->string('platform_post_id', 160)->index();
            $table->string('permalink', 512)->nullable();
            $table->longText('metrics')->nullable();
            $table->timestamp('published_at');
            $table->timestamps();
        });

        Schema::create('scheduled_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->timestamp('scheduled_for')->index();
            $table->string('timezone', 64)->default('UTC');
            $table->string('status', 24)->default('pending')->index(); // pending | dispatched | cancelled
            $table->timestamps();
        });

        Schema::create('social_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('published_post_id')->constrained()->cascadeOnDelete();
            $table->string('platform_comment_id', 160)->unique();
            $table->string('author_name', 160)->nullable();
            $table->text('message');
            $table->timestamp('commented_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->index();
            $table->string('event_type', 80)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->longText('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 64)->index();
            $table->string('title', 200);
            $table->text('body');
            $table->longText('data')->nullable();
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('push_enabled')->default(true);
            $table->boolean('generation_alerts')->default(true);
            $table->boolean('approval_alerts')->default(true);
            $table->boolean('publishing_alerts')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('plan_code', 40)->default('starter'); // starter | growth | pro | enterprise
            $table->string('status', 24)->default('active')->index(); // active | past_due | cancelled | trialing
            $table->unsignedInteger('monthly_ai_credits')->default(100);
            $table->unsignedInteger('used_ai_credits')->default(0);
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamps();
        });

        Schema::create('usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('resource_type', 40)->index(); // ai_text | ai_poster | ai_video | ai_voice
            $table->unsignedInteger('units')->default(1);
            $table->foreignId('generation_job_id')->nullable()->constrained('generation_jobs')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_provider_configs', function (Blueprint $table) {
            $table->id();
            $table->string('provider_key', 64);
            $table->string('capability', 24); // text | image | video | voice
            $table->boolean('is_enabled')->default(true);
            $table->unsignedSmallInteger('priority')->default(10);
            $table->text('config_encrypted')->nullable();
            $table->timestamps();

            $table->unique(['provider_key', 'capability']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100)->index();
            $table->string('auditable_type', 120)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('ai_provider_configs');
        Schema::dropIfExists('usage_logs');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('social_comments');
        Schema::dropIfExists('scheduled_posts');
        Schema::dropIfExists('published_posts');
        Schema::dropIfExists('publishing_jobs');
    }
};
