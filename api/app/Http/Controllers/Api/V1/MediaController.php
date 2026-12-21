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
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        return ApiResponse::success([
            'url' => self::resolveSignedUrl($media, $ttl),
            'expires_at' => $ttl->toIso8601String(),
        ]);
    }

    public static function resolveSignedUrl(MediaAsset $media, \DateTimeInterface $ttl): string
    {
        if ($media->disk === 's3') {
            try {
                return Storage::disk('s3')->temporaryUrl($media->path, $ttl);
            } catch (\Throwable) {
                // Fall back to signed API stream route
            }
        }

        return URL::temporarySignedRoute('api.v1.media.stream', $ttl, ['media' => $media->uuid]);
    }

    public function stream(MediaAsset $media): BinaryFileResponse|StreamedResponse
    {
        if (is_file($media->path)) {
            return response()->file($media->path, [
                'Content-Type' => $media->mime_type ?: 'application/octet-stream',
            ]);
        }

        abort_unless(Storage::disk($media->disk)->exists($media->path), 404);

        return Storage::disk($media->disk)->response($media->path, null, [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
        ]);
    }
}
