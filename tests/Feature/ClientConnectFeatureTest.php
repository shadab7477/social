<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\SocialPlatform;
use App\Models\OAuthTransaction;
use App\Models\SocialConnection;
use App\Models\SocialProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\DTOs\DiscoveredProfileDTO;
use App\Services\Social\DTOs\OAuthTokenDTO;
use App\Services\Social\Facebook\FacebookOAuthService;
use App\Services\Social\Registry\SocialProviderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ClientConnectFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_view_public_connect_page(): void
    {
        $owner = User::factory()->create(['name' => 'Agency Boss']);
        $workspace = Workspace::create([
            'owner_id' => $owner->id,
            'name' => 'Acme Restaurant',
            'is_active' => true,
        ]);

        $response = $this->get(route('client-connect.show', ['uuid' => $workspace->uuid]));

        $response->assertOk();
        $response->assertSee('Acme Restaurant');
        $response->assertSee('Agency Boss');
        $response->assertSee('Connect Facebook & IG', false);
        $response->assertDontSee('Connect TikTok');
        $response->assertDontSee('Bluesky');

        $activePlatforms = SocialPlatform::activeCases();
        $this->assertNotContains(SocialPlatform::TIKTOK, $activePlatforms);
        $this->assertNotContains(SocialPlatform::BLUESKY, $activePlatforms);

        $this->get('/')->assertOk()->assertDontSee('TikTok')->assertDontSee('Bluesky');
    }

    public function test_client_connect_initiates_oauth_handshake(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::create([
            'owner_id' => $owner->id,
            'name' => 'Acme Client Two',
            'is_active' => true,
        ]);

        // Facebook direct redirect
        $response = $this->get(route('client-connect.oauth', [
            'uuid' => $workspace->uuid,
            'platform' => 'facebook',
        ]));

        $response->assertRedirect();
        $this->assertStringContainsString('facebook.com', $response->headers->get('Location'));

        $this->assertDatabaseHas('oauth_transactions', [
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'platform' => 'facebook',
        ]);

        // Direct Instagram connect URL redirects straight to Meta dialog
        $igResponse = $this->get(route('client-connect.oauth', [
            'uuid' => $workspace->uuid,
            'platform' => 'instagram',
        ]));

        $igResponse->assertRedirect();
        $this->assertStringContainsString('facebook.com', $igResponse->headers->get('Location'));
    }

    public function test_client_oauth_callback_auto_imports_profiles_and_redirects_to_success(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::create([
            'owner_id' => $owner->id,
            'name' => 'Acme Client Three',
            'is_active' => true,
        ]);

        $transaction = OAuthTransaction::create([
            'state_token' => 'client_test_token_xyz_123',
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'platform' => 'facebook',
            'redirect_url' => route('oauth.callback', ['platform' => 'facebook']),
            'is_consumed' => false,
            'expires_at' => now()->addMinutes(15),
        ]);

        // Mock OAuth provider
        $mockProvider = Mockery::mock(FacebookOAuthService::class);
        $mockTokenDto = new OAuthTokenDTO(
            accessToken: 'client_fb_token',
            refreshToken: null,
            expiresAt: now()->addDays(60),
            refreshTokenExpiresAt: null,
            scopes: ['pages_manage_posts'],
            accountId: 'client_fb_user_99',
            accountName: 'Client Facebook Owner',
            accountEmail: 'client@brand.com',
            avatarUrl: 'https://cdn.example.com/client.jpg',
            raw: [],
        );

        $mockDiscoveredProfile = new DiscoveredProfileDTO(
            platform: 'facebook',
            profileId: 'fb_page_888',
            name: 'Client Main Page',
            username: 'clientbrand',
            avatarUrl: 'https://cdn.example.com/page.jpg',
            profileUrl: 'https://facebook.com/clientbrand',
            accessToken: 'page_token_888',
            capabilities: ['posts', 'photos'],
            metadata: [],
        );

        $mockProvider->shouldReceive('handleCallback')
            ->once()
            ->andReturn($mockTokenDto);

        $mockProvider->shouldReceive('discoverProfiles')
            ->once()
            ->andReturn([$mockDiscoveredProfile]);

        $this->instance(FacebookOAuthService::class, $mockProvider);

        // Guest user hits callback with client connect session
        $response = $this->withSession([
            'client_connect_uuid' => $workspace->uuid,
            'client_connect_state' => 'client_test_token_xyz_123',
            'client_connect_workspace_id' => $workspace->id,
        ])->get(route('oauth.callback', [
            'platform' => 'facebook',
            'state' => 'client_test_token_xyz_123',
            'code' => 'fb_auth_code_sample',
        ]));

        $response->assertRedirect(route('client-connect.success', ['uuid' => $workspace->uuid]));

        $this->assertDatabaseHas('social_connections', [
            'workspace_id' => $workspace->id,
            'account_id' => 'client_fb_user_99',
            'account_name' => 'Client Facebook Owner',
        ]);

        $this->assertDatabaseHas('social_profiles', [
            'workspace_id' => $workspace->id,
            'profile_id' => 'fb_page_888',
            'name' => 'Client Main Page',
        ]);
    }

    public function test_client_oauth_error_redirects_back_to_client_connect_page(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::create([
            'owner_id' => $owner->id,
            'name' => 'Acme Client Four',
            'is_active' => true,
        ]);

        $response = $this->withSession([
            'client_connect_uuid' => $workspace->uuid,
        ])->get(route('oauth.callback', [
            'platform' => 'facebook',
            'error' => 'access_denied',
            'error_description' => 'App not active: This app is not currently accessible.',
        ]));

        $response->assertRedirect(route('client-connect.show', ['uuid' => $workspace->uuid]));
        $response->assertSessionHas('error');
    }

    public function test_client_oauth_with_zero_discovered_profiles_shows_actionable_error(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::create([
            'owner_id' => $owner->id,
            'name' => 'Acme Client Five',
            'is_active' => true,
        ]);

        OAuthTransaction::create([
            'state_token' => 'client_empty_profiles_token',
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'platform' => 'facebook',
            'redirect_url' => route('oauth.callback', ['platform' => 'facebook']),
            'is_consumed' => false,
            'expires_at' => now()->addMinutes(15),
        ]);

        $mockProvider = Mockery::mock(FacebookOAuthService::class);
        $mockProvider->shouldReceive('handleCallback')->once()->andReturn(new OAuthTokenDTO(
            accessToken: 'client_fb_token',
            refreshToken: null,
            expiresAt: now()->addDays(60),
            refreshTokenExpiresAt: null,
            scopes: ['pages_show_list'],
            accountId: 'client_fb_user_empty',
            accountName: 'Empty Page User',
            accountEmail: null,
            avatarUrl: null,
            raw: [],
        ));
        $mockProvider->shouldReceive('discoverProfiles')->once()->andReturn([]);

        $this->instance(FacebookOAuthService::class, $mockProvider);

        $response = $this->withSession([
            'client_connect_uuid' => $workspace->uuid,
            'client_connect_state' => 'client_empty_profiles_token',
            'client_connect_workspace_id' => $workspace->id,
        ])->get(route('oauth.callback', [
            'platform' => 'facebook',
            'state' => 'client_empty_profiles_token',
            'code' => 'fb_code_123',
        ]));

        $response->assertRedirect(route('client-connect.show', ['uuid' => $workspace->uuid]));
        $response->assertSessionHas('error');
    }

    public function test_facebook_oauth_uses_config_id_when_meta_login_config_id_is_configured(): void
    {
        config()->set('services.facebook.client_id', '1234567890');
        config()->set('services.facebook.config_id', '987654321098765');

        $transaction = new OAuthTransaction([
            'state_token' => 'state_abc',
            'redirect_url' => 'https://postsync.cloud/oauth/callback/facebook',
        ]);

        $service = new FacebookOAuthService();
        $url = $service->getAuthorizationUrl($transaction);

        $this->assertStringContainsString('config_id=987654321098765', $url);
        $this->assertStringContainsString('override_default_response_type=true', $url);
        $this->assertStringNotContainsString('scope=', $url);
    }

    public function test_client_oauth_reconnecting_soft_deleted_connection_restores_without_duplicate_error(): void
    {
        $owner = User::factory()->create(['name' => 'Agency Boss']);
        $workspace = Workspace::create([
            'owner_id' => $owner->id,
            'name' => 'FIS Workspace',
            'is_active' => true,
        ]);

        // Seed an existing soft-deleted SocialConnection matching (workspace_id, platform, account_id)
        $deletedConn = SocialConnection::create([
            'workspace_id' => $workspace->id,
            'platform' => SocialPlatform::FACEBOOK,
            'account_id' => '1657275685888965',
            'account_name' => 'Neha Singh Old',
            'access_token' => 'old_token',
            'scopes' => ['pages_show_list'],
            'status' => ConnectionStatus::DISCONNECTED,
        ]);
        $deletedConn->delete();
        $this->assertSoftDeleted('social_connections', ['id' => $deletedConn->id]);

        OAuthTransaction::create([
            'state_token' => 'reconnect_trashed_state',
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'platform' => 'facebook',
            'redirect_url' => route('oauth.callback', ['platform' => 'facebook']),
            'is_consumed' => false,
            'expires_at' => now()->addMinutes(15),
        ]);

        $mockProvider = Mockery::mock(FacebookOAuthService::class);
        $mockProvider->shouldReceive('handleCallback')->once()->andReturn(new OAuthTokenDTO(
            accessToken: 'fresh_fb_token_999',
            refreshToken: null,
            expiresAt: now()->addDays(60),
            refreshTokenExpiresAt: null,
            scopes: ['pages_show_list', 'pages_manage_posts'],
            accountId: '1657275685888965',
            accountName: 'Neha Singh',
            accountEmail: null,
            avatarUrl: null,
            raw: [],
        ));
        $mockProvider->shouldReceive('discoverProfiles')->once()->andReturn([
            new DiscoveredProfileDTO(
                platform: 'facebook',
                profileId: '380027015199884',
                name: 'PHD University',
                accessToken: 'page_tok_abc',
                capabilities: ['supports_text' => true],
            ),
        ]);

        $this->instance(FacebookOAuthService::class, $mockProvider);

        $response = $this->withSession([
            'client_connect_uuid' => $workspace->uuid,
            'client_connect_state' => 'reconnect_trashed_state',
            'client_connect_workspace_id' => $workspace->id,
        ])->get(route('oauth.callback', [
            'platform' => 'facebook',
            'state' => 'reconnect_trashed_state',
            'code' => 'fb_code_456',
        ]));

        $response->assertRedirect(route('client-connect.success', ['uuid' => $workspace->uuid]));
        $restored = $deletedConn->fresh();
        $this->assertNull($restored->deleted_at);
        $this->assertEquals('Neha Singh', $restored->account_name);
        $this->assertEquals(ConnectionStatus::CONNECTED, $restored->status);
    }
}
