<?php

namespace Tests\Feature;

use App\Enums\SocialPlatform;
use App\Models\SocialConnection;
use App\Models\SocialProfile;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Social\DTOs\OAuthTokenDTO;
use App\Services\Social\DTOs\PublishingPayloadDTO;
use App\Services\Social\Facebook\FacebookOAuthService;
use App\Services\Social\Facebook\FacebookPublishingService;
use App\Services\Social\Instagram\InstagramPublishingService;
use App\Services\Tenancy\WorkspaceManagerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FacebookAndInstagramIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected $workspace;
    protected SocialConnection $connection;
    protected SocialProfile $facebookProfile;
    protected SocialProfile $instagramProfile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $workspaceManager = app(WorkspaceManagerService::class);
        $this->workspace = $workspaceManager->createWorkspace($this->user, 'Delta Agency');

        $this->connection = SocialConnection::create([
            'workspace_id' => $this->workspace->id,
            'platform' => SocialPlatform::FACEBOOK,
            'account_id' => 'fb_acc_1001',
            'account_name' => 'Agency Master Account',
            'access_token' => 'EAAB_master_user_token_valid',
            'scopes' => ['pages_show_list', 'pages_manage_posts', 'instagram_basic', 'instagram_content_publish'],
        ]);

        $this->facebookProfile = SocialProfile::create([
            'workspace_id' => $this->workspace->id,
            'connection_id' => $this->connection->id,
            'platform' => 'facebook',
            'profile_id' => 'fb_page_555',
            'name' => 'Sharma Restaurant Facebook Page',
            'access_token' => 'EAAB_page_permanent_token_555',
            'capabilities' => ['supports_text' => true, 'supports_images' => true, 'supports_video' => true],
            'is_active' => true,
            'publishing_enabled' => true,
        ]);

        $this->instagramProfile = SocialProfile::create([
            'workspace_id' => $this->workspace->id,
            'connection_id' => $this->connection->id,
            'platform' => 'instagram',
            'profile_id' => 'ig_user_777',
            'name' => 'sharmarestaurant_official',
            'username' => 'sharmarestaurant_official',
            'access_token' => 'EAAB_page_permanent_token_555',
            'capabilities' => ['supports_images' => true, 'supports_video' => true, 'supports_carousel' => true, 'supports_reels' => true],
            'is_active' => true,
            'publishing_enabled' => true,
        ]);
    }

    /**
     * Test Facebook plain text publishing via /{page-id}/feed.
     */
    public function test_facebook_can_publish_text_post(): void
    {
        Http::fake([
            'https://graph.facebook.com/v20.0/fb_page_555/feed' => Http::response([
                'id' => 'fb_page_555_post_99991',
            ], 200),
        ]);

        $service = app(FacebookPublishingService::class);
        $payload = new PublishingPayloadDTO(
            caption: 'Weekend Special: Gourmet Thali Buffet starting today!'
        );

        $result = $service->publish($this->facebookProfile, $payload);

        $this->assertTrue($result->success);
        $this->assertEquals('fb_page_555_post_99991', $result->providerPostId);
        $this->assertStringContainsString('https://facebook.com/fb_page_555_post_99991', $result->postUrl);
    }

    /**
     * Test Facebook single photo publishing via /{page-id}/photos.
     */
    public function test_facebook_can_publish_single_image_post(): void
    {
        Http::fake([
            'https://graph.facebook.com/v20.0/fb_page_555/photos' => Http::response([
                'id' => 'photo_1001',
                'post_id' => 'fb_page_555_post_8888',
            ], 200),
        ]);

        $service = app(FacebookPublishingService::class);
        $payload = new PublishingPayloadDTO(
            caption: 'Check out our new interior seating!',
            mediaUrls: ['https://cdn.socialpilotx.com/media/interior.jpg']
        );

        $result = $service->publish($this->facebookProfile, $payload);

        $this->assertTrue($result->success);
        $this->assertEquals('photo_1001', $result->providerPostId);
    }

    /**
     * Test Facebook multi-photo publishing workflow.
     */
    public function test_facebook_can_publish_multi_photo_album(): void
    {
        Http::fake([
            'https://graph.facebook.com/v20.0/fb_page_555/photos' => Http::sequence()
                ->push(['id' => 'photo_id_1'], 200)
                ->push(['id' => 'photo_id_2'], 200),
            'https://graph.facebook.com/v20.0/fb_page_555/feed' => Http::response([
                'id' => 'fb_album_post_123',
            ], 200),
        ]);

        $service = app(FacebookPublishingService::class);
        $payload = new PublishingPayloadDTO(
            caption: 'Our culinary team in action!',
            mediaUrls: [
                'https://cdn.socialpilotx.com/dish1.jpg',
                'https://cdn.socialpilotx.com/dish2.jpg',
            ]
        );

        $result = $service->publish($this->facebookProfile, $payload);

        $this->assertTrue($result->success);
        $this->assertEquals('fb_album_post_123', $result->providerPostId);
    }

    /**
     * Test Facebook rate limit error detection (code 32).
     */
    public function test_facebook_handles_rate_limit_error_with_retriable_flag(): void
    {
        Http::fake([
            'https://graph.facebook.com/v20.0/fb_page_555/feed' => Http::response([
                'error' => [
                    'message' => 'User request limit reached',
                    'type' => 'OAuthException',
                    'code' => 32,
                ],
            ], 400),
        ]);

        $service = app(FacebookPublishingService::class);
        $payload = new PublishingPayloadDTO(caption: 'Test post');

        $result = $service->publish($this->facebookProfile, $payload);

        $this->assertFalse($result->success);
        $this->assertTrue($result->retriable);
        $this->assertEquals('32', $result->errorCode);
    }

    /**
     * Test Instagram Single Image Container-based publishing flow.
     */
    public function test_instagram_can_publish_single_image_container(): void
    {
        Http::fake([
            // 1. Container creation
            'https://graph.facebook.com/v20.0/ig_user_777/media' => Http::response([
                'id' => 'ig_creation_container_123',
            ], 200),
            // 2. Container status check
            'https://graph.facebook.com/v20.0/ig_creation_container_123*' => Http::response([
                'status_code' => 'FINISHED',
            ], 200),
            // 3. Media Publish
            'https://graph.facebook.com/v20.0/ig_user_777/media_publish' => Http::response([
                'id' => 'ig_published_media_999',
            ], 200),
            // 4. Permalink fetch
            'https://graph.facebook.com/v20.0/ig_published_media_999*' => Http::response([
                'id' => 'ig_published_media_999',
                'permalink' => 'https://www.instagram.com/p/Cxyz123/',
            ], 200),
        ]);

        $service = app(InstagramPublishingService::class);
        $payload = new PublishingPayloadDTO(
            caption: 'Freshly roasted espresso beans! #coffee #espresso',
            mediaUrls: ['https://cdn.socialpilotx.com/coffee.jpg']
        );

        $result = $service->publish($this->instagramProfile, $payload);

        $this->assertTrue($result->success);
        $this->assertEquals('ig_published_media_999', $result->providerPostId);
        $this->assertEquals('https://www.instagram.com/p/Cxyz123/', $result->postUrl);
    }

    /**
     * Test Instagram Reels video container publishing flow.
     */
    public function test_instagram_can_publish_reels_video(): void
    {
        Http::fake([
            'https://graph.facebook.com/v20.0/ig_user_777/media' => Http::response([
                'id' => 'ig_reel_container_555',
            ], 200),
            'https://graph.facebook.com/v20.0/ig_reel_container_555*' => Http::response([
                'status_code' => 'FINISHED',
            ], 200),
            'https://graph.facebook.com/v20.0/ig_user_777/media_publish' => Http::response([
                'id' => 'ig_reel_published_777',
            ], 200),
            'https://graph.facebook.com/v20.0/ig_reel_published_777*' => Http::response([
                'id' => 'ig_reel_published_777',
                'permalink' => 'https://www.instagram.com/reel/Cr12345/',
            ], 200),
        ]);

        $service = app(InstagramPublishingService::class);
        $payload = new PublishingPayloadDTO(
            caption: 'Watch the chef make our signature lasagna! #reels #foodie',
            mediaUrls: ['https://cdn.socialpilotx.com/videos/lasagna.mp4']
        );

        $result = $service->publish($this->instagramProfile, $payload);

        $this->assertTrue($result->success);
        $this->assertEquals('ig_reel_published_777', $result->providerPostId);
        $this->assertEquals('https://www.instagram.com/reel/Cr12345/', $result->postUrl);
    }

    /**
     * Test Meta Webhook Hub Challenge verification (GET).
     */
    public function test_meta_webhook_challenge_verification(): void
    {
        $challenge = 'sample_random_challenge_123456';
        $verifyToken = config('services.facebook.verify_token', 'postsync_meta_verify_2026');

        $response = $this->get("/webhooks/meta?hub_mode=subscribe&hub_verify_token={$verifyToken}&hub_challenge={$challenge}");

        $response->assertStatus(200);
        $this->assertEquals($challenge, $response->getContent());
    }

    /**
     * Test Meta Webhook Event Ingestion with duplicate prevention.
     */
    public function test_meta_webhook_event_ingestion(): void
    {
        $payload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => 'fb_page_555',
                    'time' => 1700000000,
                    'changes' => [
                        [
                            'field' => 'feed',
                            'value' => [
                                'item' => 'comment',
                                'verb' => 'add',
                                'comment_id' => 'c_9999',
                                'message' => 'Great ambiance!',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->postJson('/webhooks/meta', $payload);
        $response->assertStatus(200);

        $event = WebhookEvent::where('provider', 'meta')
            ->where('event_id', 'meta_fb_page_555_1700000000')
            ->first();

        $this->assertNotNull($event);
        $this->assertEquals('pending', $event->status);
        $this->assertEquals('page', $event->event_name);
    }

    /**
     * Test Meta User Data Deletion Callback and Status Page.
     */
    public function test_meta_user_data_deletion_callback(): void
    {
        $response = $this->postJson('/webhooks/meta/data-deletion', [
            'signed_request' => 'mock_test_request',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure(['url', 'confirmation_code']);

        $data = $response->json();
        $this->assertStringStartsWith('DEL_', $data['confirmation_code']);
        $this->assertStringContainsString('/deletion-status?code=', $data['url']);

        // Verify status page
        $statusPage = $this->get($data['url']);
        $statusPage->assertStatus(200);
        $statusPage->assertSee($data['confirmation_code']);
    }

    /**
     * Test signed Meta Data Deletion and Deauthorize callbacks purge/disconnect user connections.
     */
    public function test_meta_signed_deauthorize_and_data_deletion_purge_connections(): void
    {
        config()->set('services.facebook.client_secret', 'test_meta_secret_123');

        $connection = \App\Models\SocialConnection::create([
            'workspace_id' => $this->workspace->id,
            'platform' => SocialPlatform::FACEBOOK,
            'account_id' => 'meta_user_987654321',
            'account_name' => 'Sample Business User',
            'access_token' => 'secret_user_token',
            'scopes' => ['pages_show_list', 'instagram_content_publish'],
            'status' => \App\Enums\ConnectionStatus::CONNECTED,
        ]);

        $profile = SocialProfile::create([
            'workspace_id' => $this->workspace->id,
            'connection_id' => $connection->id,
            'platform' => SocialPlatform::FACEBOOK,
            'profile_id' => 'page_555444333',
            'name' => 'Sample Page',
            'access_token' => 'secret_page_token',
            'capabilities' => ['text', 'image'],
            'is_active' => true,
            'publishing_enabled' => true,
        ]);

        $payload = rtrim(strtr(base64_encode(json_encode([
            'algorithm' => 'HMAC-SHA256',
            'user_id' => 'meta_user_987654321',
        ])), '+/', '-_'), '=');
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, 'test_meta_secret_123', true)), '+/', '-_'), '=');
        $signedRequest = "{$sig}.{$payload}";

        // 1. Deauthorize callback soft-disconnects and disables child profiles
        $deauth = $this->postJson('/webhooks/meta/deauthorize', [
            'signed_request' => $signedRequest,
        ]);
        $deauth->assertStatus(200)->assertJson(['status' => 'deauthorized']);

        $this->assertSoftDeleted('social_connections', ['id' => $connection->id]);
        $this->assertFalse((bool) $profile->fresh()->is_active);

        // 2. Data deletion callback permanently purges the connection & profile
        $delete = $this->postJson('/webhooks/meta/data-deletion', [
            'signed_request' => $signedRequest,
        ]);
        $delete->assertStatus(200)->assertJsonStructure(['url', 'confirmation_code']);

        $this->assertDatabaseMissing('social_connections', ['id' => $connection->id]);
        $this->assertDatabaseMissing('social_profiles', ['id' => $profile->id]);
    }

    /**
     * Test Meta Legal Pages (Privacy Policy, Terms of Service, Data Deletion Instructions).
     */
    public function test_meta_legal_compliance_pages(): void
    {
        $this->get('/privacy-policy')
            ->assertStatus(200)
            ->assertSee('socialhubpost.com')
            ->assertSee('instagram_content_publish')
            ->assertSee('pages_manage_posts');
        $this->get('/terms')->assertStatus(200)->assertSee('socialhubpost.com');
        $this->get('/data-deletion')->assertStatus(200)->assertSee('socialhubpost.com');
        $this->get('/webhooks/meta/deauthorize')->assertStatus(200)->assertJson(['status' => 'active']);
        $this->get('/webhooks/meta/data-deletion')->assertRedirect(route('legal.deletion'));
    }

    /**
     * Test System User discovery falls back to assigned_pages and assigned_instagram_accounts when me/accounts is empty.
     */
    public function test_facebook_system_user_discovers_assigned_pages_and_instagram_accounts(): void
    {
        Http::fake([
            'https://graph.facebook.com/v20.0/me/accounts*' => Http::response(['data' => []], 200),
            'https://graph.facebook.com/v20.0/me/assigned_pages*' => Http::response([
                'data' => [
                    [
                        'id' => 'assigned_page_101',
                        'name' => 'Assigned Agency Page',
                        'category' => 'Marketing Agency',
                        'access_token' => 'assigned_page_token',
                        'instagram_business_account' => [
                            'id' => 'linked_ig_202',
                            'username' => 'agency_ig',
                            'name' => 'Agency IG',
                        ],
                    ],
                ],
            ], 200),
            'https://graph.facebook.com/v20.0/me/assigned_instagram_accounts*' => Http::response([
                'data' => [
                    [
                        'id' => 'direct_ig_303',
                        'username' => 'direct_brand_ig',
                        'name' => 'Direct Brand IG',
                    ],
                ],
            ], 200),
        ]);

        $service = new FacebookOAuthService();
        $profiles = $service->discoverProfiles(new OAuthTokenDTO(
            accessToken: 'system_user_token_xyz',
            expiresAt: now()->addDays(60),
            scopes: ['pages_show_list', 'instagram_basic'],
            accountId: 'sys_1',
            accountName: 'SocialHubPost System User'
        ));

        $this->assertCount(3, $profiles);
        $this->assertEquals('assigned_page_101', $profiles[0]->profileId);
        $this->assertEquals(SocialPlatform::FACEBOOK->value, $profiles[0]->platform);
        $this->assertEquals('linked_ig_202', $profiles[1]->profileId);
        $this->assertEquals(SocialPlatform::INSTAGRAM->value, $profiles[1]->platform);
        $this->assertEquals('direct_ig_303', $profiles[2]->profileId);
        $this->assertEquals(SocialPlatform::INSTAGRAM->value, $profiles[2]->platform);
    }

    /**
     * Test granular_scopes debug_token fallback hydrates explicitly authorized pages when edges are empty.
     */
    public function test_facebook_granular_scopes_fallback_discovers_target_pages(): void
    {
        config()->set('services.facebook.client_id', '1981237436636385');
        config()->set('services.facebook.client_secret', 'secret_abc');

        Http::fake([
            'https://graph.facebook.com/v20.0/me/accounts*' => Http::response(['data' => []], 200),
            'https://graph.facebook.com/v20.0/me/assigned_pages*' => Http::response(['data' => []], 200),
            'https://graph.facebook.com/v20.0/me/assigned_instagram_accounts*' => Http::response(['data' => []], 200),
            'https://graph.facebook.com/v20.0/debug_token*' => Http::response([
                'data' => [
                    'granular_scopes' => [
                        ['scope' => 'pages_show_list', 'target_ids' => ['target_page_777']],
                    ],
                ],
            ], 200),
            'https://graph.facebook.com/v20.0/target_page_777*' => Http::response([
                'id' => 'target_page_777',
                'name' => 'Granular Scope Page',
                'access_token' => 'granular_page_token',
            ], 200),
        ]);

        $service = new FacebookOAuthService();
        $profiles = $service->discoverProfiles(new OAuthTokenDTO(
            accessToken: 'system_user_token_xyz',
            expiresAt: now()->addDays(60),
            scopes: ['pages_show_list'],
            accountId: 'sys_1',
            accountName: 'SocialHubPost System User'
        ));

        $this->assertCount(1, $profiles);
        $this->assertEquals('target_page_777', $profiles[0]->profileId);
        $this->assertEquals('Granular Scope Page', $profiles[0]->name);
    }

    public function test_meta_reviewer_demo_seeder_creates_working_agency_account(): void
    {
        $this->seed(\Database\Seeders\MetaReviewerDemoSeeder::class);
        // Running twice stays idempotent
        $this->seed(\Database\Seeders\MetaReviewerDemoSeeder::class);

        $reviewer = User::where('email', \Database\Seeders\MetaReviewerDemoSeeder::DEMO_EMAIL)->first();
        $this->assertNotNull($reviewer);
        $this->assertFalse((bool) $reviewer->is_super_admin);
        $this->assertCount(1, $reviewer->ownedWorkspaces);

        $this->actingAs($reviewer)->get('/social-accounts')->assertOk();

        // Also confirm the reviewer can sign in through the Password form on /login
        auth()->logout();
        \Livewire\Livewire::test(\App\Livewire\Auth\Login::class)
            ->set('email', \Database\Seeders\MetaReviewerDemoSeeder::DEMO_EMAIL)
            ->set('password', 'WrongPass123')
            ->call('loginWithPassword')
            ->assertHasErrors(['password']);

        \Livewire\Livewire::test(\App\Livewire\Auth\Login::class)
            ->set('email', \Database\Seeders\MetaReviewerDemoSeeder::DEMO_EMAIL)
            ->set('password', \Database\Seeders\MetaReviewerDemoSeeder::DEMO_PASSWORD)
            ->call('loginWithPassword')
            ->assertRedirect(route('dashboard'));
    }

    public function test_instagram_supports_story_and_reel_cover_with_share_to_feed_flag(): void
    {
        Http::fake([
            'https://graph.facebook.com/v20.0/ig_user_777/media' => Http::sequence()
                ->push(['id' => 'ig_story_cont_1'], 200)
                ->push(['id' => 'ig_reel_cont_2'], 200),
            'https://graph.facebook.com/v20.0/ig_story_cont_1*' => Http::response(['status_code' => 'FINISHED'], 200),
            'https://graph.facebook.com/v20.0/ig_reel_cont_2*' => Http::response(['status_code' => 'FINISHED'], 200),
            'https://graph.facebook.com/v20.0/ig_user_777/media_publish' => Http::sequence()
                ->push(['id' => 'ig_story_pub_1'], 200)
                ->push(['id' => 'ig_reel_pub_2'], 200),
            'https://graph.facebook.com/v20.0/ig_story_pub_1*' => Http::response(['id' => 'ig_story_pub_1', 'permalink' => 'https://www.instagram.com/stories/test/1/'], 200),
            'https://graph.facebook.com/v20.0/ig_reel_pub_2*' => Http::response(['id' => 'ig_reel_pub_2', 'permalink' => 'https://www.instagram.com/reel/2/'], 200),
        ]);

        $service = app(InstagramPublishingService::class);

        $storyResult = $service->publish($this->instagramProfile, new PublishingPayloadDTO(
            caption: '24h Story',
            mediaUrls: ['https://cdn.socialpilotx.com/story.jpg'],
            platformSettings: ['post_type' => 'story']
        ));
        $this->assertTrue($storyResult->success);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/ig_user_777/media') && ($req['media_type'] ?? '') === 'STORIES');

        $reelResult = $service->publish($this->instagramProfile, new PublishingPayloadDTO(
            caption: 'Reel without feed grid',
            mediaUrls: ['https://cdn.socialpilotx.com/reel.mp4'],
            platformSettings: [
                'post_type' => 'reel',
                'share_to_feed' => false,
                'thumbnail_url' => 'https://cdn.socialpilotx.com/reel-cover.jpg',
            ]
        ));
        $this->assertTrue($reelResult->success);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/ig_user_777/media') && ($req['media_type'] ?? '') === 'REELS' && ($req['share_to_feed'] ?? true) === false && ($req['cover_url'] ?? '') === 'https://cdn.socialpilotx.com/reel-cover.jpg');
    }
}

