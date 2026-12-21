<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Product;
use App\Models\Service;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CatalogController extends Controller
{
    public function productsIndex(Business $business): JsonResponse
    {
        Gate::authorize('view', $business);

        return ApiResponse::success($business->products()->latest()->get());
    }

    public function productStore(Request $request, Business $business): JsonResponse
    {
        Gate::authorize('editContent', $business);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'sku' => ['nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $product = $business->products()->create($validated);

        return ApiResponse::success($product, 'Product created.', 201);
    }

    public function productUpdate(Request $request, Business $business, Product $product): JsonResponse
    {
        Gate::authorize('editContent', $business);
        abort_if((int) $product->business_id !== (int) $business->id, 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'sku' => ['nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $product->update($validated);

        return ApiResponse::success($product->fresh(), 'Product updated.');
    }

    public function productDestroy(Business $business, Product $product): JsonResponse
    {
        Gate::authorize('editContent', $business);
        abort_if((int) $product->business_id !== (int) $business->id, 404);

        $product->delete();

        return ApiResponse::success(null, 'Product deleted.');
    }

    public function servicesIndex(Business $business): JsonResponse
    {
        Gate::authorize('view', $business);

        return ApiResponse::success($business->services()->latest()->get());
    }

    public function serviceStore(Request $request, Business $business): JsonResponse
    {
        Gate::authorize('editContent', $business);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'duration_minutes' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $service = $business->services()->create($validated);

        return ApiResponse::success($service, 'Service created.', 201);
    }

    public function serviceUpdate(Request $request, Business $business, Service $service): JsonResponse
    {
        Gate::authorize('editContent', $business);
        abort_if((int) $service->business_id !== (int) $business->id, 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'duration_minutes' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $service->update($validated);

        return ApiResponse::success($service->fresh(), 'Service updated.');
    }

    public function serviceDestroy(Business $business, Service $service): JsonResponse
    {
        Gate::authorize('editContent', $business);
        abort_if((int) $service->business_id !== (int) $business->id, 404);

        $service->delete();

        return ApiResponse::success(null, 'Service deleted.');
    }
}
