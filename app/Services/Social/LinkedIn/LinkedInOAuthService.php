<?php

namespace App\Services\Social\LinkedIn;

use App\Enums\SocialPlatform;
use App\Models\OAuthTransaction;
use App\Services\Social\Contracts\OAuthProviderInterface;
use App\Services\Social\Contracts\ProfileDiscoveryInterface;
use App\Services\Social\DTOs\DiscoveredProfileDTO;
use App\Services\Social\DTOs\OAuthTokenDTO;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LinkedInOAuthService implements OAuthProviderInterface, ProfileDiscoveryInterface
{
    protected string $authUrl = 'https://www.linkedin.com/oauth/v2/authorization';
    protected string $tokenUrl = 'https://www.linkedin.com/oauth/v2/accessToken';
    protected string $apiBase = 'https://api.linkedin.com/v2';

    public function getPlatform(): SocialPlatform
    {
        return SocialPlatform::LINKEDIN;
    }

    public function getConfiguredScopes(): array
    {
        $customScopes = config('services.linkedin.scopes');
        if (is_string($customScopes) && trim($customScopes) !== '') {
            return array_values(array_unique(
                preg_split('/[\s,]+/', trim($customScopes), -1, PREG_SPLIT_NO_EMPTY) ?: []
            ));
        }

        $scopes = [
            'openid',
            'profile',
            'email',
            'w_member_social',
        ];

        // Community Management API scopes require LinkedIn App Review; opt-in via .env
        if (filter_var(config('services.linkedin.org_scopes', false), FILTER_VALIDATE_BOOLEAN)) {
            $scopes[] = 'rw_organization_admin';
            $scopes[] = 'w_organization_social';
            $scopes[] = 'r_organization_social';
        }

        return array_values(array_unique($scopes));
    }

    public function getAuthorizationUrl(OAuthTransaction $transaction): string
    {
        $clientId = config('services.linkedin.client_id', env('LINKEDIN_CLIENT_ID', 'mock_linkedin_client_id'));
        $redirectUri = route('oauth.callback', ['platform' => 'linkedin']);
        $scopes = $this->getConfiguredScopes();

        $params = [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $transaction->redirect_url ?? $redirectUri,
            'state' => $transaction->state_token ?? $transaction->state,
            'scope' => implode(' ', $scopes),
        ];

        return $this->authUrl . '?' . http_build_query($params);
    }

    public function handleCallback(string $code, OAuthTransaction $transaction): OAuthTokenDTO
    {
        $clientId = config('services.linkedin.client_id', env('LINKEDIN_CLIENT_ID', 'mock_linkedin_client_id'));
        $clientSecret = config('services.linkedin.client_secret', env('LINKEDIN_CLIENT_SECRET', 'mock_linkedin_secret'));
        $redirectUri = $transaction->redirect_url ?? route('oauth.callback', ['platform' => 'linkedin']);

        // Offline / testing mock response
        if (app()->environment('testing') && !config('services.linkedin.live_oauth', false)) {
            return new OAuthTokenDTO(
                accessToken: 'mock_linkedin_access_token_' . time(),
                refreshToken: 'mock_linkedin_refresh_token',
                expiresAt: now()->addDays(60),
                scopes: ['openid', 'profile', 'w_member_social', 'w_organization_social'],
                accountId: 'urn:li:person:mock_linkedin_user',
                accountName: 'John Doe, MBA',
                accountEmail: 'john@example.com',
                raw: ['id' => 'mock_linkedin_user']
            );
        }

        $response = Http::asForm()->post($this->tokenUrl, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ]);

        if ($response->failed()) {
            throw new Exception("LinkedIn token exchange failed: " . $response->body());
        }

        $data = $response->json();
        $accessToken = $data['access_token'];
        $grantedScopes = array_values(array_filter(
            preg_split('/[\s,]+/', trim((string) ($data['scope'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: $this->getConfiguredScopes()
        ));

        // Fetch Member Identity (supports OpenID /v2/userinfo and Community-only /v2/me fallback)
        $identity = $this->fetchMemberIdentity($accessToken);

        return new OAuthTokenDTO(
            accessToken: $accessToken,
            refreshToken: $data['refresh_token'] ?? null,
            expiresAt: isset($data['expires_in']) ? now()->addSeconds((int)$data['expires_in']) : now()->addDays(60),
            scopes: $grantedScopes,
            accountId: $identity['id'] ?? 'unknown_linkedin_user',
            accountName: $identity['name'] ?? 'LinkedIn Member',
            accountEmail: $identity['email'] ?? null,
            raw: $data
        );
    }

    public function refreshToken(string $refreshToken): OAuthTokenDTO
    {
        $clientId = config('services.linkedin.client_id', env('LINKEDIN_CLIENT_ID', 'mock_linkedin_client_id'));
        $clientSecret = config('services.linkedin.client_secret', env('LINKEDIN_CLIENT_SECRET', 'mock_linkedin_secret'));

        if (app()->environment('testing') && !config('services.linkedin.live_oauth', false)) {
            return new OAuthTokenDTO(
                accessToken: 'mock_refreshed_linkedin_token_' . time(),
                refreshToken: $refreshToken,
                expiresAt: now()->addDays(60),
                scopes: ['w_member_social'],
                raw: ['refreshed' => true]
            );
        }

        $response = Http::asForm()->post($this->tokenUrl, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ]);

        if ($response->failed()) {
            throw new Exception("LinkedIn token refresh failed: " . $response->body());
        }

        $data = $response->json();

        return new OAuthTokenDTO(
            accessToken: $data['access_token'],
            refreshToken: $data['refresh_token'] ?? $refreshToken,
            expiresAt: isset($data['expires_in']) ? now()->addSeconds((int)$data['expires_in']) : now()->addDays(60),
            scopes: explode(' ', $data['scope'] ?? ''),
            raw: $data
        );
    }

    public function discoverProfiles(OAuthTokenDTO $token): array
    {
        $accessToken = $token->accessToken;

        if (app()->environment('testing') && !config('services.linkedin.live_oauth', false)) {
            return [
                new DiscoveredProfileDTO(
                    platform: SocialPlatform::LINKEDIN->value,
                    profileId: 'urn:li:person:mock_linkedin_user_123',
                    name: 'John Doe (Personal Profile)',
                    username: 'johndoe',
                    avatarUrl: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?w=100',
                    profileUrl: 'https://linkedin.com/in/johndoe',
                    accessToken: $accessToken,
                    capabilities: [
                        'supports_text' => true,
                        'supports_images' => true,
                        'supports_video' => true,
                        'supports_scheduling' => true,
                    ]
                ),
                new DiscoveredProfileDTO(
                    platform: SocialPlatform::LINKEDIN->value,
                    profileId: 'urn:li:organization:mock_company_987654',
                    name: 'Acme Technologies Inc. (Company Page)',
                    username: 'acme-technologies',
                    avatarUrl: 'https://images.unsplash.com/photo-1570295999919-56ceb5ecca61?w=100',
                    profileUrl: 'https://linkedin.com/company/acme-technologies',
                    accessToken: $accessToken,
                    capabilities: [
                        'supports_text' => true,
                        'supports_images' => true,
                        'supports_video' => true,
                        'supports_scheduling' => true,
                        'supports_comments' => true,
                        'supports_analytics' => true,
                    ]
                ),
            ];
        }

        $profiles = [];

        try {
            $scopes = $token->scopes ?? [];
            $canPostPersonal = empty($scopes) || in_array('w_member_social', $scopes, true);
            $canDiscoverOrgs = empty($scopes) || !empty(array_intersect($scopes, [
                'rw_organization_admin',
                'w_organization_social',
                'r_organization_social',
            ]));

            // 1. Personal Profile (only when member posting scope is granted)
            if ($canPostPersonal) {
                $identity = $this->fetchMemberIdentity($accessToken);
                if (!empty($identity['id'])) {
                    $personUrn = str_starts_with($identity['id'], 'urn:li:person:')
                        ? $identity['id']
                        : "urn:li:person:{$identity['id']}";
                    $memberName = $identity['name'] ?? 'LinkedIn User';
                    $profiles[] = new DiscoveredProfileDTO(
                        platform: SocialPlatform::LINKEDIN->value,
                        profileId: $personUrn,
                        name: $memberName . ' (Personal Profile)',
                        username: strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $memberName) ?: 'linkedinuser'),
                        avatarUrl: $identity['picture'] ?? null,
                        accessToken: $accessToken,
                        capabilities: [
                            'supports_text' => true,
                            'supports_images' => true,
                            'supports_video' => true,
                            'supports_scheduling' => true,
                        ],
                        metadata: ['account_type' => 'personal']
                    );
                }
            }

            // 2. Organization Company Pages
            if ($canDiscoverOrgs) {
                $orgResponse = Http::withToken($accessToken)
                    ->get("{$this->apiBase}/organizationalEntityAcls?q=roleAssignee&state=APPROVED");

                if ($orgResponse->successful()) {
                    $elements = $orgResponse->json('elements') ?? [];
                    foreach ($elements as $el) {
                        $orgUrn = $el['organizationalTarget'] ?? null;
                        if (!$orgUrn) continue;

                        // Fetch Org Name
                        $orgId = str_replace('urn:li:organization:', '', $orgUrn);
                        $detailsResponse = Http::withToken($accessToken)
                            ->get("{$this->apiBase}/organizations/{$orgId}");

                        $orgName = $detailsResponse->json('localizedName') ?? "LinkedIn Company Page ({$orgId})";
                        $vanityName = $detailsResponse->json('vanityName');

                        $profiles[] = new DiscoveredProfileDTO(
                            platform: SocialPlatform::LINKEDIN->value,
                            profileId: $orgUrn,
                            name: $orgName . ' (Company Page)',
                            username: $vanityName ?: null,
                            profileUrl: $vanityName ? "https://www.linkedin.com/company/{$vanityName}" : null,
                            accessToken: $accessToken,
                            capabilities: [
                                'supports_text' => true,
                                'supports_images' => true,
                                'supports_video' => true,
                                'supports_scheduling' => true,
                                'supports_comments' => true,
                                'supports_analytics' => true,
                            ],
                            metadata: ['account_type' => 'organization']
                        );
                    }
                }
            }
        } catch (Exception $e) {
            Log::error("LinkedIn discovery error: " . $e->getMessage());
        }

        return $profiles;
    }

    /**
     * Resolve member ID/name across OpenID Connect (/v2/userinfo) and Community Management (/v2/me).
     */
    private function fetchMemberIdentity(string $accessToken): array
    {
        $userResponse = Http::withToken($accessToken)->get('https://api.linkedin.com/v2/userinfo');
        if ($userResponse->successful()) {
            $userData = $userResponse->json() ?? [];
            if (!empty($userData['sub'])) {
                return [
                    'id' => $userData['sub'],
                    'name' => $userData['name'] ?? 'LinkedIn Member',
                    'email' => $userData['email'] ?? null,
                    'picture' => $userData['picture'] ?? null,
                ];
            }
        }

        $meResponse = Http::withToken($accessToken)->get("{$this->apiBase}/me");
        if ($meResponse->successful()) {
            $meData = $meResponse->json() ?? [];
            $fullName = trim(($meData['localizedFirstName'] ?? '') . ' ' . ($meData['localizedLastName'] ?? ''));

            return [
                'id' => $meData['id'] ?? null,
                'name' => $fullName !== '' ? $fullName : 'LinkedIn Member',
                'email' => null,
                'picture' => null,
            ];
        }

        return [];
    }
}
