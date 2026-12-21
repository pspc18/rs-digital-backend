<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\MetaSocialService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SocialController extends Controller
{
    public function __construct(private readonly MetaSocialService $meta) {}

    public function index(Business $business): JsonResponse
    {
        Gate::authorize('view', $business);

        return ApiResponse::success(
            $business->socialAccounts()->with('permissions')->get()
        );
    }

    public function connectMeta(Request $request, Business $business): JsonResponse
    {
        Gate::authorize('update', $business);

        try {
            $url = $this->meta->buildOAuthUrl($business, $request->user()->id);
            return ApiResponse::success(['auth_url' => $url]);
        } catch (\RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 503);
        }
    }

    public function metaCallback(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'state' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        try {
            $accounts = $this->meta->handleCallback($validated['state'], $validated['code']);
            return ApiResponse::success($accounts, 'Meta accounts connected.');
        } catch (\Throwable $e) {
            return ApiResponse::error($e->getMessage(), 400);
        }
    }
}
