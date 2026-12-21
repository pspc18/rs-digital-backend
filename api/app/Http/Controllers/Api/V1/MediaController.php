<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\MediaAsset;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    public function store(Request $request, Business $business): JsonResponse
    {
        Gate::authorize('editContent', $business);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:51200', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,audio/mpeg,audio/wav'],
            'type' => ['required', 'string', 'in:image,video,audio,thumbnail'],
        ]);

        $file = $validated['file'];
        $disk = config('filesystems.default', 'local');
        $filename = Str::uuid() . '.' . $file->getClientOriginalExtension();
        $path = "businesses/{$business->uuid}/uploads/{$filename}";

        Storage::disk($disk)->putFileAs("businesses/{$business->uuid}/uploads", $file, $filename, 'private');

        $asset = MediaAsset::create([
            'business_id' => $business->id,
            'uploaded_by' => $request->user()->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $file->getSize(),
            'type' => $validated['type'],
            'visibility' => 'private',
        ]);

        return ApiResponse::success($asset, 'Media uploaded.', 201);
    }

    public function signedUrl(Business $business, MediaAsset $media): JsonResponse
    {
        Gate::authorize('view', $business);
        abort_if((int) $media->business_id !== (int) $business->id, 404);

        $ttl = now()->addMinutes((int) config('saas.media.signed_url_ttl_minutes', 30));

        try {
            $url = Storage::disk($media->disk)->temporaryUrl($media->path, $ttl);
        } catch (\Throwable) {
            $url = Storage::disk($media->disk)->url($media->path);
        }

        return ApiResponse::success([
            'url' => $url,
            'expires_at' => $ttl->toIso8601String(),
        ]);
    }
}
