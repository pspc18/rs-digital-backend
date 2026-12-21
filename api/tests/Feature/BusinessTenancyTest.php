<?php

namespace Tests\Feature;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessTenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_business_and_manage_catalog_while_non_member_is_forbidden(): void
    {
        $owner = User::create(['phone_e164' => '+15550000001', 'status' => 'active']);
        $outsider = User::create(['phone_e164' => '+15550000002', 'status' => 'active']);

        Sanctum::actingAs($owner);

        $res = $this->postJson('/api/v1/businesses', [
            'name' => 'Acme Coffee',
            'category' => 'Food & Beverage',
            'brand_tone' => 'friendly',
        ])->assertCreated();

        $businessUuid = $res->json('data.uuid');
        $this->assertNotEmpty($businessUuid);

        $this->postJson("/api/v1/businesses/{$businessUuid}/products", [
            'name' => 'Espresso Roast',
            'price' => 14.99,
        ])->assertCreated();

        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/businesses/{$businessUuid}")->assertForbidden();
        $this->postJson("/api/v1/businesses/{$businessUuid}/products", [
            'name' => 'Unauthorized Item',
        ])->assertForbidden();
    }

    public function test_rbac_roles_enforced_for_viewer_and_editor(): void
    {
        $owner = User::create(['phone_e164' => '+15550000010', 'status' => 'active']);
        $editor = User::create(['phone_e164' => '+15550000011', 'status' => 'active']);
        $viewer = User::create(['phone_e164' => '+15550000012', 'status' => 'active']);

        $business = Business::create([
            'owner_user_id' => $owner->id,
            'name' => 'Tenancy Studio',
            'slug' => 'tenancy-studio',
            'category' => 'Agency',
        ]);

        BusinessMember::create(['business_id' => $business->id, 'user_id' => $editor->id, 'role' => BusinessRole::Editor]);
        BusinessMember::create(['business_id' => $business->id, 'user_id' => $viewer->id, 'role' => BusinessRole::Viewer]);

        Sanctum::actingAs($viewer);
        $this->getJson("/api/v1/businesses/{$business->uuid}")->assertOk();
        $this->postJson("/api/v1/businesses/{$business->uuid}/products", ['name' => 'Nope'])->assertForbidden();

        Sanctum::actingAs($editor);
        $this->postJson("/api/v1/businesses/{$business->uuid}/products", ['name' => 'Allowed'])->assertCreated();
        $this->postJson("/api/v1/businesses/{$business->uuid}/members", [
            'phone_e164' => '+15550000099',
            'role' => 'viewer',
        ])->assertForbidden();
    }
}
