<?php

namespace App\Services;

use App\Models\Device;
use App\Models\NotificationPreference;
use App\Models\OtpVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public function isDevFixedOtpAllowed(): bool
    {
        return app()->environment('local') && config('saas.otp.dev_fixed_enabled') === true;
    }

    public function requestOtp(string $phoneE164, ?string $ipAddress = null): array
    {
        $rateKey = 'otp-request:' . sha1($phoneE164 . '|' . ($ipAddress ?? ''));
        $maxPerMinute = max(1, (int) config('saas.otp.rate_limit_per_minute', 3));

        if (RateLimiter::tooManyAttempts($rateKey, $maxPerMinute)) {
            $seconds = RateLimiter::availableIn($rateKey);
            throw ValidationException::withMessages([
                'phone' => ["Too many OTP requests. Please try again in {$seconds} seconds."],
            ]);
        }

        RateLimiter::hit($rateKey, 60);

        $code = $this->isDevFixedOtpAllowed()
            ? (string) config('saas.otp.dev_fixed_code', '1234')
            : (string) random_int(100000, 999999);

        $expiryMinutes = max(1, (int) config('saas.otp.expiry_minutes', 5));

        OtpVerification::query()
            ->where('phone_e164', $phoneE164)
            ->whereNull('verified_at')
            ->delete();

        $otp = OtpVerification::create([
            'phone_e164' => $phoneE164,
            'otp_hash' => Hash::make($code),
            'purpose' => 'login',
            'attempts' => 0,
            'max_attempts' => (int) config('saas.otp.max_attempts', 5),
            'expires_at' => now()->addMinutes($expiryMinutes),
            'ip_address' => $ipAddress,
        ]);

        // In production, dispatch SMS provider job here. Never return OTP in production response.
        return [
            'expires_in_seconds' => $expiryMinutes * 60,
            'dev_mode' => $this->isDevFixedOtpAllowed(),
            'otp_id' => $otp->id,
        ];
    }

    public function verifyOtp(string $phoneE164, string $code, array $deviceData): array
    {
        $otp = OtpVerification::query()
            ->where('phone_e164', $phoneE164)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $otp) {
            throw ValidationException::withMessages([
                'otp' => ['No active OTP found. Please request a new code.'],
            ]);
        }

        if ($otp->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'otp' => ['OTP has expired. Please request a new code.'],
            ]);
        }

        if ($otp->attempts >= $otp->max_attempts) {
            throw ValidationException::withMessages([
                'otp' => ['Maximum verification attempts exceeded. Please request a new code.'],
            ]);
        }

        $otp->increment('attempts');

        if (! Hash::check($code, $otp->otp_hash)) {
            throw ValidationException::withMessages([
                'otp' => ['Invalid OTP code.'],
            ]);
        }

        return DB::transaction(function () use ($otp, $phoneE164, $deviceData) {
            $otp->update(['verified_at' => now()]);

            $user = User::query()->firstOrCreate(
                ['phone_e164' => $phoneE164],
                ['status' => 'active']
            );

            if ($user->status !== 'active') {
                throw ValidationException::withMessages([
                    'phone' => ['This account is currently suspended.'],
                ]);
            }

            $user->update(['last_login_at' => now()]);

            NotificationPreference::query()->firstOrCreate(['user_id' => $user->id]);

            $device = Device::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'device_uuid' => $deviceData['device_uuid'],
                ],
                [
                    'platform' => $deviceData['platform'],
                    'device_name' => $deviceData['device_name'] ?? null,
                    'fcm_token' => $deviceData['fcm_token'] ?? null,
                    'app_version' => $deviceData['app_version'] ?? null,
                    'last_active_at' => now(),
                ]
            );

            $tokenName = sprintf('%s:%s', $device->platform, $device->device_uuid);
            $token = $user->createToken($tokenName, ['*'], now()->addDays(30))->plainTextToken;

            return [
                'user' => $user->fresh(),
                'token' => $token,
                'is_new_user' => $user->onboarded_at === null,
            ];
        });
    }
}
