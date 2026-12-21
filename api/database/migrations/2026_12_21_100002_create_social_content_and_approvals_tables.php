<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32)->default('meta'); // meta
            $table->string('platform', 32)->index(); // facebook_page | instagram_business
            $table->string('platform_account_id', 128);
            $table->string('account_name', 160);
            $table->text('access_token_encrypted');
            $table->timestamp('token_expires_at')->nullable()->index();
            $table->string('status', 24)->default('connected')->index(); // connected | expired | revoked | ineligible
            $table->text('eligibility_notes')->nullable();
            $table->longText('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['business_id', 'platform', 'platform_account_id'], 'social_biz_plat_acc_unique');
        });

        Schema::create('social_account_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_account_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 100);
            $table->string('status', 24)->default('granted'); // granted | declined | missing
            $table->timestamps();

            $table->unique(['social_account_id', 'permission']);
        });

        Schema::create('generation_jobs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('job_type', 32)->index(); // text | poster | video | voiceover | subtitles | resize
            $table->string('queue', 40)->index();
            $table->string('provider', 64)->nullable();
            $table->string('status', 24)->default('queued')->index(); // queued | processing | completed | failed | cancelled
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('idempotency_key', 128)->unique();
            $table->longText('input_payload');
            $table->longText('output_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });

        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('generation_job_id')->nullable()->constrained('generation_jobs')->nullOnDelete();
            $table->string('title', 200);
            $table->string('content_type', 24)->default('post')->index(); // post | poster | reel | story
            $table->string('status', 24)->default('draft')->index();
            // Statuses: draft, generating, generated, pending_approval, approved, rejected, scheduled, publishing, published, failed, cancelled
            $table->unsignedBigInteger('current_version_id')->nullable()->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'status']);
        });

        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->text('caption')->nullable();
            $table->longText('hashtags')->nullable();
            $table->text('script_text')->nullable();
            $table->longText('metadata')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['content_item_id', 'version_number']);
        });

        Schema::create('content_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->string('role', 24)->default('primary'); // primary | thumbnail | voiceover | subtitle
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('content_platforms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('social_account_id')->constrained('social_accounts')->cascadeOnDelete();
            $table->string('platform', 32); // facebook_page | instagram_business
            $table->string('placement', 24)->default('feed'); // feed | reel | story
            $table->timestamps();

            $table->unique(['content_item_id', 'social_account_id', 'placement'], 'content_plat_acc_place_unique');
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_version_id')->constrained('content_versions')->cascadeOnDelete();
            $table->foreignId('reviewer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 20)->index(); // approved | rejected
            $table->text('notes')->nullable();
            $table->longText('selected_platforms')->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();

            $table->index(['content_item_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('content_platforms');
        Schema::dropIfExists('content_media');
        Schema::dropIfExists('content_versions');
        Schema::dropIfExists('content_items');
        Schema::dropIfExists('generation_jobs');
        Schema::dropIfExists('social_account_permissions');
        Schema::dropIfExists('social_accounts');
    }
};
