<?php

namespace Tests\Feature;

use App\Livewire\Settings\WorkspaceSettings;
use App\Models\User;
use App\Services\Tenancy\WorkspaceManagerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class WorkspaceSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_settings_route_renders_and_saves_workspace_profile_and_password(): void
    {
        $user = User::factory()->create([
            'name' => 'Agency Owner',
            'email' => 'owner@socialhubpost.com',
            'password' => Hash::make('oldpassword123'),
        ]);

        $workspace = app(WorkspaceManagerService::class)->createWorkspace($user, 'Original Agency');
        $user->update(['current_workspace_id' => $workspace->id]);

        $this->actingAs($user);
        session(['active_workspace_id' => $workspace->id]);
        app()->instance('current_workspace', $workspace);

        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Workspace General')
            ->assertSee('Integration Credentials Status');

        Livewire::test(WorkspaceSettings::class)
            ->set('workspaceName', 'Updated Growth Studio')
            ->set('timezone', 'UTC')
            ->set('brandColor', '#2563eb')
            ->set('requireApprovalDefault', true)
            ->call('saveWorkspace')
            ->assertSee('Workspace settings updated successfully.')
            ->set('userName', 'Updated Owner')
            ->set('userEmail', 'updated@socialhubpost.com')
            ->call('saveProfile')
            ->assertSee('Your profile information has been saved.')
            ->set('currentPassword', 'oldpassword123')
            ->set('newPassword', 'newsecurepassword456')
            ->set('newPasswordConfirmation', 'newsecurepassword456')
            ->call('updatePassword')
            ->assertSee('Password updated cleanly.');

        $workspace->refresh();
        $user->refresh();

        $this->assertEquals('Updated Growth Studio', $workspace->name);
        $this->assertEquals('UTC', $workspace->timezone);
        $this->assertTrue((bool) ($workspace->settings['require_approval_default'] ?? false));
        $this->assertEquals('Updated Owner', $user->name);
        $this->assertTrue(Hash::check('newsecurepassword456', $user->password));
    }
}

