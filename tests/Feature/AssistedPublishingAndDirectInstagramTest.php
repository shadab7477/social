<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\PostStatus;
use App\Enums\SocialPlatform;
use App\Enums\WorkspaceRole;
use App\Jobs\Publishing\PublishPostVariantJob;
use App\Livewire\Composer\PostComposer;
use App\Livewire\Posts\PostList;
use App\Livewire\SocialAccounts\AccountManager;
use App\Models\OAuthTransaction;
use App\Models\Post;
use App\Models\PostVariant;
use App\Models\SocialConnection;
use App\Models\SocialProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Publishing\PostCreationService;
use App\Services\Social\DTOs\PublishingPayloadDTO;
use App\Services\Social\Facebook\FacebookOAuthService;
use App\Services\Social\Instagram\InstagramAnalyticsService;
use App\Services\Social\Instagram\InstagramOAuthService;
use App\Services\Social\Instagram\InstagramPublishingService;
use App\Services\Social\Registry\SocialProviderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AssistedPublishingAndDirectInstagramTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => 'Agency Admin']);
        $this->workspace = Workspace::create([
            'name' => 'Omnichannel Agency',
            'owner_id' => $this->user->id,
            'is_active' => true,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceRole::OWNER,
            'is_active' => true,
        ]);

        $this->actingAs($this->user);
        session(['active_workspace_id' => $this->workspace->id]);
        app()->instance('current_workspace', $this->workspace);
    }

    public function test_user_can_add_assisted_facebook_group_and_publish_then_mark_posted(): void
    {
        Livewire::test(AccountManager::class)
            ->call('openAssistedModal', 'group')
            ->set('assistedName', 'Indian SaaS Founders Group')
            ->set('assistedUrl', 'https://www.facebook.com/groups/indiansaasfounders')
            ->call('saveAssistedChannel')
            ->assertSet('showAssistedModal', false);

        $profile = SocialProfile::where('name', 'Indian SaaS Founders Group')->first();
        $this->assertNotNull($profile);
        $this->assertTrue($profile->isAssistedChannel());
        $this->assertEquals('FB Group', $profile->channelSubtypeLabel());
        $this->assertEquals('https://www.facebook.com/groups/indiansaasfounders', $profile->assistedTargetUrl());

        // Create and run PublishPostVariantJob for assisted group
        $post = app(PostCreationService::class)->createPost($this->workspace, $this->user, [
            'base_caption' => 'Hello Group Members! Check out our new launch.',
            'profile_ids' => [$profile->id],
            'status' => PostStatus::SCHEDULED,
            'scheduled_at' => now(),
        ]);

        $variant = $post->variants->first();
        (new PublishPostVariantJob($variant->id, 'assisted_key_1'))->handle(app(SocialProviderManager::class));

        $variant->refresh();
        $post->refresh();

        $this->assertEquals(PostStatus::APPROVED, $variant->status);
        $this->assertEquals(PostStatus::APPROVED, $post->status);
        $this->assertTrue((bool) ($variant->platform_settings['assisted_ready'] ?? false));
        $this->assertEquals('https://www.facebook.com/groups/indiansaasfounders', $variant->external_post_url);

        // User clicks Mark Posted in PostList after copying & sharing to Facebook
        Livewire::test(PostList::class)
            ->call('markAssistedPublished', $variant->id);

        $this->assertEquals(PostStatus::PUBLISHED, $variant->fresh()->status);
        $this->assertEquals(PostStatus::PUBLISHED, $post->fresh()->status);
    }

    public function test_direct_instagram_login_oauth_and_publishing_use_instagram_endpoints_when_configured(): void
    {
        $manager = app(SocialProviderManager::class);

        // Without INSTAGRAM_CLIENT_ID, Instagram uses FacebookOAuthService
        config()->set('services.instagram.client_id', null);
        config()->set('services.instagram.client_secret', null);
        $this->assertInstanceOf(FacebookOAuthService::class, $manager->getOAuthProvider(SocialPlatform::INSTAGRAM));

        // With INSTAGRAM_CLIENT_ID & SECRET, Instagram switches to InstagramOAuthService
        config()->set('services.instagram.client_id', 'ig_app_999');
        config()->set('services.instagram.client_secret', 'ig_secret_999');
        $oauthProvider = $manager->getOAuthProvider(SocialPlatform::INSTAGRAM);
        $this->assertInstanceOf(InstagramOAuthService::class, $oauthProvider);

        $tx = new OAuthTransaction([
            'state_token' => 'ig_state_123',
            'redirect_url' => 'https://socialhubpost.com/oauth/callback/instagram',
        ]);
        $authUrl = $oauthProvider->getAuthorizationUrl($tx);
        $this->assertStringStartsWith('https://www.instagram.com/oauth/authorize?', $authUrl);
        $this->assertStringContainsString('instagram_business_content_publish', $authUrl);

        Http::fake([
            'https://api.instagram.com/oauth/access_token' => Http::response([
                'access_token' => 'short_ig_tok',
                'user_id' => '17840000111222',
            ], 200),
            'https://graph.instagram.com/access_token*' => Http::response([
                'access_token' => 'long_ig_tok_60d',
                'expires_in' => 5184000,
            ], 200),
            'https://graph.instagram.com/v21.0/me*' => Http::response([
                'user_id' => '17840000111222',
                'username' => 'creator_direct',
                'name' => 'Creator Direct',
                'account_type' => 'MEDIA_CREATOR',
            ], 200),
            'https://graph.instagram.com/v21.0/17840000111222/media' => Http::response(['id' => 'ig_cont_1'], 200),
            'https://graph.instagram.com/v21.0/ig_cont_1*' => Http::response(['status_code' => 'FINISHED'], 200),
            'https://graph.instagram.com/v21.0/17840000111222/media_publish' => Http::response(['id' => 'ig_post_1'], 200),
            'https://graph.instagram.com/v21.0/ig_post_1*' => Http::response(['id' => 'ig_post_1', 'permalink' => 'https://www.instagram.com/p/DIRECT123/'], 200),
        ]);

        $tokenDto = $oauthProvider->handleCallback('ig_code#_ ', $tx);
        $profiles = $oauthProvider->discoverProfiles($tokenDto);
        $this->assertCount(1, $profiles);
        $this->assertEquals('instagram_login', $profiles[0]->metadata['auth_provider']);

        $conn = SocialConnection::create([
            'workspace_id' => $this->workspace->id,
            'platform' => SocialPlatform::INSTAGRAM,
            'account_id' => '17840000111222',
            'account_name' => 'Creator Direct',
            'access_token' => 'long_ig_tok_60d',
            'scopes' => ['instagram_business_basic', 'instagram_business_content_publish'],
            'status' => ConnectionStatus::CONNECTED,
        ]);

        $igProfile = SocialProfile::create([
            'workspace_id' => $this->workspace->id,
            'connection_id' => $conn->id,
            'platform' => SocialPlatform::INSTAGRAM,
            'profile_id' => '17840000111222',
            'name' => 'Creator Direct',
            'username' => 'creator_direct',
            'access_token' => 'long_ig_tok_60d',
            'capabilities' => ['supports_images' => true],
            'metadata' => ['auth_provider' => 'instagram_login'],
        ]);

        $publishResult = app(InstagramPublishingService::class)->publish($igProfile, new PublishingPayloadDTO(
            caption: 'Direct IG Login Publish!',
            mediaUrls: ['https://socialhubpost.com/storage/sample.jpg'],
        ));

        $this->assertTrue($publishResult->success);
        $this->assertEquals('https://www.instagram.com/p/DIRECT123/', $publishResult->postUrl);
    }

    public function test_composer_prefills_from_extension_query_params_and_extension_zip_downloads(): void
    {
        Livewire::withQueryParams([
            'caption' => 'Interesting Tech Article',
            'link' => 'https://example.com/article',
        ])->test(PostComposer::class)
            ->assertSet('baseCaption', 'Interesting Tech Article')
            ->assertSet('destinationLink', 'https://example.com/article');

        $response = $this->get(route('extension.download'));
        $response->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
    }

    public function test_inline_client_assignment_client_connect_assisted_fb_and_ig_direct_analytics(): void
    {
        $client = \App\Models\Client::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Apex Brand',
            'client_code' => 'APX',
            'status' => 'active',
        ]);

        // 1. Public Client Connect submits a Personal Facebook Profile
        $res = $this->post(route('client-connect.assisted-facebook', ['uuid' => $this->workspace->uuid]), [
            'subtype' => 'profile',
            'name' => 'Shadab Khan Personal',
            'target_url' => 'https://www.facebook.com/shadab.khan',
        ]);
        $res->assertRedirect(route('client-connect.success', ['uuid' => $this->workspace->uuid]));

        $profile = SocialProfile::withoutGlobalScopes()->where('name', 'Shadab Khan Personal')->first();
        $this->assertNotNull($profile);
        $this->assertEquals('Personal Profile', $profile->channelSubtypeLabel());

        // 2. Inline assignProfileClient updates client assignment cleanly
        Livewire::test(AccountManager::class)
            ->call('assignProfileClient', $profile->id, $client->id);

        $this->assertEquals($client->id, $profile->fresh()->client_id);

        // 3. Direct Instagram Login analytics hits graph.instagram.com/v21.0
        $igConn = SocialConnection::create([
            'workspace_id' => $this->workspace->id,
            'platform' => SocialPlatform::INSTAGRAM,
            'account_id' => '17840000999',
            'account_name' => 'IG Direct Analytics',
            'access_token' => 'ig_direct_token',
            'scopes' => ['instagram_business_basic', 'instagram_manage_insights'],
            'status' => ConnectionStatus::CONNECTED,
        ]);

        $igProf = SocialProfile::create([
            'workspace_id' => $this->workspace->id,
            'connection_id' => $igConn->id,
            'platform' => SocialPlatform::INSTAGRAM,
            'profile_id' => '17840000999',
            'name' => 'IG Direct Analytics',
            'access_token' => 'ig_direct_token',
            'capabilities' => ['supports_images' => true],
            'metadata' => ['auth_provider' => 'instagram_login'],
        ]);

        Http::fake([
            'https://graph.instagram.com/v21.0/17840000999/insights*' => Http::response(['data' => []], 200),
            'https://graph.instagram.com/v21.0/17840000999/media*' => Http::response([
                'data' => [
                    [
                        'id' => 'ig_media_777',
                        'caption' => 'Direct IG Analytics Post',
                        'timestamp' => now()->toIso8601String(),
                        'like_count' => 55,
                        'comments_count' => 4,
                    ],
                ],
            ], 200),
            'https://graph.instagram.com/v21.0/17840000999?*' => Http::response([
                'followers_count' => 2450,
                'media_count' => 18,
            ], 200),
        ]);

        $analytics = app(InstagramAnalyticsService::class);
        $metrics = $analytics->fetchProfileMetrics($igProf, now()->subDays(7)->toDateString(), now()->toDateString());
        $historical = $analytics->fetchHistoricalPosts($igProf, 10);

        $this->assertNotEmpty($metrics);
        $this->assertEquals(2450, $metrics[0]['metric_value']);
        $this->assertCount(1, $historical);
        $this->assertEquals('ig_media_777', $historical[0]['external_post_id']);
    }
}

