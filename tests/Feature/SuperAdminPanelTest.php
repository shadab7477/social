<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\PostStatus;
use App\Enums\SocialPlatform;
use App\Enums\WorkspaceRole;
use App\Livewire\Admin\AdminDashboard;
use App\Models\Post;
use App\Models\PostVariant;
use App\Models\SocialConnection;
use App\Models\SocialProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Tenancy\WorkspaceManagerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class SuperAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Regular user cannot access super admin panel.
     */
    public function test_regular_user_forbidden_from_admin_panel(): void
    {
        $regularUser = User::factory()->create(['is_super_admin' => false]);
        $workspaceManager = app(WorkspaceManagerService::class);
        $workspace = $workspaceManager->createWorkspace($regularUser, 'Regular Workspace');

        $this->actingAs($regularUser);
        session(['active_workspace_id' => $workspace->id]);
        app()->instance('current_workspace', $workspace);

        $response = $this->get('/admin');
        $response->assertStatus(403);
    }

    /**
     * Super admin can access master admin panel.
     */
    public function test_super_admin_can_access_admin_panel(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $workspaceManager = app(WorkspaceManagerService::class);
        $workspace = $workspaceManager->createWorkspace($admin, 'Admin Workspace');

        $this->actingAs($admin);
        session(['active_workspace_id' => $workspace->id]);
        app()->instance('current_workspace', $workspace);

        $response = $this->get('/admin');
        $response->assertStatus(200);
        $response->assertSee('Platform Master Control Panel');
    }

    /**
     * Super admin can switch into any tenant workspace.
     */
    public function test_super_admin_can_switch_into_any_workspace(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $workspaceManager = app(WorkspaceManagerService::class);
        $adminWorkspace = $workspaceManager->createWorkspace($admin, 'Admin HQ');

        $tenantUser = User::factory()->create(['is_super_admin' => false]);
        $tenantWorkspace = $workspaceManager->createWorkspace($tenantUser, 'Client Agency Beta');

        $this->actingAs($admin);
        session(['active_workspace_id' => $adminWorkspace->id]);
        app()->instance('current_workspace', $adminWorkspace);

        Livewire::test(AdminDashboard::class)
            ->call('switchIntoWorkspace', $tenantWorkspace->id)
            ->assertRedirect(route('dashboard'));

        $this->assertEquals($tenantWorkspace->id, session('active_workspace_id'));
    }

    /**
     * Super admin can toggle super admin status and update member roles.
     */
    public function test_super_admin_management_actions(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $workspaceManager = app(WorkspaceManagerService::class);
        $workspace = $workspaceManager->createWorkspace($admin, 'Master Workspace');

        $targetUser = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($admin);
        session(['active_workspace_id' => $workspace->id]);
        app()->instance('current_workspace', $workspace);

        Livewire::test(AdminDashboard::class)
            ->call('toggleSuperAdmin', $targetUser->id);

        $targetUser->refresh();
        $this->assertTrue($targetUser->is_super_admin);
    }

    /**
     * Super admin redesigned dashboard renders all Finora bento widgets and exports CSV.
     */
    public function test_super_admin_finora_overview_charts_and_csv_export(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true, 'name' => 'Shadab Khan']);
        $workspaceManager = app(WorkspaceManagerService::class);
        $workspace = $workspaceManager->createWorkspace($admin, 'Finora Test Agency');

        $connection = SocialConnection::create([
            'workspace_id' => $workspace->id,
            'platform' => SocialPlatform::FACEBOOK,
            'account_id' => 'fb_acc_101',
            'account_name' => 'Finora Account',
            'access_token' => 'fake-token-101',
            'scopes' => ['pages_show_list'],
            'status' => ConnectionStatus::CONNECTED,
        ]);

        $profile = SocialProfile::create([
            'workspace_id' => $workspace->id,
            'connection_id' => $connection->id,
            'platform' => SocialPlatform::FACEBOOK,
            'profile_id' => 'fb_page_101',
            'name' => 'Finora Page',
            'capabilities' => ['supports_analytics' => true],
            'is_active' => true,
            'publishing_enabled' => true,
        ]);

        $post = Post::create([
            'workspace_id' => $workspace->id,
            'author_id' => $admin->id,
            'base_caption' => 'Scheduled launch update',
            'status' => PostStatus::PUBLISHED,
        ]);

        PostVariant::create([
            'post_id' => $post->id,
            'social_profile_id' => $profile->id,
            'status' => PostStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        $this->actingAs($admin);
        session(['active_workspace_id' => $workspace->id]);
        app()->instance('current_workspace', $workspace);

        Livewire::test(AdminDashboard::class)
            ->assertSee('Welcome back, Shadab!')
            ->assertSee('Platform Master Control Panel')
            ->assertSee('Publishing Overviews')
            ->assertSee('Platform Channels')
            ->assertSee('Recent Workspaces')
            ->assertSee('Finora Test Agency')
            ->set('chartRange', '30d')
            ->assertSee('Last 30 Days')
            ->set('chartRange', '6m')
            ->assertSee('Last 6 Months')
            ->call('exportPlatformCsv')
            ->assertFileDownloaded('socialhubpost-admin-report-' . now()->format('Y-m-d') . '.csv');
    }

    /**
     * Super admin can create users with password, reset password, manage workspaces, channels, and queue.
     */
    public function test_super_admin_full_user_workspace_channel_and_queue_operations(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $workspaceManager = app(WorkspaceManagerService::class);
        $workspace = $workspaceManager->createWorkspace($admin, 'HQ Workspace');

        $memberUser = User::factory()->create(['is_super_admin' => false]);
        $member = WorkspaceMember::create([
            'workspace_id' => $workspace->id,
            'user_id' => $memberUser->id,
            'role' => WorkspaceRole::EDITOR,
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $connection = SocialConnection::create([
            'workspace_id' => $workspace->id,
            'platform' => SocialPlatform::INSTAGRAM,
            'account_id' => 'ig_acc_999',
            'account_name' => 'Finora IG Account',
            'access_token' => 'fake-ig-token',
            'scopes' => ['instagram_basic'],
            'status' => ConnectionStatus::CONNECTED,
        ]);

        $profile = SocialProfile::create([
            'workspace_id' => $workspace->id,
            'connection_id' => $connection->id,
            'platform' => SocialPlatform::INSTAGRAM,
            'profile_id' => 'ig_prof_999',
            'name' => 'Finora IG',
            'capabilities' => ['supports_analytics' => true],
            'is_active' => true,
            'publishing_enabled' => true,
        ]);

        $post = Post::create([
            'workspace_id' => $workspace->id,
            'author_id' => $admin->id,
            'base_caption' => 'Failed campaign post',
            'status' => PostStatus::FAILED,
        ]);

        $variant = PostVariant::create([
            'post_id' => $post->id,
            'social_profile_id' => $profile->id,
            'status' => PostStatus::FAILED,
            'error_message' => 'Simulated rate limit',
        ]);

        $this->actingAs($admin);
        session(['active_workspace_id' => $workspace->id]);
        app()->instance('current_workspace', $workspace);

        Livewire::test(AdminDashboard::class)
            ->call('openCreateUserModal')
            ->set('newUserName', 'Ananya Verma')
            ->set('newUserEmail', 'ananya@example.com')
            ->set('newUserPassword', 'Secret#1234')
            ->set('newUserIsAdmin', false)
            ->call('createUser')
            ->assertSet('showCreateUserModal', false);

        $created = User::where('email', 'ananya@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('Secret#1234', (string) $created->password));

        Livewire::test(AdminDashboard::class)
            ->call('openPasswordModal', $created->id)
            ->set('newPassword', 'Updated#5678')
            ->call('resetPassword')
            ->assertSet('showPasswordModal', false);

        $created->refresh();
        $this->assertTrue(Hash::check('Updated#5678', (string) $created->password));

        Livewire::test(AdminDashboard::class)
            ->call('openEditWorkspaceModal', $workspace->id)
            ->set('editWorkspaceName', 'HQ Enterprise')
            ->set('editPlanType', 'enterprise')
            ->set('editMaxProfiles', 50)
            ->call('saveWorkspacePlan')
            ->call('toggleWorkspaceStatus', $workspace->id)
            ->call('openTeamModal', $workspace->id)
            ->call('updateMemberRole', $member->id, 'manager')
            ->call('closeTeamModal')
            ->call('filterPlatform', 'instagram')
            ->assertSet('activeTab', 'social_profiles')
            ->call('toggleProfilePublishing', $profile->id)
            ->call('setTab', 'posts')
            ->set('postSearch', 'Failed campaign')
            ->assertSee('Simulated rate limit')
            ->call('deletePostVariant', $variant->id)
            ->call('deleteUser', $created->id);

        $workspace->refresh();
        $member->refresh();
        $profile->refresh();

        $this->assertSame('HQ Enterprise', $workspace->name);
        $this->assertSame('enterprise', $workspace->plan_type);
        $this->assertSame(50, $workspace->max_profiles);
        $this->assertFalse($workspace->is_active);
        $this->assertSame(WorkspaceRole::MANAGER, $member->role);
        $this->assertFalse($profile->publishing_enabled);
        $this->assertNull(PostVariant::find($variant->id));
        $this->assertNull(User::find($created->id));
    }
}

