<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $dbOk = false;
        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        $redisOk = false;
        try {
            Redis::connection()->ping();
            $redisOk = true;
        } catch (\Throwable) {
            $redisOk = false;
        }

        return ApiResponse::success([
            'service' => 'rs-digital-api',
            'status' => $dbOk ? 'healthy' : 'degraded',
            'database' => $dbOk ? 'up' : 'down',
            'redis' => $redisOk ? 'up' : 'down',
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
