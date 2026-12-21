<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_dev_fixed_otp_works_only_in_local_when_enabled(): void
    {
        $this->app['env'] = 'local';
        config(['saas.otp.dev_fixed_enabled' => true, 'saas.otp.dev_fixed_code' => '1234']);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone_e164' => '+15551234567',
        ])->assertOk()->assertJsonPath('data.dev_mode', true);

        $this->postJson('/api/v1/auth/otp/verify', [
            'phone_e164' => '+15551234567',
            'otp' => '1234',
            'device_uuid' => 'device-android-1',
            'platform' => 'android',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'is_new_user', 'user']]);
    }

    public function test_dev_fixed_otp_is_disabled_when_flag_is_false(): void
    {
        $this->app['env'] = 'production';
        config(['saas.otp.dev_fixed_enabled' => false, 'saas.otp.dev_fixed_code' => '1234']);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone_e164' => '+15559876543',
        ])->assertOk()->assertJsonPath('data.dev_mode', false);

        $this->postJson('/api/v1/auth/otp/verify', [
            'phone_e164' => '+15559876543',
            'otp' => '1234',
            'device_uuid' => 'device-android-2',
            'platform' => 'android',
        ])->assertStatus(422);
    }
}
