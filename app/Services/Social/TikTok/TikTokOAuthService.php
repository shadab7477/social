<?php

namespace App\Services\Social\TikTok;

use App\Enums\SocialPlatform;
use App\Models\OAuthTransaction;
use App\Services\Social\Contracts\OAuthProviderInterface;
use App\Services\Social\Contracts\ProfileDiscoveryInterface;
use App\Services\Social\DTOs\DiscoveredProfileDTO;
use App\Services\Social\DTOs\OAuthTokenDTO;
use App\Services\Social\Registry\PlatformCapabilityRegistry;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TikTokOAuthService implements OAuthProviderInterface, ProfileDiscoveryInterface
{
    protected string $authUrl = 'https://www.tiktok.com/v2/auth/authorize/';

    protected function apiBase(): string
    {
        return rtrim(config('services.tiktok.api_base', 'https://open.tiktokapis.com/v2'), '/');
    }

    public function getPlatform(): SocialPlatform
    {
        return SocialPlatform::TIKTOK;
    }

    /**
     * Resolve configured TikTok OAuth scopes.
     *
     * @return array<int, string>
     */
    public function getConfiguredScopes(): array
    {
        $configured = config('services.tiktok.scopes', 'user.info.basic,video.publish');
        if (is_array($configured)) {
            return array_values(array_filter(array_map('trim', $configured)));
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $configured))));
    }

    public function getAuthorizationUrl(OAuthTransaction $transaction): string
    {
        $clientKey = (string) config('services.tiktok.client_key', 'mock_tiktok_client_key');
        $redirectUri = $transaction->redirect_url ?? route('oauth.callback', ['platform' => 'tiktok']);
        $codeVerifier = (string) ($transaction->code_verifier ?? '');

        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $params = [
            'client_key' => $clientKey,
            'scope' => implode(',', $this->getConfiguredScopes()),
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'state' => $transaction->state_token ?? $transaction->state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ];

        return $this->authUrl . '?' . http_build_query($params);
    }

    public function handleCallback(string $code, OAuthTransaction $transaction): OAuthTokenDTO
    {
        $clientKey = (string) config('services.tiktok.client_key', 'mock_tiktok_client_key');
        $clientSecret = (string) config('services.tiktok.client_secret', 'mock_tiktok_secret');
        $redirectUri = $transaction->redirect_url ?? route('oauth.callback', ['platform' => 'tiktok']);

        if (app()->environment('testing') && !config('services.tiktok.live_oauth', false)) {
            return new OAuthTokenDTO(
                accessToken: 'mock_tiktok_access_token_' . time(),
                refreshToken: 'mock_tiktok_refresh_token',
                expiresAt: now()->addHours(24),
                refreshTokenExpiresAt: now()->addDays(365),
                scopes: $this->getConfiguredScopes(),
                accountId: 'tt_open_id_mock_123',
                accountName: 'Creator Studio (TikTok)',
                avatarUrl: null,
                raw: [
                    'open_id' => 'tt_open_id_mock_123',
                    'display_name' => 'Creator Studio',
                ]
            );
        }

        $response = Http::asForm()->post($this->apiBase() . '/oauth/token/', [
            'client_key' => $clientKey,
            'client_secret' => $clientSecret,
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code_verifier' => (string) ($transaction->code_verifier ?? ''),
        ]);

        if ($response->failed() || !empty($response->json('error'))) {
            $errMsg = $response->json('error_description') ?? $response->json('error') ?? $response->body();
            throw new Exception("TikTok token exchange failed: {$errMsg}");
        }

        $data = $response->json() ?? [];
        $accessToken = (string) ($data['access_token'] ?? '');

        if (empty($accessToken)) {
            throw new Exception('TikTok OAuth response did not contain an access_token.');
        }

        $userInfo = $this->fetchUserInfo($accessToken);
        $openId = (string) ($userInfo['open_id'] ?? $data['open_id'] ?? 'tiktok_user');
        $displayName = (string) ($userInfo['display_name'] ?? 'TikTok Creator');

        return new OAuthTokenDTO(
            accessToken: $accessToken,
            refreshToken: $data['refresh_token'] ?? null,
            expiresAt: isset($data['expires_in']) ? now()->addSeconds((int) $data['expires_in']) : now()->addHours(24),
            refreshTokenExpiresAt: isset($data['refresh_expires_in']) ? now()->addSeconds((int) $data['refresh_expires_in']) : now()->addDays(365),
            scopes: isset($data['scope']) ? array_values(array_filter(explode(',', (string) $data['scope']))) : $this->getConfiguredScopes(),
            accountId: $openId,
            accountName: $displayName,
            avatarUrl: $userInfo['avatar_url'] ?? null,
            raw: array_merge($data, $userInfo)
        );
    }

    public function refreshToken(string $refreshToken): OAuthTokenDTO
    {
        $clientKey = (string) config('services.tiktok.client_key', 'mock_tiktok_client_key');
        $clientSecret = (string) config('services.tiktok.client_secret', 'mock_tiktok_secret');

        if (app()->environment('testing') && !config('services.tiktok.live_oauth', false)) {
            return new OAuthTokenDTO(
                accessToken: 'mock_refreshed_tiktok_token_' . time(),
                refreshToken: $refreshToken,
                expiresAt: now()->addHours(24),
                scopes: $this->getConfiguredScopes(),
                raw: ['refreshed' => true]
            );
        }

        $response = Http::asForm()->post($this->apiBase() . '/oauth/token/', [
            'client_key' => $clientKey,
            'client_secret' => $clientSecret,
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);

        if ($response->failed() || !empty($response->json('error'))) {
            $errMsg = $response->json('error_description') ?? $response->json('error') ?? $response->body();
            throw new Exception("TikTok token refresh failed: {$errMsg}");
        }

        $data = $response->json() ?? [];

        return new OAuthTokenDTO(
            accessToken: (string) ($data['access_token'] ?? ''),
            refreshToken: $data['refresh_token'] ?? $refreshToken,
            expiresAt: isset($data['expires_in']) ? now()->addSeconds((int) $data['expires_in']) : now()->addHours(24),
            refreshTokenExpiresAt: isset($data['refresh_expires_in']) ? now()->addSeconds((int) $data['refresh_expires_in']) : null,
            scopes: isset($data['scope']) ? array_values(array_filter(explode(',', (string) $data['scope']))) : $this->getConfiguredScopes(),
            raw: $data
        );
    }

    public function discoverProfiles(OAuthTokenDTO $token): array
    {
        if (app()->environment('testing') && !config('services.tiktok.live_oauth', false)) {
            return [
                new DiscoveredProfileDTO(
                    platform: SocialPlatform::TIKTOK->value,
                    profileId: 'tt_open_id_mock_123',
                    name: 'Creator Studio (TikTok)',
                    username: 'creatorstudio',
                    avatarUrl: null,
                    profileUrl: 'https://www.tiktok.com',
                    accessToken: $token->accessToken,
                    capabilities: PlatformCapabilityRegistry::getCapabilities(SocialPlatform::TIKTOK),
                    metadata: ['open_id' => 'tt_open_id_mock_123']
                ),
            ];
        }

        $userInfo = $this->fetchUserInfo($token->accessToken);
        $openId = (string) ($userInfo['open_id'] ?? $token->accountId ?? '');

        if (empty($openId)) {
            return [];
        }

        $displayName = (string) ($userInfo['display_name'] ?? $token->accountName ?? 'TikTok Creator');

        return [
            new DiscoveredProfileDTO(
                platform: SocialPlatform::TIKTOK->value,
                profileId: $openId,
                name: $displayName,
                username: $userInfo['username'] ?? null,
                avatarUrl: $userInfo['avatar_url'] ?? $token->avatarUrl,
                profileUrl: !empty($userInfo['username']) ? "https://www.tiktok.com/@{$userInfo['username']}" : 'https://www.tiktok.com',
                accessToken: $token->accessToken,
                capabilities: PlatformCapabilityRegistry::getCapabilities(SocialPlatform::TIKTOK),
                metadata: [
                    'open_id' => $openId,
                    'union_id' => $userInfo['union_id'] ?? null,
                ]
            ),
        ];
    }

    /**
     * Fetch authenticated TikTok user profile via Login Kit v2.
     */
    protected function fetchUserInfo(string $accessToken): array
    {
        try {
            $res = Http::withToken($accessToken)
                ->timeout(15)
                ->get($this->apiBase() . '/user/info/', [
                    'fields' => 'open_id,union_id,avatar_url,display_name',
                ]);

            if ($res->successful()) {
                return $res->json('data.user') ?? [];
            }

            Log::warning('TikTok user/info fetch failed', [
                'status' => $res->status(),
                'body' => $res->body(),
            ]);
        } catch (Exception $e) {
            Log::warning('TikTok user/info exception: ' . $e->getMessage());
        }

        return [];
    }
}

