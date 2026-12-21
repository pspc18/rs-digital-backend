<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\WebhookEvent;
use App\Services\MetaSocialService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WebhookController extends Controller
{
    public function __construct(private readonly MetaSocialService $meta) {}

    public function verifyMeta(Request $request): Response|JsonResponse
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        if ($mode === 'subscribe' && $token && hash_equals((string) config('saas.meta.webhook_verify_token'), (string) $token)) {
            return response((string) $challenge, 200);
        }

        return ApiResponse::error('Webhook verification failed.', 403);
    }

    public function handleMeta(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $valid = $this->meta->verifyWebhookSignature($rawBody, $request->header('X-Hub-Signature-256'));

        WebhookEvent::create([
            'provider' => 'meta',
            'event_type' => $request->input('object', 'unknown'),
            'signature_valid' => $valid,
            'payload' => $request->all(),
            'processed_at' => $valid ? now() : null,
        ]);

        if (! $valid) {
            return ApiResponse::error('Invalid webhook signature.', 401);
        }

        return ApiResponse::success(null, 'Webhook received.');
    }
}
