<?php

namespace App\Livewire\SocialAccounts;

use App\Enums\ConnectionStatus;
use App\Enums\SocialPlatform;
use App\Jobs\Analytics\SyncProfileAnalyticsJob;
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
            $importedProfiles = [];

            foreach ($this->discoveredProfiles as $item) {
                $profileId = (string) ($item['profileId'] ?? '');
                if ($profileId !== '' && in_array($profileId, $selectedIds, true)) {
                    $importedProfiles[] = SocialProfile::upsertRestoringTrashed(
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

            SyncProfileAnalyticsJob::syncStaleProfiles($importedProfiles, 0);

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

        SocialProfile::createAssistedFacebookChannel(
            $workspace->id,
            $this->assistedSubtype,
            $this->assistedName,
            $this->assistedUrl,
            $this->assistedClientId ?: null
        );

        $this->showAssistedModal = false;
        $label = $this->assistedSubtype === 'group' ? 'Facebook Group' : 'Personal Profile';
        session()->flash('success', "{$label} '{$this->assistedName}' added for 1-Click Assisted Publishing!");
    }

    public function assignProfileClient(int $profileId, $clientId): void
    {
        $profile = SocialProfile::findOrFail($profileId);
        $resolvedClientId = $clientId !== '' && $clientId !== null ? (int) $clientId : null;

        if ($resolvedClientId !== null) {
            Client::findOrFail($resolvedClientId);
        }

        $profile->update(['client_id' => $resolvedClientId]);
        session()->flash('success', "Updated client assignment for '{$profile->name}'.");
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
