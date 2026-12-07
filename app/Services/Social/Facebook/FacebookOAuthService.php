<?php

namespace App\Services\Social\Facebook;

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
use Illuminate\Support\Facades\Log;

class FacebookOAuthService implements SocialProviderInterface, OAuthProviderInterface, ProfileDiscoveryInterface
{
    protected string $graphVersion = 'v20.0';
    protected string $appId;
    protected string $appSecret;
    protected string $configId;

    public function __construct()
    {
        $this->appId = (string) config('services.facebook.client_id', env('META_APP_ID', ''));
        $this->appSecret = (string) config('services.facebook.client_secret', env('META_APP_SECRET', ''));
        $this->configId = (string) config('services.facebook.config_id', env('META_LOGIN_CONFIG_ID', ''));
    }

    public function getPlatform(): SocialPlatform
    {
        return SocialPlatform::FACEBOOK;
    }

    public function getCapabilities(): array
    {
        return PlatformCapabilityRegistry::getCapabilities(SocialPlatform::FACEBOOK);
    }

    /**
     * Resolve configured Meta OAuth permission scopes.
     *
     * @return array<int, string>
     */
    public function getConfiguredScopes(): array
    {
        $configuredScopes = config('services.facebook.scopes');
        if (is_array($configuredScopes)) {
            return array_values(array_filter(array_map('trim', $configuredScopes)));
        }

        if (is_string($configuredScopes) && !empty($configuredScopes)) {
            return array_values(array_filter(array_map('trim', explode(',', $configuredScopes))));
        }

        return [
            'pages_show_list',
            'pages_read_engagement',
            'pages_manage_posts',
            'instagram_basic',
            'instagram_content_publish',
        ];
    }

    public function getAuthorizationUrl(OAuthTransaction $transaction): string
    {
        $query = [
            'client_id' => $this->appId,
            'redirect_uri' => $transaction->redirect_url,
            'state' => $transaction->state_token,
            'response_type' => 'code',
        ];

        // Facebook Login for Business uses config_id instead of raw scope query parameters.
        if (!empty($this->configId)) {
            $query['config_id'] = $this->configId;
            $query['override_default_response_type'] = 'true';
        } else {
            $query['scope'] = implode(',', $this->getConfiguredScopes());
        }

        $params = http_build_query($query);

        return "https://www.facebook.com/{$this->graphVersion}/dialog/oauth?{$params}";
    }

    public function handleCallback(string $code, OAuthTransaction $transaction): OAuthTokenDTO
    {
        // 1. Exchange authorization code for short-lived user access token
        $response = Http::get("https://graph.facebook.com/{$this->graphVersion}/oauth/access_token", [
            'client_id' => $this->appId,
            'client_secret' => $this->appSecret,
            'redirect_uri' => $transaction->redirect_url,
            'code' => $code,
        ]);

        if (!$response->successful()) {
            throw new Exception("Facebook OAuth Error: " . ($response->json('error.message') ?? $response->body()));
        }

        $data = $response->json();
        $shortLivedToken = $data['access_token'];

        // 2. Exchange short-lived token for long-lived (60 days) user access token
        $longLivedResponse = Http::get("https://graph.facebook.com/{$this->graphVersion}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->appId,
            'client_secret' => $this->appSecret,
            'fb_exchange_token' => $shortLivedToken,
        ]);

        $longLivedData = $longLivedResponse->successful() ? $longLivedResponse->json() : $data;
        $accessToken = $longLivedData['access_token'];
        $expiresIn = $longLivedData['expires_in'] ?? (60 * 86400);

        // 3. Query user profile identity
        $meResponse = Http::withToken($accessToken)
            ->get("https://graph.facebook.com/{$this->graphVersion}/me", [
                'fields' => 'id,name,email,picture.type(large)',
            ]);

        $userData = $meResponse->successful() ? $meResponse->json() : [];

        return new OAuthTokenDTO(
            accessToken: $accessToken,
            expiresAt: now()->addSeconds((int)$expiresIn),
            scopes: $this->getConfiguredScopes(),
            accountId: $userData['id'] ?? 'unknown',
            accountName: $userData['name'] ?? 'Facebook User',
            accountEmail: $userData['email'] ?? null,
            avatarUrl: $userData['picture']['data']['url'] ?? null,
            raw: $longLivedData
        );
    }

    public function refreshToken(string $refreshToken): OAuthTokenDTO
    {
        // Facebook user tokens are re-exchanged; Page tokens generated from long-lived user tokens do not expire
        throw new Exception("Facebook access tokens must be refreshed via user re-authorization flow.");
    }

    public function discoverProfiles(OAuthTokenDTO $token): array
    {
        $profilesByKey = [];
        $primaryError = null;

        try {
            $pages = $this->fetchPaginatedEdge($token->accessToken, 'me/accounts', $this->pageDiscoveryFields());
            foreach ($pages as $page) {
                $this->appendPageAndLinkedInstagram($profilesByKey, $page, $token->accessToken);
            }
        } catch (Exception $e) {
            $primaryError = $e;
        }

        // Business Integration System User tokens ("<App> System User") expose business-assigned
        // pages and Instagram accounts via me/assigned_pages, me/assigned_instagram_accounts,
        // and business portfolio owned/client edges.
        foreach (['me/assigned_pages'] as $secondaryPageEdge) {
            try {
                $assignedPages = $this->fetchPaginatedEdge($token->accessToken, $secondaryPageEdge, $this->pageDiscoveryFields());
                foreach ($assignedPages as $page) {
                    $this->appendPageAndLinkedInstagram($profilesByKey, $page, $token->accessToken);
                }
            } catch (Exception $e) {
                Log::info("Meta {$secondaryPageEdge} fallback skipped", ['error' => $e->getMessage()]);
            }
        }

        try {
            $assignedIgAccounts = $this->fetchPaginatedEdge(
                $token->accessToken,
                'me/assigned_instagram_accounts',
                'id,username,name,profile_picture_url'
            );
            foreach ($assignedIgAccounts as $ig) {
                $this->appendStandaloneInstagram($profilesByKey, $ig, $token->accessToken);
            }
        } catch (Exception $e) {
            Log::info('Meta me/assigned_instagram_accounts fallback skipped', ['error' => $e->getMessage()]);
        }

        if (empty($profilesByKey)) {
            $this->discoverFromBusinessPortfolios($profilesByKey, $token->accessToken);
        }

        // Last resort for Business Login configs where granular_scopes contain selected target_ids
        // even when edge listings return empty.
        if (empty($profilesByKey) && !empty($this->appId) && !empty($this->appSecret)) {
            $this->discoverFromTokenGranularScopes($profilesByKey, $token->accessToken);
        }

        if (empty($profilesByKey) && $primaryError !== null) {
            throw $primaryError;
        }

        return array_values($profilesByKey);
    }

    protected function pageDiscoveryFields(): string
    {
        return 'id,name,category,access_token,picture.type(large),instagram_business_account{id,username,name,profile_picture_url},connected_instagram_account{id,username,profile_picture_url}';
    }

    /**
     * Fetch all paginated items from a Meta Graph edge.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchPaginatedEdge(string $accessToken, string $edge, string $fields): array
    {
        $items = [];
        $nextUrl = "https://graph.facebook.com/{$this->graphVersion}/{$edge}";
        $queryParams = [
            'fields' => $fields,
            'limit' => 100,
        ];

        do {
            $response = $queryParams !== null
                ? Http::withToken($accessToken)->get($nextUrl, $queryParams)
                : Http::withToken($accessToken)->get($nextUrl);

            if (!$response->successful()) {
                $errorMsg = $response->json('error.message') ?? "Failed to fetch {$edge} from Meta Graph API.";
                Log::warning("Meta {$edge} profile discovery failed", [
                    'status' => $response->status(),
                    'error' => $errorMsg,
                ]);
                throw new Exception("Meta Graph API error: {$errorMsg}");
            }

            foreach (($response->json('data') ?? []) as $row) {
                if (is_array($row)) {
                    $items[] = $row;
                }
            }

            $nextUrl = $response->json('paging.next');
            $queryParams = null;
        } while (!empty($nextUrl));

        return $items;
    }

    /**
     * Append a Facebook Page and its linked Instagram Business/Creator account without duplicates.
     */
    protected function appendPageAndLinkedInstagram(array &$profilesByKey, array $page, string $fallbackUserToken): void
    {
        $pageId = (string) ($page['id'] ?? '');
        if ($pageId === '') {
            return;
        }

        $pageAccessToken = !empty($page['access_token']) ? (string) $page['access_token'] : $fallbackUserToken;
        $fbKey = "facebook:{$pageId}";

        if (!isset($profilesByKey[$fbKey])) {
            $profilesByKey[$fbKey] = new DiscoveredProfileDTO(
                platform: SocialPlatform::FACEBOOK->value,
                profileId: $pageId,
                name: (string) ($page['name'] ?? 'Facebook Page'),
                username: null,
                avatarUrl: $page['picture']['data']['url'] ?? null,
                profileUrl: "https://facebook.com/{$pageId}",
                accessToken: $pageAccessToken,
                capabilities: PlatformCapabilityRegistry::getCapabilities(SocialPlatform::FACEBOOK),
                metadata: [
                    'category' => $page['category'] ?? 'General',
                ]
            );
        }

        $ig = $page['instagram_business_account'] ?? $page['connected_instagram_account'] ?? null;
        if (!empty($ig) && !empty($ig['id'])) {
            $this->appendStandaloneInstagram(
                $profilesByKey,
                $ig,
                $pageAccessToken,
                $page['picture']['data']['url'] ?? null,
                [
                    'linked_facebook_page_id' => $pageId,
                    'linked_facebook_page_name' => $page['name'] ?? null,
                ]
            );
        }
    }

    /**
     * Append an Instagram Business/Creator account without duplicates.
     */
    protected function appendStandaloneInstagram(
        array &$profilesByKey,
        array $ig,
        string $accessToken,
        ?string $fallbackAvatar = null,
        array $extraMetadata = []
    ): void {
        $igId = (string) ($ig['id'] ?? '');
        if ($igId === '') {
            return;
        }

        $igKey = "instagram:{$igId}";
        if (isset($profilesByKey[$igKey])) {
            return;
        }

        $igUsername = (string) ($ig['username'] ?? '');
        $profilesByKey[$igKey] = new DiscoveredProfileDTO(
            platform: SocialPlatform::INSTAGRAM->value,
            profileId: $igId,
            name: (string) ($igUsername ?: ($ig['name'] ?? 'Instagram Account')),
            username: $igUsername,
            avatarUrl: $ig['profile_picture_url'] ?? $fallbackAvatar,
            profileUrl: $igUsername ? "https://instagram.com/{$igUsername}" : null,
            accessToken: $accessToken,
            capabilities: PlatformCapabilityRegistry::getCapabilities(SocialPlatform::INSTAGRAM),
            metadata: $extraMetadata
        );
    }

    /**
     * Fallback: discover owned_pages, client_pages, and owned_instagram_accounts via Business Portfolios.
     */
    protected function discoverFromBusinessPortfolios(array &$profilesByKey, string $accessToken): void
    {
        try {
            $businesses = $this->fetchPaginatedEdge($accessToken, 'me/businesses', 'id,name');
            foreach ($businesses as $business) {
                $bizId = (string) ($business['id'] ?? '');
                if ($bizId === '') {
                    continue;
                }

                foreach (["{$bizId}/owned_pages", "{$bizId}/client_pages"] as $edge) {
                    try {
                        $pages = $this->fetchPaginatedEdge($accessToken, $edge, $this->pageDiscoveryFields());
                        foreach ($pages as $page) {
                            $this->appendPageAndLinkedInstagram($profilesByKey, $page, $accessToken);
                        }
                    } catch (Exception) {
                        // Ignore inaccessible business edges
                    }
                }

                try {
                    $igAccounts = $this->fetchPaginatedEdge(
                        $accessToken,
                        "{$bizId}/owned_instagram_accounts",
                        'id,username,name,profile_picture_url'
                    );
                    foreach ($igAccounts as $ig) {
                        $this->appendStandaloneInstagram($profilesByKey, $ig, $accessToken);
                    }
                } catch (Exception) {
                    // Ignore inaccessible IG edges
                }
            }
        } catch (Exception $e) {
            Log::info('Meta me/businesses fallback skipped', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Inspect debug_token granular_scopes and hydrate any explicitly granted Page/Instagram target IDs.
     */
    protected function discoverFromTokenGranularScopes(array &$profilesByKey, string $userOrSystemToken): void
    {
        try {
            $debugResponse = Http::get("https://graph.facebook.com/{$this->graphVersion}/debug_token", [
                'input_token' => $userOrSystemToken,
                'access_token' => "{$this->appId}|{$this->appSecret}",
            ]);

            if (!$debugResponse->successful()) {
                return;
            }

            $granularScopes = $debugResponse->json('data.granular_scopes') ?? [];
            $pageIds = [];
            $igIds = [];

            foreach ($granularScopes as $scopeEntry) {
                $scopeName = (string) ($scopeEntry['scope'] ?? '');
                $targetIds = $scopeEntry['target_ids'] ?? [];
                if (empty($targetIds) || !is_array($targetIds)) {
                    continue;
                }

                if (str_starts_with($scopeName, 'pages_')) {
                    $pageIds = array_merge($pageIds, $targetIds);
                } elseif (str_starts_with($scopeName, 'instagram_')) {
                    $igIds = array_merge($igIds, $targetIds);
                }
            }

            foreach (array_unique($pageIds) as $pageId) {
                $pageRes = Http::withToken($userOrSystemToken)->get(
                    "https://graph.facebook.com/{$this->graphVersion}/{$pageId}",
                    ['fields' => $this->pageDiscoveryFields()]
                );
                if ($pageRes->successful() && is_array($pageRes->json())) {
                    $this->appendPageAndLinkedInstagram($profilesByKey, $pageRes->json(), $userOrSystemToken);
                }
            }

            foreach (array_unique($igIds) as $igId) {
                if (isset($profilesByKey["instagram:{$igId}"])) {
                    continue;
                }
                $igRes = Http::withToken($userOrSystemToken)->get(
                    "https://graph.facebook.com/{$this->graphVersion}/{$igId}",
                    ['fields' => 'id,username,name,profile_picture_url']
                );
                if ($igRes->successful() && is_array($igRes->json())) {
                    $this->appendStandaloneInstagram($profilesByKey, $igRes->json(), $userOrSystemToken);
                }
            }
        } catch (Exception $e) {
            Log::info('Meta debug_token granular_scopes fallback skipped', ['error' => $e->getMessage()]);
        }
    }
}

