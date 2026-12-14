<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\SocialPlatform;
use App\Enums\WorkspaceRole;
use App\Livewire\Composer\PostComposer;
use App\Models\Client;
use App\Models\SocialConnection;
use App\Models\SocialProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\AI\AIAssistantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AIAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Workspace $workspace;
    protected AIAssistantService $aiService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aiService = app(AIAssistantService::class);

        $this->user = User::factory()->create(['name' => 'Agency Creative Director']);
        $this->workspace = Workspace::create([
            'name' => 'HyperSocial AI Lab',
            'owner_id' => $this->user->id,
            'plan_type' => 'pro',
            'max_profiles' => 20,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceRole::OWNER,
            'is_active' => true,
        ]);

        $this->user->update(['current_workspace_id' => $this->workspace->id]);
        $this->actingAs($this->user);
        app()->instance('current_workspace', $this->workspace);
    }

    public function test_can_generate_social_caption_and_tracks_usage(): void
    {
        config()->set('services.groq.api_key', 'gsk_test_live');
        config()->set('services.groq.model', 'openai/gpt-oss-120b');

        Http::fake([
            'https://api.groq.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => 'Cyber Monday Tech Mega Sale starts now! Click the bio link to shop now! #tech #sale',
                    ],
                ]],
            ], 200),
        ]);

        $caption = $this->aiService->generateCaption(
            $this->workspace,
            'Cyber Monday Tech Mega Sale',
            'urgent',
            'instagram',
            'Click the bio link to shop now!'
        );

        $this->assertNotEmpty($caption);
        $this->assertStringContainsString('Cyber Monday Tech Mega Sale', $caption);
        $this->assertStringContainsString('Click the bio link to shop now!', $caption);

        // Assert usage tracking
        $cycle = now()->format('Y-m');
        $this->assertDatabaseHas('usage_records', [
            'workspace_id' => $this->workspace->id,
            'metric_key' => 'ai_requests_count',
            'billing_cycle_month' => $cycle,
            'usage_count' => 1,
        ]);

        $this->assertDatabaseHas('usage_records', [
            'workspace_id' => $this->workspace->id,
            'metric_key' => 'ai_tokens_used',
            'billing_cycle_month' => $cycle,
        ]);
    }

    public function test_can_rewrite_content(): void
    {
        config()->set('services.groq.api_key', 'gsk_test_live');
        Http::fake([
            'https://api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Run faster with our new marathon shoes.']]],
            ], 200),
        ]);

        $original = "Our company is really proud to present our newest product line of athletic shoes that will improve your marathon performance.";
        $shorter = $this->aiService->rewriteContent($this->workspace, $original, 'shorter');

        $this->assertEquals('Run faster with our new marathon shoes.', $shorter);
        $this->assertTrue(strlen($shorter) < strlen($original));
    }

    public function test_can_generate_hashtags(): void
    {
        config()->set('services.groq.api_key', 'gsk_test_live');
        Http::fake([
            'https://api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => '#veganpizza #artisanfood #organic #freshbasil #foodie']]],
            ], 200),
        ]);

        $content = "Delicious vegan artisan pizza with organic tomato sauce and fresh basil.";
        $hashtags = $this->aiService->generateHashtags($this->workspace, $content, 5, 'instagram');

        $this->assertIsArray($hashtags);
        $this->assertCount(5, $hashtags);
        foreach ($hashtags as $tag) {
            $this->assertStringStartsWith('#', $tag);
        }
    }

    public function test_composer_ai_modal_workflow(): void
    {
        $client = Client::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Taste of Italy',
            'client_code' => 'TOI01',
            'status' => 'active',
        ]);

        $connection = SocialConnection::create([
            'workspace_id' => $this->workspace->id,
            'platform' => SocialPlatform::FACEBOOK,
            'account_id' => 'fb_conn_99',
            'account_name' => 'Taste of Italy FB',
            'access_token' => 'token',
            'scopes' => ['pages_manage_posts'],
            'status' => ConnectionStatus::CONNECTED,
        ]);

        $profile = SocialProfile::create([
            'workspace_id' => $this->workspace->id,
            'connection_id' => $connection->id,
            'client_id' => $client->id,
            'platform' => SocialPlatform::FACEBOOK,
            'profile_id' => 'fb_page_99',
            'name' => 'Taste of Italy Page',
            'capabilities' => ['supports_images' => true],
            'publishing_enabled' => true,
            'is_active' => true,
        ]);

        config()->set('services.groq.api_key', 'gsk_test_live');
        Http::fake([
            'https://api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Grand Opening of our new Bistro Location! Join us tonight. #bistro']]],
            ], 200),
        ]);

        Livewire::test(PostComposer::class)
            ->assertOk()
            ->assertSee('AI Assistant')
            ->call('openAiModal', 'base')
            ->assertSet('showAiModal', true)
            ->set('aiAction', 'caption')
            ->set('aiPromptTopic', 'Grand Opening of our new Bistro Location')
            ->set('aiTone', 'enthusiastic')
            ->call('generateAiContent')
            ->assertSet('aiGeneratedResult', 'Grand Opening of our new Bistro Location! Join us tonight. #bistro')
            ->call('applyAiResult')
            ->assertSet('showAiModal', false);
    }

    public function test_live_ai_fails_over_between_providers_and_throws_without_offline_fallback(): void
    {
        config()->set('services.groq.api_key', 'gsk_invalid');
        config()->set('services.groq.model', 'llama-3.3-70b-versatile');
        config()->set('services.gemini.api_key', 'AIza_valid_key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        Http::fake([
            'https://api.groq.com/*' => Http::response(['error' => ['message' => 'Invalid API Key']], 401),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Fresh brewed perfection starts here! #coffee']]]],
                ],
            ], 200),
        ]);

        $service = new AIAssistantService();
        $caption = $service->generateCaption($this->workspace, 'Morning Coffee', 'engaging');

        $this->assertEquals('Fresh brewed perfection starts here! #coffee', $caption);

        // When all configured providers fail, throw RuntimeException with no fake offline template
        config()->set('services.gemini.api_key', '');
        $failingService = new AIAssistantService();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid API Key');
        $failingService->generateCaption($this->workspace, 'Morning Coffee', 'engaging');
    }

    public function test_composer_surfaces_live_ai_error_without_template_fallback(): void
    {
        config()->set('services.groq.api_key', '');
        config()->set('services.openai.api_key', '');
        config()->set('services.gemini.api_key', '');

        Livewire::test(PostComposer::class)
            ->call('openAiModal', 'base')
            ->set('aiAction', 'caption')
            ->set('aiPromptTopic', 'No Key Test')
            ->call('generateAiContent')
            ->assertSet('aiGeneratedResult', '')
            ->assertSee('Live AI unavailable');
    }
}

