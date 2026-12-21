<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Jobs\PublishContentJob;
use App\Models\Approval;
use App\Models\Business;
use App\Models\ContentItem;
use App\Models\ContentPlatform;
use App\Models\ContentVersion;
use App\Models\PublishingJob;
use App\Models\ScheduledPost;
use App\Services\AuditService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ContentController extends Controller
{
    public function __construct(private readonly AuditService $auditService) {}

    public function index(Business $business): JsonResponse
    {
        Gate::authorize('view', $business);

        $items = $business->contentItems()
            ->with('currentVersion')
            ->latest()
            ->get();

        return ApiResponse::success($items);
    }

    public function show(Business $business, ContentItem $content): JsonResponse
    {
        Gate::authorize('view', $business);
        abort_if((int) $content->business_id !== (int) $business->id, 404);

        $content->load(['currentVersion', 'versions', 'mediaAssets', 'approvals.reviewer:id,uuid,name', 'platforms.socialAccount']);

        $jobError = null;
        if ($content->generation_job_id) {
            $jobError = \App\Models\GenerationJob::where('id', $content->generation_job_id)->value('error_message');
        }

        $ttl = now()->addMinutes((int) config('saas.media.signed_url_ttl_minutes', 30));
        $mediaUrls = $content->mediaAssets->map(function ($asset) use ($ttl) {
            return [
                'uuid' => $asset->uuid,
                'type' => $asset->type,
                'role' => $asset->pivot->role,
                'url' => MediaController::resolveSignedUrl($asset, $ttl),
            ];
        });

        $payload = $content->toArray();
        $payload['media_urls'] = $mediaUrls;
        $payload['error_message'] = $jobError;

        return ApiResponse::success($payload);
    }

    public function update(Request $request, Business $business, ContentItem $content): JsonResponse
    {
        Gate::authorize('editContent', $business);
        abort_if((int) $content->business_id !== (int) $business->id, 404);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'caption' => ['nullable', 'string', 'max:2200'],
            'hashtags' => ['nullable', 'array'],
            'script_text' => ['nullable', 'string', 'max:5000'],
            'platform_account_ids' => ['nullable', 'array'],
        ]);

        $updated = DB::transaction(function () use ($content, $validated, $request) {
            $nextVer = ($content->versions()->max('version_number') ?? 0) + 1;

            $version = ContentVersion::create([
                'content_item_id' => $content->id,
                'version_number' => $nextVer,
                'caption' => $validated['caption'] ?? $content->currentVersion?->caption,
                'hashtags' => $validated['hashtags'] ?? $content->currentVersion?->hashtags,
                'script_text' => $validated['script_text'] ?? $content->currentVersion?->script_text,
                'created_by' => $request->user()->id,
            ]);

            // Mandatory Human Approval Rule:
            // If content was previously approved or scheduled, any edit resets status to pending_approval.
            $nextStatus = in_array($content->status, [ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Rejected], true)
                ? ContentStatus::PendingApproval
                : $content->status;

            $content->update([
                'title' => $validated['title'] ?? $content->title,
                'current_version_id' => $version->id,
                'status' => $nextStatus,
                'scheduled_at' => $nextStatus === ContentStatus::PendingApproval ? null : $content->scheduled_at,
            ]);

            if (! empty($validated['platform_account_ids'])) {
                $content->platforms()->delete();
                $accounts = $content->business->socialAccounts()
                    ->whereIn('uuid', $validated['platform_account_ids'])
                    ->get();
                foreach ($accounts as $acc) {
                    ContentPlatform::create([
                        'content_item_id' => $content->id,
                        'social_account_id' => $acc->id,
                        'platform' => $acc->platform,
                        'placement' => $content->content_type === 'reel' ? 'reel' : 'feed',
                    ]);
                }
            }

            return $content->fresh(['currentVersion', 'platforms']);
        });

        $this->auditService->log($business, $request->user(), 'content.edited', $content);

        return ApiResponse::success($updated, 'Content updated.');
    }

    public function approve(Request $request, Business $business, ContentItem $content): JsonResponse
    {
        Gate::authorize('approveContent', $business);
        abort_if((int) $content->business_id !== (int) $business->id, 404);

        if (! $content->current_version_id) {
            return ApiResponse::error('Content has no version to approve.', 422);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($content, $request, $validated) {
            Approval::create([
                'content_item_id' => $content->id,
                'content_version_id' => $content->current_version_id,
                'reviewer_user_id' => $request->user()->id,
                'decision' => 'approved',
                'notes' => $validated['notes'] ?? null,
                'selected_platforms' => $content->platforms()->pluck('platform')->all(),
                'decided_at' => now(),
            ]);

            $content->update(['status' => ContentStatus::Approved]);
        });

        $this->auditService->log($business, $request->user(), 'content.approved', $content);

        return ApiResponse::success($content->fresh('approvals'), 'Content approved.');
    }

    public function reject(Request $request, Business $business, ContentItem $content): JsonResponse
    {
        Gate::authorize('approveContent', $business);
        abort_if((int) $content->business_id !== (int) $business->id, 404);

        if (! $content->current_version_id) {
            return ApiResponse::error('Content has no version to reject.', 422);
        }

        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($content, $request, $validated) {
            Approval::create([
                'content_item_id' => $content->id,
                'content_version_id' => $content->current_version_id,
                'reviewer_user_id' => $request->user()->id,
                'decision' => 'rejected',
                'notes' => $validated['notes'],
                'selected_platforms' => $content->platforms()->pluck('platform')->all(),
                'decided_at' => now(),
            ]);

            $content->update(['status' => ContentStatus::Rejected]);
        });

        $this->auditService->log($business, $request->user(), 'content.rejected', $content);

        return ApiResponse::success($content->fresh('approvals'), 'Content rejected.');
    }

    public function schedule(Request $request, Business $business, ContentItem $content): JsonResponse
    {
        Gate::authorize('publishContent', $business);
        abort_if((int) $content->business_id !== (int) $business->id, 404);

        if ($content->status !== ContentStatus::Approved) {
            return ApiResponse::error('Content must be explicitly approved before scheduling or publishing.', 422);
        }

        $validated = $request->validate([
            'scheduled_for' => ['nullable', 'date', 'after:now'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ]);

        $scheduledFor = isset($validated['scheduled_for']) ? now()->parse($validated['scheduled_for']) : null;

        DB::transaction(function () use ($content, $business, $scheduledFor, $validated) {
            if ($scheduledFor) {
                $content->update([
                    'status' => ContentStatus::Scheduled,
                    'scheduled_at' => $scheduledFor,
                ]);
                ScheduledPost::create([
                    'content_item_id' => $content->id,
                    'business_id' => $business->id,
                    'scheduled_for' => $scheduledFor,
                    'timezone' => $validated['timezone'] ?? 'UTC',
                    'status' => 'pending',
                ]);
            } else {
                $content->update(['status' => ContentStatus::Publishing]);
                foreach ($content->platforms as $cp) {
                    $pubJob = PublishingJob::create([
                        'content_item_id' => $content->id,
                        'social_account_id' => $cp->social_account_id,
                        'idempotency_key' => Str::uuid()->toString(),
                        'status' => 'queued',
                    ]);
                    PublishContentJob::dispatch($pubJob->id);
                }
            }
        });

        $this->auditService->log($business, $request->user(), 'content.scheduled_or_dispatched', $content);

        return ApiResponse::success($content->fresh(), $scheduledFor ? 'Post scheduled.' : 'Publishing queued.');
    }
}
