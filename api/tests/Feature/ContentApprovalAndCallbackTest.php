<?php

namespace Tests\Feature;

use App\Enums\BusinessRole;
use App\Enums\ContentStatus;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\ContentItem;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AiEngineClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContentApprovalAndCallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_hmac_callback_completes_job_and_requires_approval_before_schedule(): void
    {
        config(['saas.ai.internal_secret' => 'test-secret-key']);

        $owner = User::create(['phone_e164' => '+15551110001', 'status' => 'active']);
        $editor = User::create(['phone_e164' => '+15551110002', 'status' => 'active']);

        $business = Business::create([
            'owner_user_id' => $owner->id,
            'name' => 'Apex Gym',
            'slug' => 'apex-gym',
            'category' => 'Fitness',
        ]);
        BusinessMember::create(['business_id' => $business->id, 'user_id' => $editor->id, 'role' => BusinessRole::Editor]);

        $job = GenerationJob::create([
            'business_id' => $business->id,
            'user_id' => $owner->id,
            'job_type' => 'text',
            'queue' => 'ai-text',
            'status' => 'queued',
            'idempotency_key' => 'idem-test-1',
            'input_payload' => ['business_name' => 'Apex Gym'],
        ]);

        $content = ContentItem::create([
            'business_id' => $business->id,
            'created_by' => $owner->id,
            'generation_job_id' => $job->id,
            'title' => 'New Year Membership',
            'content_type' => 'post',
            'status' => ContentStatus::Generating,
        ]);

        $callbackBody = json_encode([
            'job_uuid' => $job->uuid,
            'status' => 'completed',
            'progress' => 100,
            'output' => [
                'caption' => 'Join Apex Gym today!',
                'hashtags' => ['#ApexGym', '#Fitness'],
            ],
        ]);

        // Unsigned callback rejected
        $this->postJson('/api/v1/internal/ai/callback', json_decode($callbackBody, true))
            ->assertStatus(401);

        // Signed callback succeeds
        $sig = app(AiEngineClient::class)->signPayload($callbackBody);
        $this->call('POST', '/api/v1/internal/ai/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_INTERNAL_SIGNATURE' => $sig,
        ], $callbackBody)->assertOk();

        $content->refresh();
        $this->assertEquals(ContentStatus::PendingApproval, $content->status);

        // Cannot schedule before approval
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/businesses/{$business->uuid}/content/{$content->uuid}/schedule", [
            'scheduled_for' => now()->addDay()->toIso8601String(),
        ])->assertStatus(422);

        // Editor cannot approve
        Sanctum::actingAs($editor);
        $this->postJson("/api/v1/businesses/{$business->uuid}/content/{$content->uuid}/approve")
            ->assertForbidden();

        // Owner approves
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/businesses/{$business->uuid}/content/{$content->uuid}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // Editing after approval resets status to pending_approval
        $this->putJson("/api/v1/businesses/{$business->uuid}/content/{$content->uuid}", [
            'caption' => 'Edited caption after approval',
        ])->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');
    }
}
