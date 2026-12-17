<?php

namespace Tests\Feature;

use App\Enums\SocialPlatform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_signup_login_and_logout_flow(): void
    {
        // Unauthenticated requests are rejected cleanly with 401
        $this->getJson('/api/v1/dashboard')->assertStatus(401);

        // 1. Direct Signup
        $signup = $this->postJson('/api/v1/auth/register', [
            'name' => 'Aarav Sharma',
            'email' => 'aarav@agency.test',
            'password' => 'Secret#2026',
            'password_confirmation' => 'Secret#2026',
            'workspace_name' => 'Aarav Growth Studio',
            'timezone' => 'Asia/Kolkata',
        ]);

        $signup->assertCreated()
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'name', 'email'],
                'workspace' => ['id', 'uuid', 'name', 'role'],
                'workspaces',
            ]);

        $token = $signup->json('token');

        // 2. Direct Login with wrong password fails
        $this->postJson('/api/v1/auth/login', [
            'email' => 'aarav@agency.test',
            'password' => 'wrong-pass',
        ])->assertStatus(422);

        // 3. Direct Login with valid password succeeds
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'aarav@agency.test',
            'password' => 'Secret#2026',
        ]);
        $login->assertOk()->assertJsonPath('workspace.name', 'Aarav Growth Studio');
        $loginToken = $login->json('token');

        // 4. Fetch /auth/me
        $this->withToken($loginToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'aarav@agency.test');

        // 5. Logout revokes token
        $this->withToken($loginToken)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($loginToken)->getJson('/api/v1/auth/me')->assertStatus(401);

        // First token remains valid until revoked
        $this->withToken($token)->getJson('/api/v1/dashboard')->assertOk();
    }

    public function test_otp_signup_with_password_and_otp_login_and_password_creation(): void
    {
        // 1. Send Signup OTP (requires password creation + unique email)
        $this->postJson('/api/v1/auth/register/send-otp', [
            'name' => 'Zoya Khan',
            'email' => 'zoya@agency.test',
            'password' => 'ZoyaPass#2026',
            'password_confirmation' => 'ZoyaPass#2026',
            'workspace_name' => 'Zoya Digital',
            'timezone' => 'Asia/Kolkata',
        ])->assertOk();

        $signupOtp = Cache::get('register_otp_zoya@agency.test');
        $this->assertNotEmpty($signupOtp);

        // Wrong OTP fails cleanly
        $this->postJson('/api/v1/auth/register/verify-otp', [
            'name' => 'Zoya Khan',
            'email' => 'zoya@agency.test',
            'password' => 'ZoyaPass#2026',
            'password_confirmation' => 'ZoyaPass#2026',
            'workspace_name' => 'Zoya Digital',
            'otp_code' => '000000',
        ])->assertStatus(422);

        // Valid OTP creates user with password + workspace
        $verified = $this->postJson('/api/v1/auth/register/verify-otp', [
            'name' => 'Zoya Khan',
            'email' => 'zoya@agency.test',
            'password' => 'ZoyaPass#2026',
            'password_confirmation' => 'ZoyaPass#2026',
            'workspace_name' => 'Zoya Digital',
            'otp_code' => (string) $signupOtp,
            'timezone' => 'Asia/Kolkata',
        ]);
        $verified->assertCreated()
            ->assertJsonPath('user.has_password', true)
            ->assertJsonPath('workspace.name', 'Zoya Digital');

        // User can immediately log in with the password they created
        $this->postJson('/api/v1/auth/login', [
            'email' => 'zoya@agency.test',
            'password' => 'ZoyaPass#2026',
        ])->assertOk();

        // 2. Login with Email OTP
        $this->postJson('/api/v1/auth/login/send-otp', [
            'email' => 'zoya@agency.test',
        ])->assertOk();

        $loginOtp = Cache::get('auth_otp_zoya@agency.test');
        $this->assertNotEmpty($loginOtp);

        $otpLogin = $this->postJson('/api/v1/auth/login/verify-otp', [
            'email' => 'zoya@agency.test',
            'otp_code' => (string) $loginOtp,
        ])->assertOk();

        $token = $otpLogin->json('token');

        // 3. Passwordless user can create password via /settings/password
        $otpUser = User::where('email', 'zoya@agency.test')->firstOrFail();
        $otpUser->update(['password' => null]);

        $this->withToken($token)->putJson('/api/v1/settings/password', [
            'new_password' => 'CreatedPass#789',
            'new_password_confirmation' => 'CreatedPass#789',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'zoya@agency.test',
            'password' => 'CreatedPass#789',
        ])->assertOk();
    }

    public function test_passwordless_otp_signup_and_otp_login_without_password(): void
    {
        $this->postJson('/api/v1/auth/register/send-otp', [
            'name' => 'Kabir Mehta',
            'email' => 'kabir@otpstudio.test',
            'workspace_name' => 'Kabir Media',
            'timezone' => 'Asia/Kolkata',
        ])->assertOk();

        $signupOtp = Cache::get('register_otp_kabir@otpstudio.test');
        $this->assertNotEmpty($signupOtp);

        $verified = $this->postJson('/api/v1/auth/register/verify-otp', [
            'name' => 'Kabir Mehta',
            'email' => 'kabir@otpstudio.test',
            'workspace_name' => 'Kabir Media',
            'otp_code' => (string) $signupOtp,
            'timezone' => 'Asia/Kolkata',
        ]);
        $verified->assertCreated()
            ->assertJsonPath('user.has_password', false)
            ->assertJsonPath('workspace.name', 'Kabir Media');

        $this->postJson('/api/v1/auth/login/send-otp', [
            'email' => 'kabir@otpstudio.test',
        ])->assertOk();

        $loginOtp = Cache::get('auth_otp_kabir@otpstudio.test');
        $this->postJson('/api/v1/auth/login/verify-otp', [
            'email' => 'kabir@otpstudio.test',
            'otp_code' => (string) $loginOtp,
        ])->assertOk()->assertJsonPath('workspace.name', 'Kabir Media');
    }

    public function test_mobile_api_covers_all_workspace_screens_without_static_fallbacks(): void
    {
        Storage::fake('public');

        $signup = $this->postJson('/api/v1/auth/register', [
            'name' => 'Neha Kapoor',
            'email' => 'neha@studio.test',
            'password' => 'Studio#999',
            'password_confirmation' => 'Studio#999',
            'workspace_name' => 'Studio Alpha',
        ]);
        $signup->assertCreated();
        $token = $signup->json('token');

        // 1. Create Client & Assisted Facebook Channel
        $clientRes = $this->withToken($token)->postJson('/api/v1/clients', [
            'name' => 'Urban Coffee Roasters',
            'contact_email' => 'founder@urbancoffee.test',
        ]);
        $clientRes->assertCreated();
        $clientId = $clientRes->json('client.id');

        $fbRes = $this->withToken($token)->postJson('/api/v1/social-accounts/assisted-facebook', [
            'subtype' => 'group',
            'name' => 'Coffee Lovers Community',
            'url' => 'https://www.facebook.com/groups/coffeelovers',
            'client_id' => $clientId,
        ]);
        $fbRes->assertCreated();
        $profileId = $fbRes->json('profile.id');

        $this->withToken($token)->getJson('/api/v1/social-accounts')
            ->assertOk()
            ->assertJsonCount(1, 'profiles');

        // 2. Media Folder + Multipart Upload
        $folderRes = $this->withToken($token)->postJson('/api/v1/media/folders', [
            'name' => 'Campaign Creatives',
        ]);
        $folderRes->assertCreated();
        $folderId = $folderRes->json('folder.id');

        $uploadRes = $this->withToken($token)->post('/api/v1/media/upload', [
            'folder_id' => $folderId,
            'file' => UploadedFile::fake()->image('latte.jpg', 800, 800),
        ], ['Accept' => 'application/json']);
        $uploadRes->assertCreated()->assertJsonPath('asset.file_name', 'latte.jpg');
        $assetId = $uploadRes->json('asset.id');

        // 3. Live AI failure returns real 502 error (no fake offline template) + live success via Http::fake
        config()->set('services.groq.api_key', '');
        config()->set('services.openai.api_key', '');
        config()->set('services.gemini.api_key', '');

        $this->withToken($token)->postJson('/api/v1/posts/ai-generate', [
            'action' => 'caption',
            'topic' => 'Latte Art Drop',
        ])->assertStatus(502);

        config()->set('services.groq.api_key', 'gsk_live_test');
        Http::fake([
            'https://api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Freshly roasted single-origin espresso now pouring!']]],
            ], 200),
        ]);

        $this->withToken($token)->postJson('/api/v1/posts/ai-generate', [
            'action' => 'caption',
            'topic' => 'Fresh roast',
        ])->assertOk()->assertJsonPath('content', 'Freshly roasted single-origin espresso now pouring!');

        // 4. Schedule Post, Submit Approval, Approve, Calendar & Reschedule
        $postRes = $this->withToken($token)->postJson('/api/v1/posts', [
            'profile_ids' => [$profileId],
            'client_id' => $clientId,
            'base_caption' => 'Weekend Espresso Tasting Event',
            'action' => 'submit_approval',
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'media_asset_ids' => [$assetId],
            'variant_settings' => [
                $profileId => ['post_type' => 'feed', 'title' => 'Tasting Promo'],
            ],
        ]);
        $postRes->assertCreated();
        $createdVariantId = $postRes->json('post.variants.0.id');
        $this->assertEquals('Tasting Promo', \App\Models\PostVariant::find($createdVariantId)?->platform_settings['title'] ?? null);

        $approvals = $this->withToken($token)->getJson('/api/v1/approvals?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'approvals');
        $approvalId = $approvals->json('approvals.0.id');

        $this->withToken($token)->postJson("/api/v1/approvals/{$approvalId}/approve")->assertOk();

        $postsList = $this->withToken($token)->getJson('/api/v1/posts')
            ->assertOk()
            ->assertJsonPath('metrics.all', 1);
        $variantId = $postsList->json('items.0.id');

        $this->withToken($token)->patchJson("/api/v1/calendar/{$variantId}/reschedule", [
            'scheduled_at' => now()->addDays(3)->toIso8601String(),
        ])->assertOk();

        $this->withToken($token)->getJson('/api/v1/calendar')
            ->assertOk()
            ->assertJsonCount(1, 'events');

        // 5. Analytics, Inbox, Team, Reports, Billing, Settings, Dashboard
        $this->withToken($token)->getJson('/api/v1/analytics?date_range=30d')
            ->assertOk()
            ->assertJsonPath('kpis.impressions', 0);

        $this->withToken($token)->getJson('/api/v1/inbox')
            ->assertOk()
            ->assertJsonCount(0, 'conversations');

        $this->withToken($token)->postJson('/api/v1/team/invite', [
            'email' => 'editor@studio.test',
            'role' => 'editor',
        ])->assertCreated();

        $this->withToken($token)->getJson('/api/v1/team')
            ->assertOk()
            ->assertJsonCount(1, 'members')
            ->assertJsonCount(1, 'invitations');

        $reportRes = $this->withToken($token)->postJson('/api/v1/reports', [
            'title' => 'Monthly Brand Digest',
            'format' => 'csv',
            'date_from' => now()->subDays(14)->toDateString(),
            'date_to' => now()->toDateString(),
            'client_id' => $clientId,
        ])->assertCreated();

        $downloadUrl = $reportRes->json('report.download_url');
        $this->get($downloadUrl)->assertOk();
        $this->get($downloadUrl . 'tampered')->assertForbidden();

        $this->withToken($token)->getJson('/api/v1/social-accounts')
            ->assertOk()
            ->assertJsonPath('platforms.0.oauth_connect_url', fn ($u) => str_contains($u, '/client-connect/'));

        $this->withToken($token)->getJson('/api/v1/reports')->assertOk()->assertJsonCount(1, 'reports');
        $this->withToken($token)->postJson('/api/v1/billing/plan', ['plan' => 'agency_pro'])->assertOk();
        $this->withToken($token)->getJson('/api/v1/billing')->assertOk()->assertJsonPath('selected_plan', 'agency_pro');
        $this->withToken($token)->putJson('/api/v1/settings/workspace', [
            'name' => 'Studio Alpha Pro',
            'timezone' => 'Asia/Kolkata',
            'require_approval_default' => true,
        ])->assertOk();

        $this->withToken($token)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('kpis.connected_profiles', 1)
            ->assertJsonPath('kpis.clients', 1);

        // 6. Automations CRUD
        $autoRes = $this->withToken($token)->postJson('/api/v1/automations', [
            'name' => 'Weekly Blog RSS',
            'type' => 'rss_feed',
            'source_url' => 'https://socialhubpost.com/rss.xml',
            'target_profile_id' => $profileId,
        ])->assertCreated();
        $ruleId = $autoRes->json('automation.id');

        $this->withToken($token)->getJson('/api/v1/automations')
            ->assertOk()
            ->assertJsonCount(1, 'automations')
            ->assertJsonPath('stats.active_rules', 1);

        $this->withToken($token)->patchJson("/api/v1/automations/{$ruleId}/toggle")
            ->assertOk()
            ->assertJsonPath('automation.is_active', false);

        $this->withToken($token)->deleteJson("/api/v1/automations/{$ruleId}")
            ->assertOk();

        $this->withToken($token)->getJson('/api/v1/automations')
            ->assertOk()
            ->assertJsonCount(0, 'automations');

        // 7. Automatic stale-profile analytics sync helper (first open syncs, repeat open skips within window)
        $targetProfiles = \App\Models\SocialProfile::with('connection')->where('id', $profileId)->get();
        $firstSync = \App\Jobs\Analytics\SyncProfileAnalyticsJob::syncStaleProfiles($targetProfiles, 120, true);
        $this->assertSame(1, $firstSync);
        $this->assertDatabaseHas('analytics_sync_logs', ['social_profile_id' => $profileId]);

        $secondSync = \App\Jobs\Analytics\SyncProfileAnalyticsJob::syncStaleProfiles($targetProfiles, 120, true);
        $this->assertSame(0, $secondSync);
    }
}

