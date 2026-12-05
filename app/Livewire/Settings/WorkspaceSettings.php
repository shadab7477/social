<?php

namespace App\Livewire\Settings;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class WorkspaceSettings extends Component
{
    // Workspace Settings
    public string $workspaceName = '';
    public string $timezone = 'Asia/Kolkata';
    public string $brandColor = '#0f172a';
    public bool $requireApprovalDefault = false;

    // Personal Profile Settings
    public string $userName = '';
    public string $userEmail = '';

    // Password Change
    public string $currentPassword = '';
    public string $newPassword = '';
    public string $newPasswordConfirmation = '';

    public ?string $feedbackMessage = null;
    public string $feedbackType = 'success';

    public function mount(): void
    {
        $workspace = app()->bound('current_workspace') ? app('current_workspace') : null;
        $user = Auth::user();

        if ($workspace) {
            $this->workspaceName = (string) $workspace->name;
            $this->timezone = (string) ($workspace->timezone ?: 'Asia/Kolkata');
            $settings = $workspace->settings ?? [];
            $this->brandColor = (string) ($settings['brand_color'] ?? '#0f172a');
            $this->requireApprovalDefault = (bool) ($settings['require_approval_default'] ?? false);
        }

        if ($user) {
            $this->userName = (string) $user->name;
            $this->userEmail = (string) $user->email;
        }
    }

    public function saveWorkspace(): void
    {
        $this->validate([
            'workspaceName' => 'required|string|min:2|max:80',
            'timezone' => 'required|timezone',
            'brandColor' => 'nullable|string|max:20',
        ]);

        $workspace = app()->bound('current_workspace') ? app('current_workspace') : null;
        if (!$workspace) {
            return;
        }

        $settings = $workspace->settings ?? [];
        $settings['brand_color'] = $this->brandColor ?: '#0f172a';
        $settings['require_approval_default'] = $this->requireApprovalDefault;

        $workspace->update([
            'name' => trim($this->workspaceName),
            'timezone' => $this->timezone,
            'settings' => $settings,
        ]);

        session(['active_workspace_name' => $workspace->name]);

        $this->feedbackMessage = 'Workspace settings updated successfully.';
        $this->feedbackType = 'success';
    }

    public function saveProfile(): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }

        $this->validate([
            'userName' => 'required|string|min:2|max:80',
            'userEmail' => 'required|email|max:120|unique:users,email,' . $user->id,
        ]);

        $user->update([
            'name' => trim($this->userName),
            'email' => trim($this->userEmail),
        ]);

        $this->feedbackMessage = 'Your profile information has been saved.';
        $this->feedbackType = 'success';
    }

    public function updatePassword(): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }

        $this->validate([
            'currentPassword' => 'required|string',
            'newPassword' => ['required', 'string', Password::defaults(), 'same:newPasswordConfirmation'],
        ]);

        if (!Hash::check($this->currentPassword, $user->password)) {
            $this->addError('currentPassword', 'Your current password is incorrect.');
            return;
        }

        $user->update([
            'password' => Hash::make($this->newPassword),
        ]);

        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);
        $this->feedbackMessage = 'Password updated cleanly.';
        $this->feedbackType = 'success';
    }

    public function render()
    {
        $integrations = [
            [
                'name' => 'Meta (Facebook Pages & Instagram)',
                'configured' => !empty(config('services.facebook.client_id')) && !empty(config('services.facebook.client_secret')),
                'mode' => !empty(config('services.facebook.config_id')) ? 'Business Login Config' : 'Standard Scopes',
                'icon' => 'bi-facebook text-primary',
            ],
            [
                'name' => 'LinkedIn',
                'configured' => !empty(config('services.linkedin.client_id')) && !empty(config('services.linkedin.client_secret')),
                'mode' => filter_var(config('services.linkedin.org_scopes'), FILTER_VALIDATE_BOOLEAN) ? 'Personal + Pages' : 'Personal Profiles Ready',
                'icon' => 'bi-linkedin text-primary',
            ],
            [
                'name' => 'YouTube & Google Business',
                'configured' => !empty(config('services.google.client_id')) && !empty(config('services.google.client_secret')),
                'mode' => 'OAuth 2.0 + Data API v3',
                'icon' => 'bi-youtube text-danger',
            ],
            [
                'name' => 'Pinterest',
                'configured' => !empty(config('services.pinterest.client_id')) && !empty(config('services.pinterest.client_secret')),
                'mode' => filter_var(config('services.pinterest.sandbox', false), FILTER_VALIDATE_BOOLEAN) ? 'Sandbox Mode Active' : 'Production API v5',
                'icon' => 'bi-pin-angle-fill text-danger',
            ],
        ];

        return view('livewire.settings.workspace-settings', [
            'integrations' => $integrations,
            'timezones' => [
                'Asia/Kolkata' => 'Asia/Kolkata (IST, UTC+05:30)',
                'UTC' => 'UTC (Universal Time)',
                'America/New_York' => 'America/New_York (EST)',
                'America/Los_Angeles' => 'America/Los_Angeles (PST)',
                'Europe/London' => 'Europe/London (GMT/BST)',
                'Asia/Dubai' => 'Asia/Dubai (GST)',
                'Asia/Singapore' => 'Asia/Singapore (SGT)',
            ],
        ]);
    }
}

