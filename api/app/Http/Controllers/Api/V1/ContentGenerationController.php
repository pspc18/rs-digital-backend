<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\UsageLog;
use App\Services\AiEngineClient;
use App\Services\FcmNotificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ContentGenerationController extends Controller
{
    private const QUEUE_MAP = [
        'text' => 'ai-text',
        'poster' => 'ai-image',
        'video' => 'ai-video',
        'voiceover' => 'ai-voice',
        'subtitles' => 'ai-voice',
        'resize' => 'media-processing',
    ];

    public function __construct(
        private readonly AiEngineClient $aiClient,
        private readonly FcmNotificationService $notifications,
    ) {}

    public function generate(Request $request, Business $business): JsonResponse
    {
        Gate::authorize('editContent', $business);

        $validated = $request->validate([
            'job_type' => ['required', 'string', 'in:text,poster,video,voiceover'],
            'title' => ['required', 'string', 'max:200'],
            'objective' => ['nullable', 'string', 'max:255'],
            'promotion_text' => ['nullable', 'string', 'max:500'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'provider' => ['nullable', 'string', 'max:64'],
        ]);

        $sub = $business->subscription;
        if ($sub && $sub->remainingCredits() < 1) {
            return ApiResponse::error('Monthly AI credit limit reached. Please upgrade your subscription.', 402);
        }

        $profile = $business->profile;
        $inputPayload = [
            'business_name' => $business->name,
            'category' => $business->category,
            'description' => $profile?->description,
            'target_audience' => $profile?->target_audience,
            'location' => $profile?->location,
            'market' => $profile?->market,
            'brand_tone' => $profile?->brand_tone ?? 'professional',
            'primary_language' => $profile?->primary_language ?? 'en',
            'brand_colors' => $profile?->brand_colors,
            'objective' => $validated['objective'] ?? 'brand awareness',
            'promotion_text' => $validated['promotion_text'] ?? '',
            'price' => $validated['price'] ?? null,
            'headline' => $validated['title'],
        ];

        $result = DB::transaction(function () use ($business, $request, $validated, $inputPayload, $sub) {
            $job = GenerationJob::create([
                'business_id' => $business->id,
                'user_id' => $request->user()->id,
                'job_type' => $validated['job_type'],
                'queue' => self::QUEUE_MAP[$validated['job_type']],
                'provider' => $validated['provider'] ?? null,
                'status' => 'queued',
                'progress' => 0,
                'idempotency_key' => (string) Str::uuid(),
                'input_payload' => $inputPayload,
            ]);

            $contentType = match ($validated['job_type']) {
                'poster' => 'poster',
                'video' => 'reel',
                default => 'post',
            };

            $content = ContentItem::create([
                'business_id' => $business->id,
                'created_by' => $request->user()->id,
                'generation_job_id' => $job->id,
                'title' => $validated['title'],
                'content_type' => $contentType,
                'status' => ContentStatus::Generating,
            ]);

            UsageLog::create([
                'business_id' => $business->id,
                'user_id' => $request->user()->id,
                'resource_type' => 'ai_' . $validated['job_type'],
                'units' => 1,
                'generation_job_id' => $job->id,
            ]);

            if ($sub) {
                $sub->increment('used_ai_credits');
            }

            return ['job' => $job, 'content_item' => $content];
        });

        try {
            $this->aiClient->submitJob($result['job']);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('AI service dispatch failed', [
                'job_uuid' => $result['job']->uuid,
                'ai_url' => config('saas.ai.service_url'),
                'error' => $e->getMessage(),
            ]);
            $result['job']->update([
                'status' => 'failed',
                'error_message' => 'AI service dispatch failed: ' . $e->getMessage(),
            ]);
            $result['content_item']->update(['status' => ContentStatus::Failed]);

            $detail = config('app.debug') ? ' (' . $e->getMessage() . ')' : '';
            return ApiResponse::error('AI service is currently unavailable.' . $detail, 503);
        }

        return ApiResponse::success($result, 'AI generation job queued.', 202);
    }

    public function jobStatus(Business $business, GenerationJob $job): JsonResponse
    {
        Gate::authorize('view', $business);
        abort_if((int) $job->business_id !== (int) $business->id, 404);

        return ApiResponse::success($job);
    }

    public function internalCallback(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Internal-Signature');

        if (! $this->aiClient->verifySignature($rawBody, $signature)) {
            return ApiResponse::error('Invalid internal callback signature.', 401);
        }

        $validated = $request->validate([
            'job_uuid' => ['required', 'string'],
            'status' => ['required', 'string', 'in:completed,failed'],
            'progress' => ['nullable', 'integer', 'min:0', 'max:100'],
            'output' => ['nullable', 'array'],
            'error_message' => ['nullable', 'string'],
        ]);

        $job = GenerationJob::query()->where('uuid', $validated['job_uuid'])->firstOrFail();

        DB::transaction(function () use ($job, $validated) {
            $job->update([
                'status' => $validated['status'],
                'progress' => $validated['progress'] ?? ($validated['status'] === 'completed' ? 100 : 0),
                'output_payload' => $validated['output'] ?? null,
                'error_message' => $validated['error_message'] ?? null,
                'completed_at' => now(),
            ]);

            $content = ContentItem::query()->where('generation_job_id', $job->id)->first();
            if (! $content) {
                return;
            }

            if ($validated['status'] === 'failed') {
                $content->update(['status' => ContentStatus::Failed]);
                return;
            }

            $output = $validated['output'] ?? [];
            $version = ContentVersion::create([
                'content_item_id' => $content->id,
                'version_number' => ($content->versions()->max('version_number') ?? 0) + 1,
                'caption' => $output['caption'] ?? null,
                'hashtags' => $output['hashtags'] ?? null,
                'script_text' => $output['script_text'] ?? null,
                'metadata' => $output,
                'created_by' => $job->user_id,
            ]);

            if (! empty($output['asset']['path'])) {
                $assetType = match ($job->job_type) {
                    'video' => 'video',
                    'voiceover' => 'audio',
                    default => 'image',
                };
                $media = MediaAsset::create([
                    'business_id' => $job->business_id,
                    'uploaded_by' => $job->user_id,
                    'disk' => $output['asset']['disk'] ?? 's3',
                    'path' => $output['asset']['path'],
                    'mime_type' => $output['asset']['mime_type'] ?? 'application/octet-stream',
                    'size_bytes' => $output['asset']['size_bytes'] ?? 0,
                    'width' => $output['width'] ?? null,
                    'height' => $output['height'] ?? null,
                    'duration_seconds' => $output['duration_seconds'] ?? null,
                    'type' => $assetType,
                    'visibility' => 'private',
                ]);
                $content->mediaAssets()->attach($media->id, ['role' => 'primary', 'sort_order' => 0]);
            }

            $content->update([
                'current_version_id' => $version->id,
                'status' => ContentStatus::PendingApproval,
            ]);

            $this->notifications->notify(
                $job->user,
                $job->business,
                'ai_generation_completed',
                'AI Content Ready for Review',
                "Your {$job->job_type} generation for {$content->title} is ready for approval.",
                ['content_uuid' => $content->uuid, 'business_uuid' => $job->business->uuid]
            );
        });

        return ApiResponse::success(null, 'Callback processed.');
    }
}
