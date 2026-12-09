<?php

namespace App\Livewire\SocialAccounts;

use App\Enums\ConnectionStatus;
use App\Enums\SocialPlatform;
use App\Models\Client;
use App\Models\SocialConnection;
use App\Models\SocialProfile;
use App\Services\Social\DTOs\DiscoveredProfileDTO;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class AccountManager extends Component
{
    // Profile Selection Modal State
    public bool $showProfileModal = false;
    public ?int $pendingConnectionId = null;
    public array $discoveredProfiles = [];
    public array $selectedProfileIds = [];
    public ?int $assignClientId = null;

    // Assisted Publishing (Facebook Group / Personal Profile) Modal State
    public bool $showAssistedModal = false;
    public string $assistedSubtype = 'group'; // 'group' or 'profile'
    public string $assistedName = '';
    public string $assistedUrl = '';
    public ?int $assistedClientId = null;

    public function mount()
    {
        if (session()->has('pending_discovered_profiles')) {
            $this->pendingConnectionId = session('pending_connection_id');
            $raw = session('pending_discovered_profiles');
            $dtos = is_string($raw) ? unserialize($raw) : $raw;

            $this->discoveredProfiles = [];
            $this->selectedProfileIds = [];

            if (is_array($dtos)) {
                foreach ($dtos as $dto) {
                    $array = $dto instanceof DiscoveredProfileDTO ? $dto->toArray() : (array)$dto;
                    $this->discoveredProfiles[] = $array;
                    $this->selectedProfileIds[] = $array['profileId'];
                }
            }

            $this->showProfileModal = true;
        }
    }

    public function importSelectedProfiles()
    {
        $workspace = app('current_workspace') ?? auth()->user()?->activeWorkspace();

        if (!$this->pendingConnectionId || !$workspace) {
            $this->showProfileModal = false;
            session()->forget(['pending_discovered_profiles', 'pending_connection_id']);
            session()->flash('error', 'Import session expired. Please click Connect or Discover Profiles again.');
            return;
        }

        try {
            $connection = SocialConnection::withoutGlobalScopes()
                ->where('workspace_id', $workspace->id)
                ->findOrFail($this->pendingConnectionId);

            $selectedIds = array_map('strval', $this->selectedProfileIds);
            $clientId = $this->assignClientId ? (int) $this->assignClientId : null;
            $importedCount = 0;

            foreach ($this->discoveredProfiles as $item) {
                $profileId = (string) ($item['profileId'] ?? '');
                if ($profileId !== '' && in_array($profileId, $selectedIds, true)) {
                    SocialProfile::upsertRestoringTrashed(
                        $workspace->id,
                        (string) $item['platform'],
                        $profileId,
                        [
                            'connection_id' => $connection->id,
                            'client_id' => $clientId,
                            'name' => $item['name'],
                            'username' => $item['username'] ?? null,
                            'avatar_url' => $item['avatarUrl'] ?? null,
                            'profile_url' => $item['profileUrl'] ?? null,
                            'access_token' => $item['accessToken'] ?? null,
                            'capabilities' => $item['capabilities'] ?? [],
                            'metadata' => $item['metadata'] ?? [],
                            'is_active' => true,
                            'publishing_enabled' => true,
                            'last_health_check_at' => now(),
                        ]
                    );
                    $importedCount++;
                }
            }

            // Clean up session
            session()->forget(['pending_discovered_profiles', 'pending_connection_id']);
            $this->showProfileModal = false;

            session()->flash('success', "Successfully imported {$importedCount} profile(s)!");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Profile import failed: ' . $e->getMessage());
            $this->showProfileModal = false;
            session()->flash('error', 'Could not import selected profiles: ' . $e->getMessage());
        }
    }

    public function openAssistedModal(string $subtype = 'group'): void
    {
        $this->assistedSubtype = in_array($subtype, ['group', 'profile'], true) ? $subtype : 'group';
        $this->assistedName = '';
        $this->assistedUrl = '';
        $this->assistedClientId = null;
        $this->resetValidation();
        $this->showAssistedModal = true;
    }

    public function saveAssistedChannel(): void
    {
        $this->validate([
            'assistedSubtype' => ['required', 'in:group,profile'],
            'assistedName' => ['required', 'string', 'min:2', 'max:120'],
            'assistedUrl' => ['required', 'url', 'max:1024', 'regex:/^https?:\/\/(www\.|m\.|mbasic\.)?(facebook\.com|fb\.com)\/.+/i'],
        ], [
            'assistedUrl.regex' => 'Please enter a valid Facebook Group or Personal Profile URL (e.g. https://www.facebook.com/groups/...).',
        ]);

        $workspace = app('current_workspace') ?? auth()->user()?->activeWorkspace();
        if (!$workspace) {
            return;
        }

        $cleanUrl = trim($this->assistedUrl);
        $accountKey = 'assisted_fb_' . substr(md5(strtolower($cleanUrl)), 0, 16);

        $connection = SocialConnection::upsertRestoringTrashed(
            $workspace->id,
            SocialPlatform::FACEBOOK->value,
            $accountKey,
            [
                'account_name' => trim($this->assistedName) . ' (Assisted)',
                'access_token' => 'assisted_share_mode',
                'status' => ConnectionStatus::CONNECTED,
                'scopes' => ['assisted_share'],
                'last_sync_at' => now(),
                'last_error_message' => null,
            ]
        );

        SocialProfile::upsertRestoringTrashed(
            $workspace->id,
            SocialPlatform::FACEBOOK->value,
            $accountKey,
            [
                'connection_id' => $connection->id,
                'client_id' => $this->assistedClientId ?: null,
                'name' => trim($this->assistedName),
                'avatar_url' => null,
                'profile_url' => $cleanUrl,
                'access_token' => 'assisted_share_mode',
                'capabilities' => [
                    'text_limit' => 63206,
                    'supports_text' => true,
                    'supports_images' => true,
                    'max_images' => 10,
                    'supports_video' => true,
                    'supports_links' => true,
                    'supports_scheduling' => true,
                ],
                'metadata' => [
                    'publishing_mode' => 'assisted',
                    'channel_subtype' => $this->assistedSubtype,
                    'target_url' => $cleanUrl,
                ],
                'is_active' => true,
                'publishing_enabled' => true,
                'last_health_check_at' => now(),
            ]
        );

        $this->showAssistedModal = false;
        $label = $this->assistedSubtype === 'group' ? 'Facebook Group' : 'Personal Profile';
        session()->flash('success', "{$label} '{$this->assistedName}' added for 1-Click Assisted Publishing!");
    }

    public function disconnectConnection(int $connectionId)
    {
        $connection = SocialConnection::findOrFail($connectionId);
        $name = $connection->account_name;

        // Disconnect connection and disable publishing for all child profiles
        $connection->update(['status' => ConnectionStatus::DISCONNECTED]);
        $connection->profiles()->update(['publishing_enabled' => false, 'is_active' => false]);

        session()->flash('success', "Disconnected {$name}. Publishing has been disabled for its profiles.");
    }

    public function deleteConnection(int $connectionId)
    {
        $connection = SocialConnection::findOrFail($connectionId);
        $name = $connection->account_name;
        $connection->profiles()->delete();
        $connection->delete();

        session()->flash('success', "Removed connection '{$name}'.");
    }

    public function discoverForConnection(int $connectionId)
    {
        $connection = SocialConnection::findOrFail($connectionId);
        $platEnum = $connection->platform instanceof SocialPlatform
            ? $connection->platform
            : SocialPlatform::from((string) $connection->platform);

        try {
            $provider = app(\App\Services\Social\Registry\SocialProviderManager::class)->getOAuthProvider($platEnum);
            $tokenDto = new \App\Services\Social\DTOs\OAuthTokenDTO(
                accessToken: $connection->access_token,
                refreshToken: $connection->refresh_token,
                expiresAt: $connection->token_expires_at,
                scopes: $connection->scopes ?? [],
                accountId: $connection->account_id,
                accountName: $connection->account_name,
                accountEmail: $connection->account_email,
            );

            $dtos = $provider->discoverProfiles($tokenDto);

            if (empty($dtos)) {
                session()->flash('error', "No {$platEnum->label()} pages, channels, or locations were found for '{$connection->account_name}'.");
                return;
            }

            $this->pendingConnectionId = $connection->id;
            $this->discoveredProfiles = [];
            $this->selectedProfileIds = [];

            foreach ($dtos as $dto) {
                $arr = $dto instanceof DiscoveredProfileDTO ? $dto->toArray() : (array) $dto;
                $this->discoveredProfiles[] = $arr;
                $this->selectedProfileIds[] = $arr['profileId'];
            }

            $this->showProfileModal = true;
        } catch (\Throwable $e) {
            session()->flash('error', "Could not fetch profiles for '{$connection->account_name}': " . $e->getMessage());
        }
    }

    public function toggleProfilePublishing(int $profileId)
    {
        $profile = SocialProfile::findOrFail($profileId);
        $profile->update([
            'publishing_enabled' => !$profile->publishing_enabled,
        ]);

        $status = $profile->publishing_enabled ? 'enabled' : 'disabled';
        session()->flash('success', "Publishing {$status} for '{$profile->name}'.");
    }

    public function deleteProfile(int $profileId)
    {
        $profile = SocialProfile::findOrFail($profileId);
        $name = $profile->name;
        $profile->delete();

        session()->flash('success', "Profile '{$name}' removed.");
    }

    /**
     * Instantly connect demo Facebook, Instagram & LinkedIn profiles for local testing.
     */
    public function connectDemoProfiles()
    {
        $workspace = app('current_workspace');

        // Create, restore, or find Demo Connection
        $connection = SocialConnection::upsertRestoringTrashed(
            $workspace->id,
            SocialPlatform::FACEBOOK->value,
            'demo_meta_account_101',
            [
                'account_name' => $workspace->name . ' (Demo Account)',
                'account_email' => 'demo@example.com',
                'access_token' => 'mock_access_token_demo_' . time(),
                'status' => ConnectionStatus::CONNECTED,
                'scopes' => ['pages_show_list', 'pages_manage_posts', 'instagram_basic', 'instagram_content_publish'],
                'last_sync_at' => now(),
            ]
        );

        // 1. Demo Facebook Page
        SocialProfile::upsertRestoringTrashed(
            $workspace->id,
            SocialPlatform::FACEBOOK->value,
            'fb_page_demo_101',
            [
                'connection_id' => $connection->id,
                'name' => $workspace->name . ' Facebook Page',
                'username' => 'freelancers_it',
                'avatar_url' => 'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?w=120&auto=format&fit=crop&q=60',
                'profile_url' => 'https://facebook.com',
                'access_token' => 'mock_page_token_demo_' . time(),
                'capabilities' => [
                    'text_limit' => 63206,
                    'supports_text' => true,
                    'supports_images' => true,
                    'max_images' => 10,
                    'supports_video' => true,
                    'supports_reels' => true,
                    'supports_stories' => true,
                    'supports_links' => true,
                    'supports_scheduling' => true,
                ],
                'is_active' => true,
                'publishing_enabled' => true,
                'last_health_check_at' => now(),
            ]
        );

        // 2. Demo Instagram Account
        SocialProfile::upsertRestoringTrashed(
            $workspace->id,
            SocialPlatform::INSTAGRAM->value,
            'ig_profile_demo_102',
            [
                'connection_id' => $connection->id,
                'name' => $workspace->name . ' Instagram',
                'username' => 'freelancers_it_official',
                'avatar_url' => 'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?w=120&auto=format&fit=crop&q=60',
                'profile_url' => 'https://instagram.com/freelancers_it_official',
                'access_token' => 'mock_page_token_demo_' . time(),
                'capabilities' => [
                    'text_limit' => 2200,
                    'supports_text' => false,
                    'supports_images' => true,
                    'max_images' => 10,
                    'supports_carousel' => true,
                    'supports_video' => true,
                    'supports_reels' => true,
                    'supports_scheduling' => true,
                ],
                'is_active' => true,
                'publishing_enabled' => true,
                'last_health_check_at' => now(),
            ]
        );

        // 3. Demo LinkedIn Page
        SocialProfile::upsertRestoringTrashed(
            $workspace->id,
            SocialPlatform::LINKEDIN->value,
            'urn:li:organization:demo_company_103',
            [
                'connection_id' => $connection->id,
                'name' => $workspace->name . ' LinkedIn',
                'username' => 'freelancers-it-company',
                'avatar_url' => 'https://images.unsplash.com/photo-1570295999919-56ceb5ecca61?w=120&auto=format&fit=crop&q=60',
                'profile_url' => 'https://linkedin.com',
                'access_token' => 'mock_page_token_demo_' . time(),
                'capabilities' => [
                    'text_limit' => 3000,
                    'supports_text' => true,
                    'supports_images' => true,
                    'max_images' => 9,
                    'supports_video' => true,
                    'supports_links' => true,
                    'supports_scheduling' => true,
                ],
                'is_active' => true,
                'publishing_enabled' => true,
                'last_health_check_at' => now(),
            ]
        );

        session()->flash('success', 'Demo accounts connected successfully! You can now test composing, scheduling, and publishing posts across Facebook, Instagram, and LinkedIn.');
    }

    public function render()
    {
        $workspace = app('current_workspace');
        $connections = $workspace->hasMany(SocialConnection::class)->with('profiles.client')->get();
        $clients = Client::all();

        // Calculate profile counts per platform
        $connectedProfiles = SocialProfile::all();
        $platformCounts = [];
        foreach ($connectedProfiles as $p) {
            $platKey = $p->platform instanceof SocialPlatform ? $p->platform->value : (string) $p->platform;
            $platformCounts[$platKey] = ($platformCounts[$platKey] ?? 0) + 1;
        }

        $allPlatforms = SocialPlatform::activeCases();

        return view('livewire.social-accounts.account-manager', [
            'connections' => $connections,
            'clients' => $clients,
            'allPlatforms' => $allPlatforms,
            'platformCounts' => $platformCounts,
        ]);
    }
}
