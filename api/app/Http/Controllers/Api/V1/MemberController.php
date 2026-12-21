<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BusinessRole;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\User;
use App\Services\AuditService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    public function __construct(private readonly AuditService $auditService) {}

    public function index(Business $business): JsonResponse
    {
        Gate::authorize('view', $business);

        $members = $business->memberships()->with('user:id,uuid,name,phone_e164')->get();

        return ApiResponse::success($members);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        Gate::authorize('manageMembers', $business);

        $validated = $request->validate([
            'phone_e164' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'role' => ['required', 'string', Rule::in(['admin', 'editor', 'approver', 'viewer'])],
        ]);

        $targetUser = User::query()->firstOrCreate(
            ['phone_e164' => $validated['phone_e164']],
            ['status' => 'active']
        );

        $membership = BusinessMember::query()->updateOrCreate(
            [
                'business_id' => $business->id,
                'user_id' => $targetUser->id,
            ],
            [
                'role' => BusinessRole::from($validated['role']),
                'invited_by' => $request->user()->id,
                'joined_at' => now(),
            ]
        );

        $this->auditService->log($business, $request->user(), 'member.added', $membership, null, $validated);

        return ApiResponse::success($membership->load('user:id,uuid,name,phone_e164'), 'Member added.', 201);
    }

    public function updateRole(Request $request, Business $business, BusinessMember $member): JsonResponse
    {
        Gate::authorize('manageMembers', $business);
        abort_if((int) $member->business_id !== (int) $business->id, 404);

        if ((int) $member->user_id === (int) $business->owner_user_id) {
            return ApiResponse::error('Cannot change the role of the business owner.', 422);
        }

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in(['admin', 'editor', 'approver', 'viewer'])],
        ]);

        $old = ['role' => $member->role->value];
        $member->update(['role' => BusinessRole::from($validated['role'])]);
        $this->auditService->log($business, $request->user(), 'member.role_updated', $member, $old, $validated);

        return ApiResponse::success($member->fresh('user:id,uuid,name,phone_e164'), 'Role updated.');
    }

    public function destroy(Request $request, Business $business, BusinessMember $member): JsonResponse
    {
        Gate::authorize('manageMembers', $business);
        abort_if((int) $member->business_id !== (int) $business->id, 404);

        if ((int) $member->user_id === (int) $business->owner_user_id) {
            return ApiResponse::error('Cannot remove the business owner.', 422);
        }

        $member->delete();
        $this->auditService->log($business, $request->user(), 'member.removed', $member);

        return ApiResponse::success(null, 'Member removed.');
    }
}
