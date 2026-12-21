<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusinessController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\ContentGenerationController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\SocialController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public Health, Auth, OAuth Callback & Webhooks
    Route::get('/health', HealthController::class);

    Route::prefix('auth')->group(function () {
        Route::post('/otp/request', [AuthController::class, 'requestOtp']);
        Route::post('/otp/verify', [AuthController::class, 'verifyOtp']);
    });

    Route::get('/social/meta/callback', [SocialController::class, 'metaCallback']);
    Route::get('/webhooks/meta', [WebhookController::class, 'verifyMeta']);
    Route::post('/webhooks/meta', [WebhookController::class, 'handleMeta']);

    // Internal Private-Network AI Callback (HMAC-SHA256 verified)
    Route::post('/internal/ai/callback', [ContentGenerationController::class, 'internalCallback']);

    // Signed temporary media streaming (supports both local and private S3 assets)
    Route::get('/media/{media}/stream', [MediaController::class, 'stream'])
        ->middleware('signed')
        ->name('api.v1.media.stream');

    // Authenticated Routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/onboarding', [AuthController::class, 'completeOnboarding']);
        Route::post('/auth/fcm-token', [AuthController::class, 'updateFcmToken']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
        Route::put('/notifications/preferences', [NotificationController::class, 'updatePreferences']);

        // Businesses & Multi-Tenancy
        Route::get('/businesses', [BusinessController::class, 'index']);
        Route::post('/businesses', [BusinessController::class, 'store']);
        Route::get('/businesses/{business}', [BusinessController::class, 'show']);
        Route::put('/businesses/{business}', [BusinessController::class, 'update']);
        Route::put('/businesses/{business}/profile', [BusinessController::class, 'updateProfile']);

        // Products & Services
        Route::get('/businesses/{business}/products', [CatalogController::class, 'productsIndex']);
        Route::post('/businesses/{business}/products', [CatalogController::class, 'productStore']);
        Route::put('/businesses/{business}/products/{product}', [CatalogController::class, 'productUpdate']);
        Route::delete('/businesses/{business}/products/{product}', [CatalogController::class, 'productDestroy']);

        Route::get('/businesses/{business}/services', [CatalogController::class, 'servicesIndex']);
        Route::post('/businesses/{business}/services', [CatalogController::class, 'serviceStore']);
        Route::put('/businesses/{business}/services/{service}', [CatalogController::class, 'serviceUpdate']);
        Route::delete('/businesses/{business}/services/{service}', [CatalogController::class, 'serviceDestroy']);

        // Team Members & Roles
        Route::get('/businesses/{business}/members', [MemberController::class, 'index']);
        Route::post('/businesses/{business}/members', [MemberController::class, 'store']);
        Route::put('/businesses/{business}/members/{member}', [MemberController::class, 'updateRole']);
        Route::delete('/businesses/{business}/members/{member}', [MemberController::class, 'destroy']);

        // Media Assets
        Route::post('/businesses/{business}/media', [MediaController::class, 'store']);
        Route::get('/businesses/{business}/media/{media}/url', [MediaController::class, 'signedUrl']);

        // AI Generation
        Route::post('/businesses/{business}/ai/generate', [ContentGenerationController::class, 'generate']);
        Route::get('/businesses/{business}/ai/jobs/{job}', [ContentGenerationController::class, 'jobStatus']);

        // Content, Versioning, Mandatory Approval & Publishing
        Route::get('/businesses/{business}/content', [ContentController::class, 'index']);
        Route::get('/businesses/{business}/content/{content}', [ContentController::class, 'show']);
        Route::put('/businesses/{business}/content/{content}', [ContentController::class, 'update']);
        Route::post('/businesses/{business}/content/{content}/approve', [ContentController::class, 'approve']);
        Route::post('/businesses/{business}/content/{content}/reject', [ContentController::class, 'reject']);
        Route::post('/businesses/{business}/content/{content}/schedule', [ContentController::class, 'schedule']);

        // Social Accounts
        Route::get('/businesses/{business}/social', [SocialController::class, 'index']);
        Route::get('/businesses/{business}/social/meta/connect', [SocialController::class, 'connectMeta']);

        // Admin APIs (Super Admin RBAC)
        Route::middleware('super_admin')->prefix('admin')->group(function () {
            Route::get('/{section}', [AdminController::class, 'section']);
        });
    });
});
