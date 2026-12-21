<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_can_access_admin_endpoints(): void
    {
        $regular = User::create(['phone_e164' => '+15552220001', 'is_super_admin' => false, 'status' => 'active']);
        $admin = User::create(['phone_e164' => '+15552220002', 'is_super_admin' => true, 'status' => 'active']);

        Sanctum::actingAs($regular);
        $this->getJson('/api/v1/admin/overview')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/overview')
            ->assertOk()
            ->assertJsonStructure(['data' => ['total_users', 'total_businesses']]);
    }
}
