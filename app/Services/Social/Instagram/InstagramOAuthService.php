<?php

namespace App\Services\Social\Instagram;

use App\Enums\SocialPlatform;
use App\Models\OAuthTransaction;
use App\Services\Social\Contracts\OAuthProviderInterface;
use App\Services\Social\Contracts\ProfileDiscoveryInterface;
use App\Services\Social\Contracts\SocialProviderInterface;
use App\Services\Social\DTOs\DiscoveredProfileDTO;
use App\Services\Social\DTOs\OAuthTokenDTO;
use App\Services\Social\Registry\PlatformCapabilityRegistry;
use Exception;
use Illuminate\Support\Facades\Http;

class InstagramOAuthService implements SocialProviderInterface, OAuthProviderInterface, ProfileDiscoveryInterface
{
    protected string $appId;
    protected string $appSecret;
    protected string $graphVersion = 'v21.0';

    public function __construct()
    {
        $this->appId = (string) config('services.instagram.client_id', env('INSTAGRAM_CLIENT_ID', ''));
        $this->appSecret = (string) config('services.instagram.client_secret', env('INSTAGRAM_CLIENT_SECRET', ''));
    }

    public function getPlatform(): SocialPlatform
    {
        return SocialPlatform::INSTAGRAM;
    }

    public function getCapabilities(): array
    {
        return PlatformCapabilityRegistry::getCapabilities(SocialPlatform::INSTAGRAM);
    }

    public function getConfiguredScopes(): array
    {
        $configured = config('services.instagram.scopes');
        if (is_string($configured) && trim($configured) !== '') {
            return array_values(array_filter(array_map('trim', explode(',', $configured))));
        }

        return [
            'instagram_business_basic',
            'instagram_business_content_publish',
            'instagram_business_manage_comments',
            'instagram_business_manage_insights',
        ];
    }

    public function getAuthorizationUrl(OAuthTransaction $transaction): string
    {
        $params = http_build_query([
            'client_id' => $this->appId,
            'redirect_uri' => $transaction->redirect_url,
            'response_type' => 'code',
            'scope' => implode(',', $this->getConfiguredScopes()),
            'state' => $transaction->state_token,
        ]);

        return "https://www.instagram.com/oauth/authorize?{$params}";
    }

    public function handleCallback(string $code, OAuthTransaction $transaction): OAuthTokenDTO
    {
        // Strip trailing #_ appended by Instagram Login redirects
        $cleanCode = rtrim($code, '#_');

        $shortRes = Http::asForm()->post('https://api.instagram.com/oauth/access_token', [
            'client_id' => $this->appId,
            'client_secret' => $this->appSecret,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $transaction->redirect_url,
            'code' => $cleanCode,
        ]);

        if (!$shortRes->successful() || empty($shortRes->json('access_token'))) {
            throw new Exception('Instagram OAuth Error: ' . ($shortRes->json('error_message') ?? $shortRes->body()));
        }

        $shortToken = (string) $shortRes->json('access_token');
        $igUserId = (string) ($shortRes->json('user_id') ?? '');

        // Upgrade to 60-day long-lived Instagram token
        $longRes = Http::get('https://graph.instagram.com/access_token', [
            'grant_type' => 'ig_exchange_token',
            'client_secret' => $this->appSecret,
            'access_token' => $shortToken,
        ]);

        $longData = $longRes->successful() ? $longRes->json() : [];
        $accessToken = (string) ($longData['access_token'] ?? $shortToken);
        $expiresIn = (int) ($longData['expires_in'] ?? (60 * 86400));

        // Fetch Instagram Business / Creator profile details
        $meRes = Http::withToken($accessToken)->get("https://graph.instagram.com/{$this->graphVersion}/me", [
            'fields' => 'user_id,username,name,account_type,profile_picture_url',
        ]);

        $profile = $meRes->successful() ? $meRes->json() : [];
        $resolvedId = (string) ($profile['user_id'] ?? $profile['id'] ?? $igUserId ?: 'unknown');
        $username = (string) ($profile['username'] ?? '');
        $displayName = (string) ($profile['name'] ?: ($username ? "@{$username}" : 'Instagram Account'));

        return new OAuthTokenDTO(
            accessToken: $accessToken,
            expiresAt: now()->addSeconds($expiresIn),
            scopes: $this->getConfiguredScopes(),
            accountId: $resolvedId,
            accountName: $displayName,
            accountEmail: null,
            avatarUrl: $profile['profile_picture_url'] ?? null,
            raw: array_merge($longData, ['profile' => $profile])
        );
    }

    public function refreshToken(string $refreshToken): OAuthTokenDTO
    {
        $res = Http::get('https://graph.instagram.com/refresh_access_token', [
            'grant_type' => 'ig_refresh_token',
            'access_token' => $refreshToken,
        ]);

        if (!$res->successful() || empty($res->json('access_token'))) {
            throw new Exception('Instagram Token Refresh Error: ' . ($res->json('error.message') ?? $res->body()));
        }

        $data = $res->json();

        return new OAuthTokenDTO(
            accessToken: (string) $data['access_token'],
            expiresAt: now()->addSeconds((int) ($data['expires_in'] ?? (60 * 86400))),
            scopes: $this->getConfiguredScopes(),
            accountId: '',
            accountName: null,
            raw: $data
        );
    }

    public function discoverProfiles(OAuthTokenDTO $token): array
    {
        $profile = $token->raw['profile'] ?? [];
        $igId = (string) ($profile['user_id'] ?? $profile['id'] ?? $token->accountId);

        if ($igId === '' || $igId === 'unknown') {
            $meRes = Http::withToken($token->accessToken)->get("https://graph.instagram.com/{$this->graphVersion}/me", [
                'fields' => 'user_id,username,name,account_type,profile_picture_url',
            ]);
            if ($meRes->successful()) {
                $profile = $meRes->json();
                $igId = (string) ($profile['user_id'] ?? $profile['id'] ?? '');
            }
        }

        if ($igId === '') {
            return [];
        }

        $username = (string) ($profile['username'] ?? '');
        $name = (string) ($profile['name'] ?? $username ?: $token->accountName ?: 'Instagram Account');

        return [
            new DiscoveredProfileDTO(
                platform: SocialPlatform::INSTAGRAM->value,
                profileId: $igId,
                name: $name,
                username: $username,
                avatarUrl: $profile['profile_picture_url'] ?? $token->avatarUrl,
                profileUrl: $username ? "https://instagram.com/{$username}" : null,
                accessToken: $token->accessToken,
                capabilities: PlatformCapabilityRegistry::getCapabilities(SocialPlatform::INSTAGRAM),
                metadata: [
                    'auth_provider' => 'instagram_login',
                    'account_type' => $profile['account_type'] ?? 'BUSINESS',
                ]
            ),
        ];
    }
}

