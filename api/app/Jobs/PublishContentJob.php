<?php

namespace App\Jobs;

use App\Enums\ContentStatus;
use App\Models\PublishedPost;
use App\Models\PublishingJob;
use App\Services\FcmNotificationService;
use App\Services\MetaSocialService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PublishContentJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public function __construct(public readonly int $publishingJobId) {}

    public function uniqueId(): string
    {
        return 'publish-job-' . $this->publishingJobId;
    }

    public function handle(MetaSocialService $meta, FcmNotificationService $notifications): void
    {
        $job = PublishingJob::with(['contentItem.currentVersion', 'socialAccount', 'contentItem.creator', 'contentItem.business'])
            ->find($this->publishingJobId);

        if (! $job || $job->status === 'published') {
            return;
        }

        $content = $job->contentItem;
        // Mandatory Human Approval Gate — never publish unapproved content
        if (! in_array($content->status, [ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Publishing], true)) {
            $job->update([
                'status' => 'cancelled',
                'error_message' => 'Blocked: Content is not approved for publishing.',
            ]);
            return;
        }

        $job->increment('attempts');
        $job->update(['status' => 'publishing', 'dispatched_at' => now()]);

        try {
            $result = $meta->publishToAccount($job->socialAccount, $content);

            PublishedPost::create([
                'publishing_job_id' => $job->id,
                'social_account_id' => $job->social_account_id,
                'content_item_id' => $content->id,
                'platform_post_id' => $result['platform_post_id'],
                'permalink' => $result['permalink'] ?? null,
                'published_at' => now(),
            ]);

            $job->update(['status' => 'published', 'completed_at' => now()]);
            $content->update(['status' => ContentStatus::Published, 'published_at' => now()]);

            $notifications->notify(
                $content->creator,
                $content->business,
                'publishing_succeeded',
                'Post Published',
                "{$content->title} was published to {$job->socialAccount->account_name}.",
                ['content_uuid' => $content->uuid]
            );
        } catch (\Throwable $e) {
            $job->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
            $content->update(['status' => ContentStatus::Failed]);
            throw $e;
        }
    }
}
