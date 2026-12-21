<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Services\OtpService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly AuditService $auditService,
    ) {}

    public function requestOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone_e164' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
        ]);

        $result = $this->otpService->requestOtp($validated['phone_e164'], $request->ip());

        return ApiResponse::success([
            'expires_in_seconds' => $result['expires_in_seconds'],
            'dev_mode' => $result['dev_mode'],
        ], 'OTP sent successfully.');
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone_e164' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'otp' => ['required', 'string', 'min:4', 'max:8'],
            'device_uuid' => ['required', 'string', 'max:128'],
            'platform' => ['required', 'string', 'in:android,ios,web'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'fcm_token' => ['nullable', 'string', 'max:512'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);

        $result = $this->otpService->verifyOtp(
            $validated['phone_e164'],
            $validated['otp'],
            $validated
        );

        $this->auditService->log(null, $result['user'], 'auth.otp_verified', $result['user']);

        return ApiResponse::success([
            'token' => $result['token'],
            'is_new_user' => $result['is_new_user'],
            'user' => $result['user'],
        ], 'Authenticated successfully.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'businesses' => fn ($q) => $q->with('profile', 'subscription'),
            'notificationPreferences',
        ]);

        return ApiResponse::success($user);
    }

    public function completeOnboarding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email,' . $request->user()->id],
        ]);

        $user = $request->user();
        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? $user->email,
            'onboarded_at' => $user->onboarded_at ?? now(),
        ]);

        return ApiResponse::success($user->fresh(), 'Onboarding completed.');
    }

    public function updateFcmToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_uuid' => ['required', 'string', 'max:128'],
            'fcm_token' => ['required', 'string', 'max:512'],
        ]);

        $request->user()->devices()
            ->where('device_uuid', $validated['device_uuid'])
            ->update([
                'fcm_token' => $validated['fcm_token'],
                'last_active_at' => now(),
            ]);

        return ApiResponse::success(null, 'FCM token updated.');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::success(null, 'Logged out successfully.');
    }
}
