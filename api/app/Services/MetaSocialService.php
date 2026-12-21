<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ContentItem;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class MetaSocialService
{
    public function isConfigured(): bool
    {
        return ! empty(config('saas.meta.app_id')) && ! empty(config('saas.meta.app_secret'));
    }

    public function buildOAuthUrl(Business $business, int $userId): string
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('Meta App credentials are not configured.');
        }

        $state = Str::random(40);
        Cache::put("meta_oauth_state:{$state}", [
            'business_id' => $business->id,
            'user_id' => $userId,
        ], now()->addMinutes(10));

        $query = http_build_query([
            'client_id' => config('saas.meta.app_id'),
            'redirect_uri' => config('saas.meta.redirect_uri'),
            'state' => $state,
            'scope' => 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish',
            'response_type' => 'code',
        ]);

        return sprintf('https://www.facebook.com/%s/dialog/oauth?%s', config('saas.meta.graph_version', 'v21.0'), $query);
    }

    public function handleCallback(string $state, string $code): array
    {
        $stateData = Cache::pull("meta_oauth_state:{$state}");
        if (! $stateData) {
            throw new \RuntimeException('Invalid or expired OAuth state.');
        }

        $graph = config('saas.meta.graph_version', 'v21.0');
        $tokenRes = Http::get("https://graph.facebook.com/{$graph}/oauth/access_token", [
            'client_id' => config('saas.meta.app_id'),
            'client_secret' => config('saas.meta.app_secret'),
            'redirect_uri' => config('saas.meta.redirect_uri'),
            'code' => $code,
        ])->throw()->json();

        $userToken = $tokenRes['access_token'];
        $pagesRes = Http::get("https://graph.facebook.com/{$graph}/me/accounts", [
            'access_token' => $userToken,
            'fields' => 'id,name,access_token,instagram_business_account{id,username}',
        ])->throw()->json();

        $connected = [];
        foreach ($pagesRes['data'] ?? [] as $page) {
            $fb = SocialAccount::updateOrCreate(
                [
                    'business_id' => $stateData['business_id'],
                    'platform' => 'facebook_page',
                    'platform_account_id' => $page['id'],
                ],
                [
                    'provider' => 'meta',
                    'account_name' => $page['name'],
                    'access_token_encrypted' => Crypt::encryptString($page['access_token']),
                    'status' => 'connected',
                ]
            );
            $connected[] = $fb;

            if (! empty($page['instagram_business_account']['id'])) {
                $ig = $page['instagram_business_account'];
                $connected[] = SocialAccount::updateOrCreate(
                    [
                        'business_id' => $stateData['business_id'],
                        'platform' => 'instagram_business',
                        'platform_account_id' => $ig['id'],
                    ],
                    [
                        'provider' => 'meta',
                        'account_name' => '@' . ($ig['username'] ?? $ig['id']),
                        'access_token_encrypted' => Crypt::encryptString($page['access_token']),
                        'status' => 'connected',
                    ]
                );
            }
        }

        return $connected;
    }

    public function publishToAccount(SocialAccount $account, ContentItem $content): array
    {
        if ($account->status !== 'connected') {
            throw new \RuntimeException("Social account {$account->account_name} is {$account->status}. Reauthorization required.");
        }

        $token = Crypt::decryptString($account->access_token_encrypted);
        $graph = config('saas.meta.graph_version', 'v21.0');
        $version = $content->currentVersion;
        $hashtags = $version?->hashtags ? implode(' ', $version->hashtags) : '';
        $message = trim(($version?->caption ?? '') . "\n\n" . $hashtags);

        if ($account->platform === 'facebook_page') {
            $res = Http::post("https://graph.facebook.com/{$graph}/{$account->platform_account_id}/feed", [
                'message' => $message,
                'access_token' => $token,
            ])->throw()->json();

            return [
                'platform_post_id' => $res['id'],
                'permalink' => null,
            ];
        }

        throw new \RuntimeException("Publishing for platform {$account->platform} requires media URL container creation.");
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signatureHeader): bool
    {
        $secret = config('saas.meta.app_secret');
        if (! $secret || ! $signatureHeader || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signatureHeader);
    }
}
