<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->notifications()->latest()->limit(50)->get();

        return ApiResponse::success($items);
    }

    public function markRead(Request $request, AppNotification $notification): JsonResponse
    {
        abort_if((int) $notification->user_id !== (int) $request->user()->id, 403);
        $notification->update(['read_at' => now()]);

        return ApiResponse::success($notification->fresh());
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'push_enabled' => ['sometimes', 'boolean'],
            'generation_alerts' => ['sometimes', 'boolean'],
            'approval_alerts' => ['sometimes', 'boolean'],
            'publishing_alerts' => ['sometimes', 'boolean'],
        ]);

        $prefs = $request->user()->notificationPreferences()->updateOrCreate(
            ['user_id' => $request->user()->id],
            $validated
        );

        return ApiResponse::success($prefs, 'Preferences updated.');
    }
}
