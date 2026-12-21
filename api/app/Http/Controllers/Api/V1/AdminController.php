<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiProviderConfig;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\ContentItem;
use App\Models\GenerationJob;
use App\Models\PublishedPost;
use App\Models\PublishingJob;
use App\Models\SocialAccount;
use App\Models\Subscription;
use App\Models\UsageLog;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminController extends Controller
{
    public function section(string $section): JsonResponse
    {
        $data = match ($section) {
            'overview' => [
                'total_users' => User::count(),
                'total_businesses' => Business::count(),
                'total_content_items' => ContentItem::count(),
                'published_posts' => PublishedPost::count(),
                'queued_generation_jobs' => GenerationJob::whereIn('status', ['queued', 'processing'])->count(),
                'failed_generation_jobs' => GenerationJob::where('status', 'failed')->count(),
            ],
            'users' => User::latest()->limit(50)->get(),
            'businesses' => Business::with('owner:id,uuid,name,phone_e164', 'subscription')->latest()->limit(50)->get(),
            'subscriptions' => Subscription::with('business:id,uuid,name')->latest()->limit(50)->get(),
            'ai-providers' => AiProviderConfig::all()->map(fn ($p) => [
                'id' => $p->id,
                'provider_key' => $p->provider_key,
                'capability' => $p->capability,
                'is_enabled' => $p->is_enabled,
                'priority' => $p->priority,
                'secrets_configured' => ! empty($p->config_encrypted),
            ]),
            'ai-usage' => UsageLog::selectRaw('resource_type, SUM(units) as total_units')->groupBy('resource_type')->get(),
            'generation-jobs' => GenerationJob::latest()->limit(50)->get(),
            'failed-jobs' => [
                'generation_failures' => GenerationJob::where('status', 'failed')->latest()->limit(25)->get(),
                'publishing_failures' => PublishingJob::where('status', 'failed')->latest()->limit(25)->get(),
            ],
            'queues' => [
                'ai_queues' => ['ai-text', 'ai-image', 'ai-video', 'ai-voice', 'media-processing'],
                'queued_count' => GenerationJob::where('status', 'queued')->count(),
                'processing_count' => GenerationJob::where('status', 'processing')->count(),
            ],
            'social' => SocialAccount::with('business:id,uuid,name')->latest()->limit(50)->get(),
            'notifications' => AppNotification::latest()->limit(50)->get(),
            'reports' => [
                'content_by_status' => ContentItem::selectRaw('status, COUNT(*) as count')->groupBy('status')->get(),
            ],
            'audit-logs' => AuditLog::with('actor:id,uuid,name,phone_e164')->latest()->limit(100)->get(),
            'settings' => [
                'app_env' => config('app.env'),
                'otp_dev_fixed_enabled' => config('saas.otp.dev_fixed_enabled'),
                'meta_configured' => ! empty(config('saas.meta.app_id')),
                'ai_service_url' => config('saas.ai.service_url'),
            ],
            default => null,
        };

        if ($data === null) {
            return ApiResponse::error('Unknown admin section.', 404);
        }

        return ApiResponse::success($data);
    }
}
