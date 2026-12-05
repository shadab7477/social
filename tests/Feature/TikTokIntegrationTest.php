<?php

namespace Tests\Feature;

use App\Enums\SocialPlatform;
use App\Models\OAuthTransaction;
use App\Models\SocialConnection;
use App\Models\SocialProfile;
use App\Models\User;
use App\Services\Social\DTOs\PublishingPayloadDTO;
use App\Services\Social\Registry\SocialProviderManager;
use App\Services\Social\TikTok\TikTokOAuthService;
use App\Services\Social\TikTok\TikTokPublishingService;
use App\Services\Tenancy\WorkspaceManagerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TikTokIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_manager_resolves_tiktok_oauth_and_publisher(): void
    {
        $manager = app(SocialProviderManager::class);

        $this->assertInstanceOf(TikTokOAuthService::class, $manager->getOAuthProvider(SocialPlatform::TIKTOK));
        $this->assertInstanceOf(TikTokPublishingService::class, $manager->getPublishingProvider(SocialPlatform::TIKTOK));
    }

    public function test_tiktok_oauth_builds_pkce_authorization_url_and_connects(): void
    {
        config()->set('services.tiktok.client_key', 'tt_test_key_123');

        $user = User::factory()->create();
        $workspace = app(WorkspaceManagerService::class)->createWorkspace($user, 'TikTok Studio');
        $this->actingAs($user);
        session(['active_workspace_id' => $workspace->id]);

        $response = $this->get(route('oauth.connect', ['platform' => 'tiktok']));
        $response->assertStatus(302);

        $location = $response->headers->get('Location');
        $this->assertStringContainsString('https://www.tiktok.com/v2/auth/authorize/', $location);
        $this->assertStringContainsString('client_key=tt_test_key_123', $location);
        $this->assertStringContainsString('code_challenge_method=S256', $location);
        $this->assertStringContainsString('user.info.basic', $location);
        $this->assertStringContainsString('video.publish', $location);

        $oauth = app(TikTokOAuthService::class);
        $tx = OAuthTransaction::where('platform', 'tiktok')->firstOrFail();
        $tokenDto = $oauth->handleCallback('tt_auth_code', $tx);
        $profiles = $oauth->discoverProfiles($tokenDto);

        $this->assertEquals('tt_open_id_mock_123', $tokenDto->accountId);
        $this->assertCount(1, $profiles);
        $this->assertEquals('tiktok', $profiles[0]->platform);
    }

    public function test_tiktok_publishing_service_posts_video_via_content_posting_api(): void
    {
        config()->set('services.tiktok.live_publishing', true);

        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response([
                'data' => [
                    'privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'SELF_ONLY'],
                ],
                'error' => ['code' => 'ok'],
            ], 200),
            'https://open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
                'data' => [
                    'publish_id' => 'v_pub_file~v2.7123456789',
                ],
                'error' => ['code' => 'ok'],
            ], 200),
            'https://open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
                'data' => [
                    'status' => 'PUBLISH_COMPLETE',
                ],
                'error' => ['code' => 'ok'],
            ], 200),
        ]);

        $user = User::factory()->create();
        $workspace = app(WorkspaceManagerService::class)->createWorkspace($user, 'Agency Brands');

        $conn = SocialConnection::create([
            'workspace_id' => $workspace->id,
            'platform' => SocialPlatform::TIKTOK,
            'account_id' => 'tt_open_999',
            'account_name' => 'Brand TikTok',
            'access_token' => 'tt_access_token_valid',
            'refresh_token' => 'tt_refresh_token_valid',
            'token_expires_at' => now()->addHours(12),
            'scopes' => ['user.info.basic', 'video.publish'],
        ]);

        $profile = SocialProfile::create([
            'workspace_id' => $workspace->id,
            'connection_id' => $conn->id,
            'platform' => 'tiktok',
            'profile_id' => 'tt_open_999',
            'name' => 'Brand TikTok',
            'access_token' => 'tt_access_token_valid',
            'capabilities' => ['supports_video' => true, 'supports_images' => true],
            'is_active' => true,
            'publishing_enabled' => true,
        ]);

        $result = app(TikTokPublishingService::class)->publish(
            $profile,
            new PublishingPayloadDTO(
                caption: 'New product drop! #socialhubpost',
                mediaUrls: ['https://socialhubpost.com/storage/demo.mp4']
            )
        );

        $this->assertTrue($result->success);
        $this->assertEquals('v_pub_file~v2.7123456789', $result->providerPostId);

        $statusResult = app(TikTokPublishingService::class)->checkPublishStatus($profile, 'v_pub_file~v2.7123456789');
        $this->assertTrue($statusResult->success);
        $this->assertEquals('PUBLISH_COMPLETE', $statusResult->rawResponse['status']);
    }
}

