<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Business;
use App\Models\User;

class FcmNotificationService
{
    public function notify(
        User $user,
        ?Business $business,
        string $type,
        string $title,
        string $body,
        array $data = [],
    ): AppNotification {
        return AppNotification::create([
            'user_id' => $user->id,
            'business_id' => $business?->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ]);
        // When FCM_CREDENTIALS_PATH is configured with a service account JSON,
        // dispatch FCM HTTP v1 push to $user->devices()->whereNotNull('fcm_token')->pluck('fcm_token').
    }
}
