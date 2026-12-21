<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BusinessRole;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\BusinessProfile;
use App\Models\Subscription;
use App\Services\AuditService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class BusinessController extends Controller
{
    public function __construct(private readonly AuditService $auditService) {}

    public function index(Request $request): JsonResponse
    {
        $businesses = $request->user()
            ->businesses()
            ->with(['profile', 'subscription'])
            ->get();

        return ApiResponse::success($businesses);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'category' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'target_audience' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:160'],
            'market' => ['nullable', 'string', 'max:160'],
            'brand_tone' => ['nullable', 'string', 'max:80'],
            'primary_language' => ['nullable', 'string', 'max:16'],
        ]);

        $user = $request->user();

        $business = DB::transaction(function () use ($validated, $user) {
            $slug = Str::slug($validated['name']) . '-' . Str::lower(Str::random(6));

            $business = Business::create([
                'owner_user_id' => $user->id,
                'name' => $validated['name'],
                'slug' => $slug,
                'category' => $validated['category'],
                'status' => 'active',
            ]);

            BusinessMember::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'role' => BusinessRole::Owner,
                'joined_at' => now(),
            ]);

            BusinessProfile::create([
                'business_id' => $business->id,
                'description' => $validated['description'] ?? null,
                'target_audience' => $validated['target_audience'] ?? null,
                'location' => $validated['location'] ?? null,
                'market' => $validated['market'] ?? null,
                'brand_tone' => $validated['brand_tone'] ?? 'professional',
                'primary_language' => $validated['primary_language'] ?? 'en',
            ]);

            Subscription::create([
                'business_id' => $business->id,
                'plan_code' => 'starter',
                'status' => 'active',
                'monthly_ai_credits' => 100,
                'used_ai_credits' => 0,
                'current_period_start' => now(),
                'current_period_end' => now()->addMonth(),
            ]);

            return $business;
        });

        $this->auditService->log($business, $user, 'business.created', $business);

        return ApiResponse::success(
            $business->load(['profile', 'subscription']),
            'Business created successfully.',
            201
        );
    }

    public function show(Business $business): JsonResponse
    {
        Gate::authorize('view', $business);

        return ApiResponse::success(
            $business->load(['profile', 'subscription', 'socialAccounts'])
        );
    }

    public function update(Request $request, Business $business): JsonResponse
    {
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:160'],
            'category' => ['sometimes', 'string', 'max:100'],
        ]);

        $old = $business->only(['name', 'category']);
        $business->update($validated);
        $this->auditService->log($business, $request->user(), 'business.updated', $business, $old, $validated);

        return ApiResponse::success($business->fresh('profile'), 'Business updated.');
    }

    public function updateProfile(Request $request, Business $business): JsonResponse
    {
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'description' => ['nullable', 'string', 'max:2000'],
            'target_audience' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:160'],
            'market' => ['nullable', 'string', 'max:160'],
            'brand_tone' => ['nullable', 'string', 'max:80'],
            'primary_language' => ['nullable', 'string', 'max:16'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'brand_colors' => ['nullable', 'array'],
            'guidelines' => ['nullable', 'array'],
        ]);

        $profile = $business->profile()->updateOrCreate(
            ['business_id' => $business->id],
            $validated
        );

        $this->auditService->log($business, $request->user(), 'business_profile.updated', $profile);

        return ApiResponse::success($profile, 'Brand profile updated.');
    }
}
