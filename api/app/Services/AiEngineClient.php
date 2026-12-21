<?php

namespace App\Services;

use App\Models\GenerationJob;
use Illuminate\Support\Facades\Http;

class AiEngineClient
{
    public function signPayload(string $rawJson): string
    {
        return hash_hmac('sha256', $rawJson, (string) config('saas.ai.internal_secret'));
    }

    public function verifySignature(string $rawBody, ?string $signature): bool
    {
        if (! $signature) {
            return false;
        }

        $expected = $this->signPayload($rawBody);

        return hash_equals($expected, $signature);
    }

    public function submitJob(GenerationJob $job): array
    {
        $payload = [
            'job_uuid' => $job->uuid,
            'business_uuid' => $job->business->uuid,
            'job_type' => $job->job_type,
            'idempotency_key' => $job->idempotency_key,
            'callback_url' => config('saas.ai.callback_url'),
            'provider' => $job->provider,
            'payload' => $job->input_payload,
        ];

        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = $this->signPayload($raw);

        $response = Http::timeout((int) config('saas.ai.timeout_seconds', 30))
            ->withHeaders([
                'Content-Type' => 'application/json',
                'X-Internal-Signature' => $signature,
            ])
            ->withBody($raw, 'application/json')
            ->post(config('saas.ai.service_url') . '/internal/jobs');

        $response->throw();

        return $response->json();
    }
}
