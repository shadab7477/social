<div>
    <!-- Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <p class="text-muted small mb-0">
                Connect your own channels or invite a client to authorize their pages without sharing passwords.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('extension.download') }}" class="btn btn-sm btn-white bg-white border rounded-pill px-3 fw-semibold text-decoration-none text-dark">
                <i class="bi bi-puzzle text-indigo me-1" aria-hidden="true"></i> Chrome Extension
            </a>
            <button type="button" wire:click="openAssistedModal('group')" class="btn btn-sm btn-white bg-white border rounded-pill px-3 fw-semibold">
                <i class="bi bi-people text-primary me-1" aria-hidden="true"></i> Add FB Group / Profile
            </button>
            <button type="button" class="btn btn-sm btn-white bg-white border rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#clientConnectModal">
                <i class="bi bi-link-45deg text-primary me-1" aria-hidden="true"></i> Share Client Connect Link
            </button>
            @if ($connections->pluck('profiles')->flatten()->count() > 0)
                <a href="{{ route('composer') }}" wire:navigate class="btn-black-pill text-decoration-none">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> <span>Create Post</span>
                </a>
            @endif
        </div>
    </div>

    @if (!config('services.facebook.client_id'))
        <div class="alert alert-info border-0 shadow-sm d-flex align-items-start gap-3 mb-4">
            <i class="bi bi-info-circle-fill fs-5 text-primary mt-1" aria-hidden="true"></i>
            <div class="small flex-grow-1">
                <strong class="d-block text-dark mb-1">Meta Setup Notice</strong>
                <span>
                    Add your <code>META_APP_ID</code> and <code>META_APP_SECRET</code> in <code>.env</code> from <a href="https://developers.facebook.com" target="_blank" class="alert-link text-decoration-underline">developers.facebook.com</a> to enable Facebook and Instagram connections.
                </span>
            </div>
        </div>
    @endif

    <!-- Active Connections & Profiles Section -->
    <div class="card border shadow-sm mb-4 overflow-hidden">
        <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
            <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                <span class="icon-chip chip-emerald" style="width: 28px; height: 28px; font-size: 0.85rem; background: #eef6df; color: #064e3b;">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                </span>
                <span>Connected Profiles &amp; Pages ({{ $connections->pluck('profiles')->flatten()->count() }})</span>
            </h2>
        </div>
        <div class="card-body p-0">
            @if ($connections->count() > 0)
                <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Connected social profiles">
                    <table class="table table-hover align-middle mb-0 table-stack-mobile">
                        <thead class="small text-uppercase">
                            <tr>
                                <th scope="col" class="ps-4">Profile / Page</th>
                                <th scope="col">Platform</th>
                                <th scope="col">Assigned Client</th>
                                <th scope="col">Health</th>
                                <th scope="col">Publishing</th>
                                <th scope="col">Last Sync</th>
                                <th scope="col" class="pe-4 text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($connections as $conn)
                                @forelse ($conn->profiles as $profile)
                                    @php
                                        $profPlat = $profile->platform instanceof \App\Enums\SocialPlatform ? $profile->platform : \App\Enums\SocialPlatform::tryFrom($profile->platform);
                                    @endphp
                                    <tr>
                                        <td class="ps-4 td-primary-stack" data-label="Profile / Page">
                                            <div class="d-flex align-items-center gap-2 min-w-0">
                                                @if ($profile->avatar_url)
                                                    <img src="{{ $profile->avatar_url }}" alt="{{ $profile->name }}" class="rounded-circle flex-shrink-0 border" style="width: 36px; height: 36px; object-fit: cover;" onerror="this.classList.add('d-none'); if (this.nextElementSibling) { this.nextElementSibling.classList.remove('d-none'); this.nextElementSibling.classList.add('d-inline-flex'); }">
                                                    <span class="platform-icon {{ $profPlat?->value ?? 'facebook' }} flex-shrink-0 d-none rounded-circle" style="width: 36px; height: 36px;">
                                                        <i class="bi {{ $profPlat?->icon() ?? 'bi-share' }}"></i>
                                                    </span>
                                                @else
                                                    <span class="platform-icon {{ $profPlat?->value ?? 'facebook' }} flex-shrink-0 rounded-circle" style="width: 36px; height: 36px;">
                                                        <i class="bi {{ $profPlat?->icon() ?? 'bi-share' }}"></i>
                                                    </span>
                                                @endif
                                                <div class="min-w-0 flex-grow-1">
                                                    <div class="fw-semibold text-dark text-truncate d-flex align-items-center gap-1 flex-wrap">
                                                        <span>{{ $profile->name }}</span>
                                                        @if ($profile->isAssistedChannel())
                                                            <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill" style="font-size: 0.65rem;">
                                                                {{ $profile->channelSubtypeLabel() ?? 'Assisted' }} · 1-Click Share
                                                            </span>
                                                        @endif
                                                    </div>
                                                    @if ($profile->username)
                                                        <div class="text-muted small text-truncate">&#64;{{ $profile->username }}</div>
                                                    @elseif ($profile->isAssistedChannel() && $profile->assistedTargetUrl())
                                                        <div class="text-muted small text-truncate" style="max-width: 240px;">{{ $profile->assistedTargetUrl() }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Platform">
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <span class="platform-icon {{ $profPlat?->value ?? 'facebook' }}" style="width: 24px; height: 24px; font-size: 0.75rem;">
                                                    <i class="bi {{ $profPlat?->icon() ?? 'bi-share' }}"></i>
                                                </span>
                                                <span class="small fw-medium">{{ $profPlat?->label() }}</span>
                                            </div>
                                        </td>
                                        <td data-label="Client">
                                            <select wire:change="assignProfileClient({{ $profile->id }}, $event.target.value)"
                                                class="form-select form-select-sm bg-white border rounded-pill py-1 px-3"
                                                style="min-width: 145px; font-size: 0.76rem;"
                                                aria-label="Assign client for {{ $profile->name }}">
                                                <option value="">Workspace Default</option>
                                                @foreach ($clients as $c)
                                                    <option value="{{ $c->id }}" {{ (int) $profile->client_id === (int) $c->id ? 'selected' : '' }}>
                                                        {{ $c->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td data-label="Health">
                                            <span class="badge {{ $conn->status->badgeClass() }}">
                                                {{ $conn->status->label() }}
                                            </span>
                                        </td>
                                        <td data-label="Publishing">
                                            <button type="button" wire:click="toggleProfilePublishing({{ $profile->id }})" class="btn btn-sm rounded-pill py-1 px-3 fw-semibold border" style="font-size: 0.74rem; {{ $profile->publishing_enabled ? 'background: #eef6d6; color: #064e3b; border-color: #dcebc2 !important;' : 'background: #f8fafc; color: #64748b;' }}">
                                                <i class="bi {{ $profile->publishing_enabled ? 'bi-check2' : 'bi-pause' }} me-1"></i>
                                                {{ $profile->publishing_enabled ? 'Enabled' : 'Paused' }}
                                            </button>
                                        </td>
                                        <td class="small text-muted" data-label="Last Sync">
                                            {{ $conn->last_sync_at ? $conn->last_sync_at->diffForHumans() : '—' }}
                                        </td>
                                        <td class="pe-4 text-end" data-label="Actions">
                                            <div class="btn-group btn-group-sm">
                                                @if (!$profile->isAssistedChannel())
                                                    <button type="button" wire:click="discoverForConnection({{ $conn->id }})" wire:loading.attr="disabled" class="btn btn-light border text-primary" title="Sync / Re-select Pages from this connection" aria-label="Sync Pages">
                                                        <i class="bi bi-arrow-repeat"></i>
                                                    </button>
                                                @endif
                                                <button wire:click="deleteProfile({{ $profile->id }})" wire:confirm="Are you sure you want to remove this profile from your workspace?" class="btn btn-light border text-danger" title="Remove Profile" aria-label="Remove Profile">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    @php
                                        $connPlat = $conn->platform instanceof \App\Enums\SocialPlatform ? $conn->platform : \App\Enums\SocialPlatform::tryFrom($conn->platform);
                                    @endphp
                                    <tr>
                                        <td colspan="7" class="px-3 py-3 text-muted small">
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 text-start">
                                                <div>
                                                    <span class="badge bg-light text-dark border me-2">{{ $connPlat?->label() }}</span>
                                                    Account <strong>'{{ $conn->account_name }}'</strong> is authorized, but no pages or channels have been selected yet.
                                                </div>
                                                <div class="d-inline-flex flex-wrap gap-1">
                                                    <button type="button" wire:click="discoverForConnection({{ $conn->id }})" wire:loading.attr="disabled" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-1">
                                                        <span wire:loading.remove wire:target="discoverForConnection({{ $conn->id }})"><i class="bi bi-arrow-repeat me-1"></i>Select Pages</span>
                                                        <span wire:loading wire:target="discoverForConnection({{ $conn->id }})"><span class="spinner-border spinner-border-sm"></span></span>
                                                    </button>
                                                    <button type="button" wire:click="deleteConnection({{ $conn->id }})" wire:confirm="Remove this unused account connection?" class="btn btn-xs btn-light border text-danger rounded-pill px-2 py-1" title="Remove Connection" aria-label="Remove Connection">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty-state 
                    icon="bi-share"
                    title="No social accounts connected"
                    description="Connect your social media accounts below to start scheduling and publishing posts."
                />
            @endif
        </div>
    </div>

    <!-- Available Platforms Grid (Balanced 3x2 Finora Bento) -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h6 fw-bold text-dark mb-0">Connect a Platform</h2>
            <span class="text-muted small">Authorize official OAuth channels or send a direct client invite link</span>
        </div>
    </div>
    <div class="row g-3">
        @foreach ($allPlatforms as $platform)
            @php
                $connectedCount = $platformCounts[$platform->value] ?? 0;
                $isOAuthReady = in_array($platform->value, ['facebook', 'instagram', 'linkedin', 'youtube', 'google_business', 'pinterest'], true);
            @endphp
            <div class="col-xl-4 col-md-6">
                <div class="card-frosted platform-card-elevated h-100 p-3 p-sm-4 d-flex flex-column">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <span class="platform-icon {{ $platform->value }} flex-shrink-0 rounded-3" style="width: 40px; height: 40px; font-size: 1.15rem;">
                                <i class="bi {{ $platform->icon() }}" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0">
                                <h3 class="small fw-bold mb-1 text-dark text-truncate" style="font-size: 0.92rem;">{{ $platform->label() }}</h3>
                                @if ($connectedCount > 0)
                                    <span class="badge rounded-pill px-2 py-1 fw-semibold" style="font-size: 0.68rem; background: #dcfce7; color: #15803d;">
                                        <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>{{ $connectedCount }} Connected
                                    </span>
                                @else
                                    <span class="text-muted" style="font-size: 0.74rem;">Not connected</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <p class="text-muted small mb-3 flex-grow-1" style="font-size: 0.8rem; line-height: 1.5;">
                        @switch($platform->value)
                            @case('facebook') Publish posts, photos, videos &amp; Reels to Facebook Pages. @break
                            @case('instagram') Schedule single posts, carousels &amp; Reels to Business accounts. @break
                            @case('linkedin') Share updates to Personal Profiles &amp; Company Pages. @break
                            @case('youtube') Upload standard videos &amp; Shorts with custom thumbnails. @break
                            @case('pinterest') Pin images, videos &amp; destination links straight to boards. @break
                            @case('google_business') Publish local posts, offers &amp; CTAs on Google Search &amp; Maps. @break
                        @endswitch
                    </p>

                    <div class="mt-auto">
                        @if ($isOAuthReady)
                            @php
                                $currWs = app('current_workspace');
                                $cardDirectUrl = $currWs ? route('client-connect.oauth', ['uuid' => $currWs->uuid, 'platform' => $platform->value]) : '';
                                $platformWaText = 'Hi! Please click this secure link to connect your official ' . $platform->label() . ' account for ' . ($currWs?->name ?? 'our agency') . ': ' . $cardDirectUrl;
                            @endphp
                            <div class="d-flex align-items-center gap-2">
                                <a href="{{ route('oauth.connect', ['platform' => $platform->value]) }}"
                                   class="btn btn-sm rounded-pill flex-grow-1 d-flex align-items-center justify-content-center gap-2 fw-bold py-2 {{ $connectedCount > 0 ? 'btn-light border bg-white text-dark' : '' }}"
                                   @if($connectedCount === 0) style="background: #d9f94b; color: #0f172a; border: 1px solid #c5e834;" @endif>
                                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                    <span>{{ $connectedCount > 0 ? 'Add Another' : 'Connect ' . $platform->label() }}</span>
                                </a>

                                <!-- Client Direct Connect Share Dropdown -->
                                <div class="dropdown">
                                    <button type="button" class="btn btn-light border btn-sm rounded-pill px-2 d-flex align-items-center justify-content-center" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Share {{ $platform->label() }} client invite link" title="Share Client Connect Link">
                                        <i class="bi bi-share" aria-hidden="true"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 p-2" style="width: min(260px, calc(100dvw - 2rem)); border-radius: 16px;">
                                        <li class="px-2 py-1">
                                            <span class="small fw-bold text-dark d-block">Invite Client for {{ $platform->label() }}</span>
                                            <span class="text-muted" style="font-size: 0.72rem;">Client taps this link to authorize directly without sharing passwords.</span>
                                        </li>
                                        <li><hr class="dropdown-divider my-1"></li>
                                        <li>
                                            <button type="button" class="dropdown-item small d-flex align-items-center gap-2 py-2 rounded" onclick="navigator.clipboard.writeText('{{ $cardDirectUrl }}'); this.innerHTML='<i class=\'bi bi-check-lg text-success\'></i> <span>URL Copied!</span>'; setTimeout(() => this.innerHTML='<i class=\'bi bi-clipboard\'></i> <span>Copy Direct URL</span>', 2000);">
                                                <i class="bi bi-clipboard" aria-hidden="true"></i>
                                                <span>Copy Direct URL</span>
                                            </button>
                                        </li>
                                        <li>
                                            <a class="dropdown-item small d-flex align-items-center gap-2 py-2 rounded text-success" href="https://api.whatsapp.com/send?text={{ urlencode($platformWaText) }}" target="_blank">
                                                <i class="bi bi-whatsapp" aria-hidden="true"></i>
                                                <span>Share on WhatsApp</span>
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item small d-flex align-items-center gap-2 py-2 rounded text-muted" href="mailto:?subject={{ urlencode('Connect your ' . $platform->label() . ' account') }}&body={{ urlencode($platformWaText) }}">
                                                <i class="bi bi-envelope" aria-hidden="true"></i>
                                                <span>Share via Email</span>
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            @if ($platform->value === 'facebook')
                                <button type="button" wire:click="openAssistedModal('group')" class="btn btn-sm w-100 rounded-pill mt-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-1" style="font-size: 0.75rem; background: #f8faf9; border: 1px solid #e5ece8; color: #064e3b;">
                                    <i class="bi bi-people-fill"></i> + Connect FB Group or Profile
                                </button>
                            @endif
                        @else
                            <a href="{{ route('settings.index') }}" wire:navigate class="btn btn-light border btn-sm rounded-pill w-100 text-dark">
                                <i class="bi bi-gear me-1" aria-hidden="true"></i> Configure OAuth
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Post-OAuth Profile Selection Modal -->
    @if ($showProfileModal)
        <div class="modal fade show d-block" tabindex="-1" style="background-color: rgba(0,0,0,0.5);">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <div class="modal-content shadow border-0">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title fs-6 fw-bold mb-0">Select Social Profiles / Pages to Import</h5>
                            <span class="text-muted small">Choose the specific pages or channels you want to manage.</span>
                        </div>
                        <button type="button" class="btn-close" wire:click="$set('showProfileModal', false)"></button>
                    </div>
                    <form wire:submit="importSelectedProfiles">
                        <div class="modal-body">
                            <!-- Client Assignment Selector -->
                            <div class="mb-4 bg-light p-3 rounded-3">
                                <label class="form-label small fw-semibold text-dark">Assign to Agency Client (Optional):</label>
                                <select class="form-select bg-white" wire:model="assignClientId">
                                    <option value="">No Client (Workspace General / Agency Self)</option>
                                    @foreach ($clients as $client)
                                        <option value="{{ $client->id }}">{{ $client->name }} ({{ $client->client_code }})</option>
                                    @endforeach
                                </select>
                                <div class="form-text small">Attaching imported profiles to a client isolates them for client reporting and client reviewer access.</div>
                            </div>

                            <!-- Discovered Profiles List -->
                            <label class="form-label small fw-semibold mb-2">Discovered Accounts ({{ count($discoveredProfiles) }} available):</label>
                            <div class="list-group">
                                @forelse ($discoveredProfiles as $item)
                                    <label class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 p-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <input class="form-check-input flex-shrink-0" type="checkbox" value="{{ $item['profileId'] }}" wire:model="selectedProfileIds">
                                            @if ($item['avatarUrl'])
                                                <img src="{{ $item['avatarUrl'] }}" alt="{{ $item['name'] }}" class="rounded-circle" style="width: 40px; height: 40px; object-fit: cover;">
                                            @else
                                                <span class="platform-icon {{ $item['platform'] }}" style="width: 40px; height: 40px;">
                                                    <i class="bi {{ \App\Enums\SocialPlatform::tryFrom($item['platform'])?->icon() }}"></i>
                                                </span>
                                            @endif
                                            <div>
                                                <div class="fw-semibold text-dark">{{ $item['name'] }}</div>
                                                <div class="text-muted small">
                                                    <span class="badge bg-light text-dark border me-1">{{ ucfirst($item['platform']) }}</span>
                                                    @if (!empty($item['username'])) &#64;{{ $item['username'] }} @endif
                                                </div>
                                            </div>
                                        </div>
                                        <span class="badge bg-success-subtle text-success small">Discovered</span>
                                    </label>
                                @empty
                                    <div class="p-4 text-center text-muted small">
                                        No pages or accounts were discovered for this login.
                                    </div>
                                @endforelse
                            </div>
                        </div>
                        <div class="modal-footer bg-light py-2">
                            <button type="button" class="btn btn-sm btn-secondary" wire:click="$set('showProfileModal', false)">Cancel</button>
                            <button type="submit" class="btn btn-sm btn-primary">Import Selected Profiles</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <!-- Client Connect Share Modal -->
    @php
        $currWs = app('current_workspace');
        $clientConnectUrl = $currWs ? route('client-connect.show', ['uuid' => $currWs->uuid]) : '';
        $waMessage = 'Hi! Please click this link to securely connect your official Facebook, Instagram, or LinkedIn accounts so we can manage your social media marketing: ' . $clientConnectUrl;
    @endphp
    <div class="modal fade" id="clientConnectModal" tabindex="-1" aria-labelledby="clientConnectModalLabel" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="clientConnectModalLabel">
                        <i class="bi bi-link-45deg text-primary fs-4"></i>
                        <span>Client Social Connect Link</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">
                        Send this secure link to your client via WhatsApp or Email. Your client can open the link on their mobile or PC, log into their Facebook, Instagram, or LinkedIn, and authorize access directly. <strong>You will never need to ask them for their passwords!</strong>
                    </p>

                    <label class="form-label small fw-semibold text-dark">Shareable Client Connect URL:</label>
                    <div class="input-group mb-3">
                        <input type="text" class="form-control form-control-sm bg-light" id="clientConnectUrlInput" value="{{ $clientConnectUrl }}" readonly>
                        <button class="btn btn-primary btn-sm d-flex align-items-center gap-1" type="button" onclick="navigator.clipboard.writeText(document.getElementById('clientConnectUrlInput').value); this.innerHTML='<i class=\'bi bi-check2\'></i> Copied!'; setTimeout(() => this.innerHTML='<i class=\'bi bi-clipboard\'></i> Copy', 2000);">
                            <i class="bi bi-clipboard"></i>
                            <span>Copy</span>
                        </button>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <a href="https://api.whatsapp.com/send?text={{ urlencode($waMessage) }}" target="_blank" class="btn btn-sm btn-success d-inline-flex align-items-center gap-2">
                            <i class="bi bi-whatsapp"></i>
                            <span>Share on WhatsApp</span>
                        </a>
                        <a href="mailto:?subject={{ urlencode('Connect your social media accounts for ' . ($currWs?->name ?? 'our agency')) }}&body={{ urlencode($waMessage) }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2">
                            <i class="bi bi-envelope"></i>
                            <span>Share via Email</span>
                        </a>
                        <a href="{{ $clientConnectUrl }}" target="_blank" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-2">
                            <i class="bi bi-box-arrow-up-right"></i>
                            <span>Preview Client Page</span>
                        </a>
                    </div>

                    <div class="border-top pt-3">
                        <h6 class="fw-bold text-dark small mb-1">
                            <i class="bi bi-people-fill text-primary me-1"></i>Want client to also log into SocialHubPost dashboard?
                        </h6>
                        <p class="text-muted small mb-2">
                            If you want your client to log into SocialHubPost to review the content calendar and approve posts, invite them as a team member with the <strong>Client Viewer</strong> role.
                        </p>
                        <a href="{{ route('team.index') }}" class="btn btn-sm btn-light border text-primary fw-semibold">
                            <i class="bi bi-arrow-right-circle me-1"></i>Go to Team Page to Invite Client
                        </a>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Assisted Facebook Group / Personal Profile Modal -->
    @if ($showAssistedModal)
        <div class="modal fade show d-block" tabindex="-1" style="background-color: rgba(15, 23, 42, 0.58); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-3">
                    <div class="modal-header border-bottom py-3">
                        <div>
                            <h5 class="modal-title fs-6 fw-bold mb-0">
                                <i class="bi bi-facebook text-primary me-1"></i> Connect Facebook Group or Personal Profile
                            </h5>
                            <span class="text-muted small">Safe 1-Click Assisted Publishing (Buffer / Publer workflow)</span>
                        </div>
                        <button type="button" class="btn-close" wire:click="$set('showAssistedModal', false)"></button>
                    </div>
                    <form wire:submit="saveAssistedChannel">
                        <div class="modal-body p-4">
                            <div class="alert alert-info border-0 small py-2 mb-3">
                                <i class="bi bi-shield-check me-1"></i>
                                Meta blocked direct third-party auto-posting to Groups &amp; Personal Profiles, so SocialHubPost prepares your scheduled post and gives you a <strong>1-Click Copy &amp; Open Facebook</strong> button with zero ban risk.
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Destination Type</label>
                                <div class="d-flex gap-2">
                                    <button type="button" wire:click="$set('assistedSubtype', 'group')" class="btn btn-sm flex-grow-1 {{ $assistedSubtype === 'group' ? 'btn-primary' : 'btn-light border' }}">
                                        <i class="bi bi-people-fill me-1"></i> Facebook Group
                                    </button>
                                    <button type="button" wire:click="$set('assistedSubtype', 'profile')" class="btn btn-sm flex-grow-1 {{ $assistedSubtype === 'profile' ? 'btn-primary' : 'btn-light border' }}">
                                        <i class="bi bi-person-circle me-1"></i> Personal Profile
                                    </button>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">{{ $assistedSubtype === 'group' ? 'Group Name' : 'Profile Name' }}</label>
                                <input type="text" class="form-control @error('assistedName') is-invalid @enderror" wire:model="assistedName" placeholder="{{ $assistedSubtype === 'group' ? 'e.g. Freelancers India Community' : 'e.g. Alex Carter (Personal)' }}" required>
                                @error('assistedName') <div class="invalid-feedback small">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Facebook {{ $assistedSubtype === 'group' ? 'Group' : 'Profile' }} URL</label>
                                <input type="url" class="form-control @error('assistedUrl') is-invalid @enderror" wire:model="assistedUrl" placeholder="{{ $assistedSubtype === 'group' ? 'https://www.facebook.com/groups/yourgroup' : 'https://www.facebook.com/your.username' }}" required>
                                @error('assistedUrl') <div class="invalid-feedback small">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-0">
                                <label class="form-label small fw-semibold">Assign Client (Optional)</label>
                                <select class="form-select form-select-sm" wire:model="assistedClientId">
                                    <option value="">Workspace General</option>
                                    @foreach ($clients as $client)
                                        <option value="{{ $client->id }}">{{ $client->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer bg-light py-2">
                            <button type="button" class="btn btn-sm btn-secondary" wire:click="$set('showAssistedModal', false)">Cancel</button>
                            <button type="submit" class="btn btn-sm btn-primary fw-semibold">Save Destination</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
