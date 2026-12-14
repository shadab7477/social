<div>
    <!-- ========================================== -->
    <!-- GREETING & QUICK ACTION HEADER             -->
    <!-- ========================================== -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div>
            <h1 class="h4 fw-bold text-dark mb-1" style="letter-spacing: -0.02em;">
                Welcome back, {{ strtok(auth()->user()->name, ' ') }}! <span aria-hidden="true">👋</span>
            </h1>
            <p class="text-muted small mb-0">
                <span class="fw-semibold text-dark">Platform Master Control Panel</span> — Monitor agencies, channels, and multi-platform publishing health.
            </p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="btn btn-finora-white btn-sm px-3 py-2 d-inline-flex align-items-center gap-2 pe-none">
                <i class="bi bi-calendar3 text-success"></i>
                <span class="tabular-nums">{{ now()->format('D, d M Y') }}</span>
            </span>

            <button type="button" wire:click="exportPlatformCsv" class="btn btn-finora-lime btn-sm px-3 py-2 d-inline-flex align-items-center gap-2 shadow-sm">
                <i class="bi bi-download"></i>
                <span>Export CSV</span>
            </button>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- NAVIGATION TAB PILL STRIP                  -->
    <!-- ========================================== -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div class="finora-tab-strip" role="tablist" aria-label="Super Admin sections">
            <button type="button" wire:click="setTab('overview')" class="finora-tab-btn {{ $activeTab === 'overview' ? 'active' : '' }}" role="tab" aria-selected="{{ $activeTab === 'overview' ? 'true' : 'false' }}">
                <i class="bi bi-grid-1x2-fill"></i> Overview
            </button>
            <button type="button" wire:click="setTab('users')" class="finora-tab-btn {{ $activeTab === 'users' ? 'active' : '' }}" role="tab" aria-selected="{{ $activeTab === 'users' ? 'true' : 'false' }}">
                <i class="bi bi-people-fill"></i> Users
                <span class="pill-badge pill-neutral tabular-nums">{{ $metrics['totalUsers'] }}</span>
            </button>
            <button type="button" wire:click="setTab('workspaces')" class="finora-tab-btn {{ $activeTab === 'workspaces' ? 'active' : '' }}" role="tab" aria-selected="{{ $activeTab === 'workspaces' ? 'true' : 'false' }}">
                <i class="bi bi-buildings-fill"></i> Workspaces
                <span class="pill-badge pill-neutral tabular-nums">{{ $metrics['totalWorkspaces'] }}</span>
            </button>
            <button type="button" wire:click="setTab('social_profiles')" class="finora-tab-btn {{ $activeTab === 'social_profiles' ? 'active' : '' }}" role="tab" aria-selected="{{ $activeTab === 'social_profiles' ? 'true' : 'false' }}">
                <i class="bi bi-share-fill"></i> Channels
                <span class="pill-badge pill-neutral tabular-nums">{{ $metrics['totalSocialProfiles'] }}</span>
            </button>
            <button type="button" wire:click="setTab('posts')" class="finora-tab-btn {{ $activeTab === 'posts' ? 'active' : '' }}" role="tab" aria-selected="{{ $activeTab === 'posts' ? 'true' : 'false' }}">
                <i class="bi bi-send-check-fill"></i> Queue
                @if ($metrics['failedPosts'] > 0)
                    <span class="pill-badge pill-danger tabular-nums">{{ $metrics['failedPosts'] }} failed</span>
                @endif
            </button>
            <button type="button" wire:click="setTab('diagnostics')" class="finora-tab-btn {{ $activeTab === 'diagnostics' ? 'active' : '' }}" role="tab" aria-selected="{{ $activeTab === 'diagnostics' ? 'true' : 'false' }}">
                <i class="bi bi-cpu-fill"></i> Diagnostics
            </button>
        </div>

        @if (trim($globalSearch) !== '')
            <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-white border small">
                <i class="bi bi-funnel text-success"></i>
                <span class="text-muted">Filtering:</span>
                <span class="fw-semibold text-dark">"{{ $globalSearch }}"</span>
                <button type="button" wire:click="applyGlobalSearch('')" class="btn-close" style="font-size: 0.65rem;" aria-label="Clear global search"></button>
            </div>
        @endif
    </div>

    <!-- ========================================== -->
    <!-- FEEDBACK NOTIFICATION BANNER               -->
    <!-- ========================================== -->
    @if ($feedbackMessage)
        @php
            $alertClass = match($feedbackType) {
                'danger' => 'alert-danger',
                'warning' => 'alert-warning',
                'info' => 'alert-info',
                default => 'alert-success',
            };
            $alertIcon = match($feedbackType) {
                'danger' => 'bi-exclamation-triangle-fill',
                'warning' => 'bi-exclamation-circle-fill',
                'info' => 'bi-info-circle-fill',
                default => 'bi-check-circle-fill',
            };
        @endphp
        <div class="alert {{ $alertClass }} alert-dismissible fade show rounded-4 border shadow-sm d-flex align-items-center justify-content-between mb-4 py-3 px-4" role="alert">
            <div class="d-flex align-items-center gap-2">
                <i class="bi {{ $alertIcon }} fs-5"></i>
                <span class="fw-semibold small">{{ $feedbackMessage }}</span>
            </div>
            <button type="button" class="btn-close" wire:click="$set('feedbackMessage', null)" aria-label="Dismiss message"></button>
        </div>
    @endif

    <!-- ========================================== -->
    <!-- TAB 1: MASTER BENTO OVERVIEW (FINORA STYLE) -->
    <!-- ========================================== -->
    @if ($activeTab === 'overview')
        <!-- Row 1: 4 Bento KPI Cards -->
        <div class="row g-3 mb-4">
            <!-- Hero Mint Card -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="finora-kpi-hero">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="finora-icon-badge hero"><i class="bi bi-buildings-fill"></i></span>
                                <span class="fw-bold text-dark small">Agency Workspaces</span>
                            </div>
                            <span class="badge bg-white text-dark border rounded-pill px-2 py-1 small tabular-nums">
                                {{ $metrics['totalActiveWorkspaces'] }}/{{ $metrics['totalWorkspaces'] }} Active
                            </span>
                        </div>
                        <div class="fs-2 fw-bold text-dark tabular-nums lh-1 mb-2">{{ number_format($metrics['totalWorkspaces']) }}</div>
                        <div class="d-flex align-items-center gap-2 small mb-3">
                            <span class="pill-badge pill-success tabular-nums">
                                <i class="bi bi-arrow-up-right"></i> {{ $metrics['totalActiveWorkspaces'] }} live tenants
                            </span>
                            <span class="text-muted" style="font-size: 0.74rem;">multi-tenant hub</span>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" wire:click="openCreateUserModal" class="btn btn-finora-lime btn-sm px-3 py-1 flex-grow-1" style="font-size: 0.78rem;">
                            + New User
                        </button>
                        <button type="button" wire:click="setTab('workspaces')" class="btn btn-finora-white btn-sm px-3 py-1 flex-grow-1" style="font-size: 0.78rem;">
                            Manage
                        </button>
                    </div>
                </div>
            </div>

            <!-- Card 2: Users -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="finora-kpi-card">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="finora-icon-badge"><i class="bi bi-people-fill"></i></span>
                            <span class="fw-bold text-dark small">Platform Users</span>
                        </div>
                        <button type="button" wire:click="setTab('users')" class="finora-corner-btn" title="Open Users Directory" aria-label="Open Users Directory">
                            <i class="bi bi-arrow-up-right"></i>
                        </button>
                    </div>
                    <div class="fs-2 fw-bold text-dark tabular-nums lh-1 mb-2">{{ number_format($metrics['totalUsers']) }}</div>
                    <div class="d-flex align-items-center justify-content-between gap-2 small">
                        <span class="pill-badge pill-success tabular-nums">+{{ $metrics['newUsersThisMonth'] }} this month</span>
                        <span class="text-muted tabular-nums" style="font-size: 0.74rem;">{{ $metrics['totalSuperAdmins'] }} super admins</span>
                    </div>
                </div>
            </div>

            <!-- Card 3: Social Channels -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="finora-kpi-card">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="finora-icon-badge"><i class="bi bi-share-fill"></i></span>
                            <span class="fw-bold text-dark small">Connected Channels</span>
                        </div>
                        <button type="button" wire:click="setTab('social_profiles')" class="finora-corner-btn" title="Open Connected Channels" aria-label="Open Connected Channels">
                            <i class="bi bi-arrow-up-right"></i>
                        </button>
                    </div>
                    <div class="fs-2 fw-bold text-dark tabular-nums lh-1 mb-2">{{ number_format($metrics['totalSocialProfiles']) }}</div>
                    <div class="d-flex align-items-center justify-content-between gap-2 small">
                        <span class="pill-badge pill-info tabular-nums">{{ $metrics['totalSocialConnections'] }} OAuth tokens</span>
                        <span class="text-muted tabular-nums" style="font-size: 0.74rem;">{{ $metrics['totalMedia'] }} media files</span>
                    </div>
                </div>
            </div>

            <!-- Card 4: Posts & Delivery -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="finora-kpi-card">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="finora-icon-badge"><i class="bi bi-send-check-fill"></i></span>
                            <span class="fw-bold text-dark small">Published Variants</span>
                        </div>
                        <button type="button" wire:click="setTab('posts')" class="finora-corner-btn" title="Open Publishing Queue" aria-label="Open Publishing Queue">
                            <i class="bi bi-arrow-up-right"></i>
                        </button>
                    </div>
                    <div class="fs-2 fw-bold text-dark tabular-nums lh-1 mb-2">{{ number_format($metrics['publishedPosts']) }}</div>
                    <div class="d-flex align-items-center justify-content-between gap-2 small">
                        <span class="pill-badge {{ $metrics['failedPosts'] > 0 ? 'pill-danger' : 'pill-success' }} tabular-nums">
                            {{ $metrics['failedPosts'] > 0 ? $metrics['failedPosts'] . ' failed' : '+' . $metrics['publishedThisWeek'] . ' last 7d' }}
                        </span>
                        <span class="text-muted tabular-nums" style="font-size: 0.74rem;">{{ $metrics['scheduledPosts'] }} scheduled</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 2: Platform Channels Card (4/12) + Publishing Overviews Emerald Chart (8/12) -->
        <div class="row g-3 mb-4">
            <div class="col-lg-4">
                <div class="finora-card p-3 p-md-4 h-100 d-flex flex-column">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="h6 fw-bold text-dark mb-0">Platform Channels</h2>
                        <button type="button" wire:click="setTab('social_profiles')" class="btn btn-finora-white btn-sm px-3 py-1" style="font-size: 0.76rem;">
                            View All
                        </button>
                    </div>

                    <div class="d-flex flex-column gap-2 flex-grow-1 justify-content-between">
                        @foreach ($platformBreakdown as $plat)
                            <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border" style="border-color: #edf2ef !important; background: #fafcfb;">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="finora-icon-badge" style="inline-size: 36px; block-size: 36px; border-radius: 50%; background: #eef6df;">
                                        <i class="bi {{ $plat['icon'] }}"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="fw-bold text-dark small text-truncate">{{ $plat['label'] }}</div>
                                        <div class="text-muted" style="font-size: 0.72rem;">
                                            {{ $plat['count'] }} {{ $plat['count'] === 1 ? 'profile' : 'profiles' }}
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                    <div class="text-end">
                                        <div class="fw-bold text-dark small tabular-nums">{{ $plat['count'] }}</div>
                                        <div class="fw-semibold" style="font-size: 0.68rem; color: {{ $plat['status'] === 'Active' ? '#15803d' : ($plat['status'] === 'Refresh Needed' ? '#b45309' : '#64748b') }};">
                                            {{ $plat['status'] }}
                                        </div>
                                    </div>
                                    <button type="button" wire:click="filterPlatform('{{ $plat['value'] }}')" class="finora-corner-btn" style="inline-size: 28px; block-size: 28px;" title="Filter {{ $plat['label'] }} channels" aria-label="Filter {{ $plat['label'] }} channels">
                                        <i class="bi bi-three-dots" style="font-size: 0.8rem;"></i>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="finora-card p-3 p-md-4 h-100 d-flex flex-column justify-content-between">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h2 class="h6 fw-bold text-dark mb-0">Publishing Overviews</h2>
                            <small class="text-muted">Live scheduled, published &amp; queued variant throughput</small>
                        </div>

                        <div class="d-flex align-items-center gap-2">
                            <span class="d-inline-flex align-items-center gap-1 small fw-semibold text-dark px-2 py-1 rounded-pill" style="background: #f1f6f3;">
                                <span style="display:inline-block;width:7px;height:14px;border-radius:4px;background:#047857;"></span>
                                {{ $metrics['totalPosts'] }} Master Posts
                            </span>

                            <select wire:model.live="chartRange" class="form-select form-select-sm w-auto rounded-pill border" style="font-size: 0.78rem; font-weight: 600;" aria-label="Overview chart timeframe">
                                <option value="7d">Last 7 Days</option>
                                <option value="30d">Last 30 Days</option>
                                <option value="6m">Last 6 Months</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <div class="finora-chart-stage" role="img" aria-label="Publishing volume bar chart">
                            @foreach ($activityChart as $bar)
                                <div class="finora-bar-col" tabindex="0">
                                    <div class="finora-bar-tooltip">
                                        <div class="fw-bold text-dark mb-1">{{ $bar['fullLabel'] }}</div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="text-success fw-semibold tabular-nums">Pub: {{ $bar['published'] }}</span>
                                            <span class="text-warning fw-semibold tabular-nums">Sched: {{ $bar['scheduled'] }}</span>
                                            <span class="text-danger fw-semibold tabular-nums">Fail: {{ $bar['failed'] }}</span>
                                        </div>
                                    </div>
                                    <div class="finora-bar-pill {{ $bar['total'] === 0 ? 'is-empty' : '' }}" style="block-size: {{ $bar['heightPct'] }}%;"></div>
                                </div>
                            @endforeach
                        </div>
                        <div class="d-flex justify-content-between gap-2 pt-2 px-1">
                            @foreach ($activityChart as $bar)
                                <div class="flex-fill text-center text-muted fw-semibold" style="font-size: 0.72rem;">
                                    {{ $bar['label'] }}
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 3: Bottom 2-Column Bento (Recent Workspaces + Queue & Channel Health) -->
        <div class="row g-3">
            <!-- Recent Workspaces -->
            <div class="col-lg-6">
                <div class="finora-card p-3 p-md-4 h-100">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="h6 fw-bold text-dark mb-0">Recent Workspaces</h2>
                        <button type="button" wire:click="setTab('workspaces')" class="btn btn-finora-white btn-sm px-3 py-1" style="font-size: 0.76rem;">
                            View All
                        </button>
                    </div>

                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Recent workspaces">
                        <table class="table finora-table align-middle mb-0 table-stack-mobile">
                            <thead>
                                <tr>
                                    <th>Workspace</th>
                                    <th>Plan / Usage</th>
                                    <th>Created</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recentWorkspaces as $ws)
                                    <tr>
                                        <td class="td-primary-stack" data-label="Workspace">
                                            <div class="d-flex align-items-center gap-2 min-w-0">
                                                <div class="rounded-3 d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 34px; height: 34px; background: #eef6df; color: #064e3b; font-size: 0.82rem;">
                                                    {{ strtoupper(substr($ws->name, 0, 1)) }}
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="fw-bold text-dark small text-truncate">{{ $ws->name }}</div>
                                                    <div class="text-muted text-truncate" style="font-size: 0.72rem;">{{ $ws->owner?->name ?? 'Unassigned' }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Plan">
                                            <div class="fw-bold text-dark small text-capitalize">{{ $ws->plan_type ?? 'starter' }}</div>
                                            <div class="text-muted tabular-nums" style="font-size: 0.71rem;">{{ $ws->social_profiles_count }}/{{ $ws->max_profiles ?? 10 }} ch · {{ $ws->members_count }} mbr</div>
                                        </td>
                                        <td data-label="Created">
                                            <span class="text-muted small">{{ $ws->created_at?->format('M d, Y') }}</span>
                                        </td>
                                        <td data-label="Status">
                                            @if ($ws->is_active)
                                                <span class="pill-badge pill-success">Active</span>
                                            @else
                                                <span class="pill-badge pill-danger">Suspended</span>
                                            @endif
                                        </td>
                                        <td class="text-end" data-label="Action">
                                            <button type="button" wire:click="switchIntoWorkspace({{ $ws->id }})" class="btn btn-finora-white btn-sm px-2 py-1" style="font-size: 0.74rem;">
                                                Enter <i class="bi bi-arrow-up-right"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted small">No workspaces matching your query.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Queue & Publishing Health -->
            <div class="col-lg-6">
                <div class="finora-card p-3 p-md-4 h-100">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="h6 fw-bold text-dark mb-0">Publishing Queue &amp; Alerts</h2>
                        <button type="button" wire:click="setTab('posts')" class="btn btn-finora-white btn-sm px-3 py-1" style="font-size: 0.76rem;">
                            View All
                        </button>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        @forelse ($queueHealthItems as $item)
                            @php
                                $pillClass = match($item->status) {
                                    \App\Enums\PostStatus::PUBLISHED => 'pill-success',
                                    \App\Enums\PostStatus::FAILED => 'pill-danger',
                                    \App\Enums\PostStatus::SCHEDULED, \App\Enums\PostStatus::QUEUED => 'pill-warning',
                                    default => 'pill-neutral',
                                };
                            @endphp
                            <div class="d-flex align-items-center justify-content-between gap-3 p-2 rounded-3 border" style="border-color: #edf2ef !important; background: #fafcfb;">
                                <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                                    <span class="finora-icon-badge" style="inline-size: 36px; block-size: 36px;">
                                        <i class="bi {{ $item->socialProfile?->platform?->icon() ?? 'bi-share' }}"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="fw-bold text-dark small text-truncate">{{ \Illuminate\Support\Str::limit($item->getEffectiveCaption() ?: 'Media Post', 42) }}</div>
                                        <div class="text-muted text-truncate" style="font-size: 0.72rem;">
                                            {{ $item->post?->workspace?->name ?? 'Workspace' }} · {{ $item->updated_at?->format('d M Y, h:i A') }}
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                    <span class="pill-badge {{ $pillClass }}">{{ $item->status->label() }}</span>
                                    @if ($item->status === \App\Enums\PostStatus::FAILED || $item->status === \App\Enums\PostStatus::SCHEDULED)
                                        <button type="button" wire:click="retryPublishVariant({{ $item->id }})" class="btn btn-finora-lime btn-sm px-2 py-1" style="font-size: 0.72rem;" title="Publish / Retry Now">
                                            <i class="bi bi-arrow-repeat"></i> Retry
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="text-center py-5 text-muted small">
                                <i class="bi bi-check2-circle fs-3 text-success d-block mb-2"></i>
                                Queue is clear — no pending or failed posts right now.
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- ========================================== -->
    <!-- TAB 2: USERS & SUPER ADMINS                -->
    <!-- ========================================== -->
    @if ($activeTab === 'users')
        <div class="finora-card overflow-hidden">
            <div class="p-3 p-md-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3" style="border-color: var(--finora-border) !important;">
                <div>
                    <h2 class="h6 fw-bold text-dark mb-0">Platform Users Directory</h2>
                    <small class="text-muted">Create accounts, reset passwords, promote Super Admins, or impersonate sessions.</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1 flex-lg-grow-0 justify-content-end" style="max-width: 480px;">
                    <div class="input-group input-group-sm flex-grow-1" style="min-width: 200px;">
                        <span class="input-group-text bg-white border text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control bg-white border text-dark" wire:model.live.debounce.300ms="userSearch" placeholder="Search user by name or email...">
                    </div>
                    <button type="button" wire:click="openCreateUserModal" class="btn btn-sm btn-finora-lime px-3 py-1 d-inline-flex align-items-center gap-1 text-nowrap">
                        <i class="bi bi-person-plus-fill"></i>
                        <span>Create User</span>
                    </button>
                </div>
            </div>

            <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Platform users directory">
                <table class="table finora-table table-hover align-middle mb-0 table-stack-mobile">
                    <thead>
                        <tr>
                            <th class="ps-4">User</th>
                            <th>Role</th>
                            <th>Owned Workspaces</th>
                            <th>Joined Date</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $u)
                            <tr>
                                <td class="ps-4 td-primary-stack" data-label="User">
                                    <div class="d-flex align-items-center gap-2 min-w-0">
                                        <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 36px; height: 36px; background: #eef6df; color: #064e3b;">
                                            {{ strtoupper(substr($u->name, 0, 1)) }}
                                        </div>
                                        <div class="min-w-0 flex-grow-1">
                                            <div class="fw-bold text-dark text-truncate">{{ $u->name }}</div>
                                            <small class="text-muted text-break">{{ $u->email }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Role">
                                    @if ($u->is_super_admin)
                                        <span class="pill-badge pill-success">
                                            <i class="bi bi-shield-fill-check"></i> Super Admin
                                        </span>
                                    @else
                                        <span class="pill-badge pill-neutral">Regular User</span>
                                    @endif
                                </td>
                                <td data-label="Workspaces">
                                    <span class="pill-badge pill-info tabular-nums">{{ $u->ownedWorkspaces->count() }} workspace(s)</span>
                                </td>
                                <td data-label="Joined">
                                    <small class="text-muted">{{ $u->created_at?->format('M d, Y') ?? 'N/A' }}</small>
                                </td>
                                <td class="text-end pe-4" data-label="Actions">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <button type="button" wire:click="openPasswordModal({{ $u->id }})" class="btn btn-sm btn-finora-white px-2" title="Set / Reset Password">
                                            <i class="bi bi-key text-warning"></i> Password
                                        </button>
                                        <button type="button" wire:click="impersonateUser({{ $u->id }})" class="btn btn-sm btn-finora-white px-2" title="Impersonate User">
                                            <i class="bi bi-box-arrow-in-right text-success"></i> Log In As
                                        </button>
                                        <button type="button" wire:click="toggleSuperAdmin({{ $u->id }})" class="btn btn-sm {{ $u->is_super_admin ? 'btn-outline-danger rounded-pill' : 'btn-outline-success rounded-pill' }}" title="Toggle Super Admin">
                                            <i class="bi bi-shield-shaded"></i>
                                            {{ $u->is_super_admin ? 'Demote' : 'Make Admin' }}
                                        </button>
                                        @if ($u->id !== auth()->id())
                                            <button type="button" wire:click="deleteUser({{ $u->id }})" wire:confirm="Are you sure you want to delete this user?" class="btn btn-sm btn-outline-danger rounded-pill" title="Delete User" aria-label="Delete user">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">No users found matching your search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="p-3 border-top bg-white" style="border-color: var(--finora-border) !important;">
                    {{ $users->links() }}
                </div>
            @endif
        </div>
    @endif

    <!-- ========================================== -->
    <!-- TAB 3: WORKSPACES & TENANTS                -->
    <!-- ========================================== -->
    @if ($activeTab === 'workspaces')
        <div class="finora-card overflow-hidden">
            <div class="p-3 p-md-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3" style="border-color: var(--finora-border) !important;">
                <div>
                    <h2 class="h6 fw-bold text-dark mb-0">Agency Workspaces Directory</h2>
                    <small class="text-muted">Manage tenant subscription tiers, profile quotas, active status, and workspace members.</small>
                </div>
                <div class="flex-grow-1 flex-lg-grow-0" style="max-width: 340px;">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white border text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control bg-white border text-dark" wire:model.live.debounce.300ms="workspaceSearch" placeholder="Search workspace by name or slug...">
                    </div>
                </div>
            </div>

            <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Agency workspaces directory">
                <table class="table finora-table table-hover align-middle mb-0 table-stack-mobile">
                    <thead>
                        <tr>
                            <th class="ps-4">Workspace</th>
                            <th>Owner</th>
                            <th>Plan Type</th>
                            <th>Profiles Quota</th>
                            <th>Status</th>
                            <th>Team</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($workspaces as $ws)
                            <tr>
                                <td class="ps-4 td-primary-stack" data-label="Workspace">
                                    <div class="fw-bold text-dark">{{ $ws->name }}</div>
                                    <small class="text-muted mono">{{ $ws->slug }}</small>
                                </td>
                                <td data-label="Owner">
                                    <div class="small fw-semibold text-dark">{{ $ws->owner?->name ?? 'None' }}</div>
                                    <small class="text-muted text-break">{{ $ws->owner?->email ?? '' }}</small>
                                </td>
                                <td data-label="Plan">
                                    <span class="pill-badge pill-info text-uppercase">{{ $ws->plan_type ?? 'starter' }}</span>
                                </td>
                                <td data-label="Profiles Limit">
                                    <span class="small fw-semibold text-dark tabular-nums">{{ $ws->socialProfiles->count() }} / {{ $ws->max_profiles ?? 10 }}</span>
                                </td>
                                <td data-label="Status">
                                    @if ($ws->is_active)
                                        <span class="pill-badge pill-success">Active</span>
                                    @else
                                        <span class="pill-badge pill-danger">Suspended</span>
                                    @endif
                                </td>
                                <td data-label="Team">
                                    <button type="button" wire:click="openTeamModal({{ $ws->id }})" class="btn btn-finora-white btn-sm px-2 py-1" style="font-size: 0.74rem;">
                                        <i class="bi bi-people me-1 text-success"></i> {{ $ws->members->count() }} Members
                                    </button>
                                </td>
                                <td class="text-end pe-4" data-label="Actions">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <button type="button" wire:click="switchIntoWorkspace({{ $ws->id }})" class="btn btn-sm btn-finora-emerald px-2" title="Enter Workspace">
                                            <i class="bi bi-box-arrow-in-up-right"></i> Enter
                                        </button>
                                        <button type="button" wire:click="openEditWorkspaceModal({{ $ws->id }})" class="btn btn-sm btn-finora-white px-2" title="Edit Plan & Limits">
                                            <i class="bi bi-pencil-square text-success"></i> Plan
                                        </button>
                                        <button type="button" wire:click="toggleWorkspaceStatus({{ $ws->id }})" class="btn btn-sm {{ $ws->is_active ? 'btn-outline-danger rounded-pill' : 'btn-outline-success rounded-pill' }}" title="Toggle Workspace Status" aria-label="Toggle workspace status">
                                            <i class="bi {{ $ws->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">No workspaces found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($workspaces->hasPages())
                <div class="p-3 border-top bg-white" style="border-color: var(--finora-border) !important;">
                    {{ $workspaces->links() }}
                </div>
            @endif
        </div>
    @endif

    <!-- ========================================== -->
    <!-- TAB 4: SOCIAL CHANNELS & PROFILES          -->
    <!-- ========================================== -->
    @if ($activeTab === 'social_profiles')
        <div class="finora-card overflow-hidden">
            <div class="p-3 p-md-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3" style="border-color: var(--finora-border) !important;">
                <div>
                    <h2 class="h6 fw-bold text-dark mb-0">Connected Social Channels &amp; APIs</h2>
                    <small class="text-muted">Monitor OAuth token expiry, toggle publishing access, or force live token refresh &amp; analytics sync.</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1 flex-lg-grow-0 justify-content-end" style="max-width: 480px;">
                    <select wire:model.live="platformFilter" class="form-select form-select-sm bg-white border text-dark w-auto" aria-label="Filter by social platform">
                        <option value="">All Platforms</option>
                        @foreach ($activePlatforms as $plat)
                            <option value="{{ $plat->value }}">{{ $plat->label() }}</option>
                        @endforeach
                    </select>
                    <div class="input-group input-group-sm flex-grow-1" style="min-width: 170px;">
                        <span class="input-group-text bg-white border text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control bg-white border text-dark" wire:model.live.debounce.300ms="profileSearch" placeholder="Search profile...">
                    </div>
                </div>
            </div>

            <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Connected social channels">
                <table class="table finora-table table-hover align-middle mb-0 table-stack-mobile">
                    <thead>
                        <tr>
                            <th class="ps-4">Profile / Channel</th>
                            <th>Platform</th>
                            <th>Workspace</th>
                            <th>Token Health</th>
                            <th>Publishing</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($profiles as $prof)
                            <tr>
                                <td class="ps-4 td-primary-stack" data-label="Channel">
                                    <div class="fw-bold text-dark">{{ $prof->name }}</div>
                                    <small class="text-muted mono">ID: {{ $prof->profile_id }}</small>
                                </td>
                                <td data-label="Platform">
                                    <span class="pill-badge pill-neutral">
                                        <i class="bi {{ $prof->platform->icon() }} text-success"></i> {{ $prof->platform->label() }}
                                    </span>
                                </td>
                                <td data-label="Workspace">
                                    <span class="small text-muted">{{ $prof->workspace?->name ?? 'None' }}</span>
                                </td>
                                <td data-label="Token">
                                    @php
                                        $conn = $prof->connection;
                                        $isExp = $conn ? $conn->isExpired() : true;
                                    @endphp
                                    @if ($conn)
                                        @if (!$isExp)
                                            <span class="pill-badge pill-success">Valid</span>
                                            <small class="d-block text-muted mt-1" style="font-size: 0.7rem;">{{ $conn->token_expires_at?->diffForHumans() ?? 'Perpetual' }}</small>
                                        @else
                                            <span class="pill-badge pill-warning">Refresh Needed</span>
                                            <small class="d-block text-muted mt-1" style="font-size: 0.7rem;">Token Expired</small>
                                        @endif
                                    @else
                                        <span class="pill-badge pill-danger">No Connection</span>
                                    @endif
                                </td>
                                <td data-label="Publishing">
                                    <button type="button" wire:click="toggleProfilePublishing({{ $prof->id }})" class="btn btn-sm rounded-pill {{ $prof->publishing_enabled ? 'btn-finora-lime' : 'btn-finora-white' }}" style="font-size: 0.74rem;">
                                        {{ $prof->publishing_enabled ? 'Enabled' : 'Paused' }}
                                    </button>
                                </td>
                                <td class="text-end pe-4" data-label="Actions">
                                    <div class="d-inline-flex gap-1">
                                        @if ($prof->connection)
                                            <button type="button" wire:click="forceRefreshToken({{ $prof->connection->id }})" class="btn btn-sm btn-finora-white px-2" title="Force Refresh OAuth Token">
                                                <i class="bi bi-arrow-clockwise text-warning"></i> Token
                                            </button>
                                        @endif
                                        <button type="button" wire:click="syncProfileAnalytics({{ $prof->id }})" class="btn btn-sm btn-finora-white px-2" title="Sync Metrics Now">
                                            <i class="bi bi-graph-up text-success"></i> Sync
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">No social profiles connected yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($profiles->hasPages())
                <div class="p-3 border-top bg-white" style="border-color: var(--finora-border) !important;">
                    {{ $profiles->links() }}
                </div>
            @endif
        </div>
    @endif

    <!-- ========================================== -->
    <!-- TAB 5: POSTS & PUBLISHING QUEUE MODERATION -->
    <!-- ========================================== -->
    @if ($activeTab === 'posts')
        <div class="finora-card overflow-hidden">
            <div class="p-3 p-md-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3" style="border-color: var(--finora-border) !important;">
                <div>
                    <h2 class="h6 fw-bold text-dark mb-0">Platform Content &amp; Publishing Queue</h2>
                    <small class="text-muted">Inspect scheduled, queued, published, and failed posts across all agency workspaces.</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1 flex-lg-grow-0 justify-content-end" style="max-width: 480px;">
                    <select wire:model.live="postStatusFilter" class="form-select form-select-sm bg-white border text-dark w-auto" aria-label="Filter by post status">
                        <option value="">All Statuses</option>
                        <option value="published">Published</option>
                        <option value="scheduled">Scheduled</option>
                        <option value="queued">Queued</option>
                        <option value="failed">Failed</option>
                    </select>
                    <div class="input-group input-group-sm flex-grow-1" style="min-width: 170px;">
                        <span class="input-group-text bg-white border text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control bg-white border text-dark" wire:model.live.debounce.300ms="postSearch" placeholder="Search caption or post ID...">
                    </div>
                </div>
            </div>

            <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Platform publishing queue">
                <table class="table finora-table table-hover align-middle mb-0 table-stack-mobile">
                    <thead>
                        <tr>
                            <th class="ps-4" style="width: 320px;">Content / Caption</th>
                            <th>Platform &amp; Channel</th>
                            <th>Workspace</th>
                            <th>Status</th>
                            <th>Timestamp</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($allPosts as $variant)
                            @php
                                $statusPill = match($variant->status) {
                                    \App\Enums\PostStatus::PUBLISHED => 'pill-success',
                                    \App\Enums\PostStatus::FAILED => 'pill-danger',
                                    \App\Enums\PostStatus::SCHEDULED, \App\Enums\PostStatus::QUEUED => 'pill-warning',
                                    default => 'pill-neutral',
                                };
                            @endphp
                            <tr>
                                <td class="ps-4 td-primary-stack" data-label="Content">
                                    <div class="d-flex align-items-center gap-2 min-w-0">
                                        @if ($variant->mediaAssets->isNotEmpty())
                                            <img src="{{ $variant->mediaAssets->first()->public_url }}" class="rounded object-fit-cover flex-shrink-0 border" style="width: 42px; height: 42px;" alt="">
                                        @endif
                                        <div class="min-w-0 flex-grow-1">
                                            <div class="text-dark small fw-semibold text-truncate">{{ $variant->getEffectiveCaption() ?: 'Media Post' }}</div>
                                            @if ($variant->external_post_id)
                                                <small class="text-muted mono" style="font-size: 0.7rem;">Ext ID: {{ $variant->external_post_id }}</small>
                                            @endif
                                            @if ($variant->error_message)
                                                <small class="text-danger d-block text-truncate" style="font-size: 0.7rem;" title="{{ $variant->error_message }}">{{ $variant->error_message }}</small>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Channel">
                                    <span class="pill-badge pill-neutral">
                                        <i class="bi {{ $variant->socialProfile?->platform?->icon() ?? 'bi-share' }} text-success"></i>
                                        {{ $variant->socialProfile?->name ?? 'Unknown' }}
                                    </span>
                                </td>
                                <td data-label="Workspace">
                                    <small class="text-muted">{{ $variant->post?->workspace?->name ?? 'Workspace' }}</small>
                                </td>
                                <td data-label="Status">
                                    <span class="pill-badge {{ $statusPill }}">{{ $variant->status->label() }}</span>
                                </td>
                                <td data-label="Time">
                                    <small class="text-muted">
                                        {{ $variant->published_at?->format('M d, Y h:i A') ?? ($variant->scheduled_at?->format('M d, Y h:i A') ?? 'N/A') }}
                                    </small>
                                </td>
                                <td class="text-end pe-4" data-label="Actions">
                                    <div class="d-inline-flex gap-1">
                                        @if ($variant->status === \App\Enums\PostStatus::FAILED || $variant->status === \App\Enums\PostStatus::SCHEDULED)
                                            <button type="button" wire:click="retryPublishVariant({{ $variant->id }})" class="btn btn-sm btn-finora-lime px-2 py-1" style="font-size: 0.74rem;">
                                                <i class="bi bi-arrow-repeat"></i> Publish Now
                                            </button>
                                        @endif
                                        @if ($variant->external_post_url)
                                            <a href="{{ $variant->external_post_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-finora-white px-2 py-1" aria-label="View live post">
                                                <i class="bi bi-box-arrow-up-right"></i>
                                            </a>
                                        @endif
                                        <button type="button" wire:click="deletePostVariant({{ $variant->id }})" wire:confirm="Remove this variant from queue?" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-1" title="Delete variant" aria-label="Delete variant">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">No posts found in platform queue.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($allPosts->hasPages())
                <div class="p-3 border-top bg-white" style="border-color: var(--finora-border) !important;">
                    {{ $allPosts->links() }}
                </div>
            @endif
        </div>
    @endif

    <!-- ========================================== -->
    <!-- TAB 6: DIAGNOSTICS & LOGS                  -->
    <!-- ========================================== -->
    @if ($activeTab === 'diagnostics')
        <div class="row g-3">
            <div class="col-lg-5">
                <div class="finora-card p-4 h-100">
                    <h2 class="h6 fw-bold text-dark mb-1"><i class="bi bi-tools text-success me-2"></i>System Maintenance Tools</h2>
                    <p class="small text-muted mb-4">Run background worker routines, reset compiled caches, and trigger global analytics sync.</p>

                    <div class="d-grid gap-3">
                        <button type="button" wire:click="runCron" class="btn btn-finora-white text-start p-3 rounded-4 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="fw-bold text-dark">Trigger Due Posts Job &amp; Scheduler</div>
                                <small class="text-muted">Executes DispatchDuePostsJob and schedule:run synchronously.</small>
                            </div>
                            <span class="finora-icon-badge"><i class="bi bi-play-fill"></i></span>
                        </button>

                        <button type="button" wire:click="flushCache" class="btn btn-finora-white text-start p-3 rounded-4 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="fw-bold text-dark">Flush All Application Caches</div>
                                <small class="text-muted">Clears application cache, compiled Blade views, and config cache.</small>
                            </div>
                            <span class="finora-icon-badge"><i class="bi bi-lightning-charge-fill"></i></span>
                        </button>

                        <button type="button" wire:click="syncAllAnalyticsGlobal" class="btn btn-finora-emerald text-start p-3 rounded-4 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="fw-bold text-white">Ingest All Active Social Analytics</div>
                                <small class="text-white-50">Polls connected social APIs for latest impressions &amp; engagement metrics.</small>
                            </div>
                            <span class="finora-icon-badge" style="background: rgba(255,255,255,0.16); color: #d9f94b;"><i class="bi bi-cloud-arrow-down-fill"></i></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="finora-card p-4 h-100">
                    <h2 class="h6 fw-bold text-dark mb-1"><i class="bi bi-journal-text text-success me-2"></i>Recent Analytics Synchronization Logs</h2>
                    <p class="small text-muted mb-3">Live feed of provider API ingestion attempts and record counts.</p>

                    <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Analytics synchronization logs">
                        <table class="table finora-table table-sm table-hover align-middle mb-0 table-stack-mobile">
                            <thead>
                                <tr>
                                    <th>Channel</th>
                                    <th>Status</th>
                                    <th>Records Ingested</th>
                                    <th>Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recentSyncLogs as $log)
                                    <tr>
                                        <td class="td-primary-stack" data-label="Channel">
                                            <span class="small fw-semibold text-dark">{{ $log->socialProfile?->name ?? 'Profile #' . $log->social_profile_id }}</span>
                                        </td>
                                        <td data-label="Status">
                                            @if ($log->status === 'success')
                                                <span class="pill-badge pill-success">Success</span>
                                            @else
                                                <span class="pill-badge pill-danger" title="{{ $log->error_message }}">Failed</span>
                                            @endif
                                        </td>
                                        <td class="mono small text-dark tabular-nums" data-label="Records">{{ $log->records_ingested }} records</td>
                                        <td class="small text-muted" data-label="Timestamp">{{ $log->synced_at?->diffForHumans() ?? 'Just now' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center py-4 text-muted small">No recent sync logs recorded yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- ========================================== -->
    <!-- MODAL 1: CREATE USER                       -->
    <!-- ========================================== -->
    @if ($showCreateUserModal)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="createUserModalTitle" style="background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content finora-card border-0 shadow-lg">
                    <div class="modal-header border-bottom py-3" style="border-color: var(--finora-border) !important;">
                        <h6 class="modal-title fw-bold text-dark" id="createUserModalTitle">
                            <i class="bi bi-person-plus text-success me-2"></i>Create New Platform User
                        </h6>
                        <button type="button" class="btn-close" wire:click="$set('showCreateUserModal', false)" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Full Name <span class="text-danger">*</span></label>
                            <input type="text" wire:model="newUserName" class="form-control bg-white border text-dark" placeholder="e.g. Rahul Sharma">
                            @error('newUserName') <span class="text-danger small">{{ $message }}</span> @enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Email Address <span class="text-danger">*</span></label>
                            <input type="email" wire:model="newUserEmail" class="form-control bg-white border text-dark" placeholder="rahul@example.com">
                            @error('newUserEmail') <span class="text-danger small">{{ $message }}</span> @enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Initial Password <span class="text-muted fw-normal">(Optional — leave blank for Email OTP only)</span></label>
                            <input type="text" wire:model="newUserPassword" class="form-control bg-white border text-dark mono" placeholder="Minimum 6 characters">
                            @error('newUserPassword') <span class="text-danger small">{{ $message }}</span> @enderror
                        </div>
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" wire:model="newUserIsAdmin" id="adminSwitch">
                            <label class="form-check-label small fw-semibold text-dark" for="adminSwitch">Grant Platform Super Administrator Privileges</label>
                        </div>
                    </div>
                    <div class="modal-footer border-top py-3" style="border-color: var(--finora-border) !important;">
                        <button type="button" class="btn btn-sm btn-finora-white px-3" wire:click="$set('showCreateUserModal', false)">Cancel</button>
                        <button type="button" class="btn btn-sm btn-finora-emerald px-4" wire:click="createUser">Create &amp; Provision Workspace</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- ========================================== -->
    <!-- MODAL 2: RESET PASSWORD                    -->
    <!-- ========================================== -->
    @if ($showPasswordModal)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="resetPasswordModalTitle" style="background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content finora-card border-0 shadow-lg">
                    <div class="modal-header border-bottom py-3" style="border-color: var(--finora-border) !important;">
                        <h6 class="modal-title fw-bold text-dark" id="resetPasswordModalTitle">
                            <i class="bi bi-key-fill text-warning me-2"></i>Reset Password for {{ $passwordUserName }}
                        </h6>
                        <button type="button" class="btn-close" wire:click="$set('showPasswordModal', false)" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <label class="form-label small fw-semibold text-dark">Enter New Password</label>
                        <input type="text" wire:model="newPassword" class="form-control bg-white border text-dark mono">
                        @error('newPassword') <span class="text-danger small d-block mt-1">{{ $message }}</span> @enderror
                        <small class="text-muted d-block mt-2">Share this temporary password securely with the user.</small>
                    </div>
                    <div class="modal-footer border-top py-3" style="border-color: var(--finora-border) !important;">
                        <button type="button" class="btn btn-sm btn-finora-white px-3" wire:click="$set('showPasswordModal', false)">Cancel</button>
                        <button type="button" class="btn btn-sm btn-finora-lime px-4" wire:click="resetPassword">Save New Password</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- ========================================== -->
    <!-- MODAL 3: EDIT WORKSPACE PLAN & LIMITS      -->
    <!-- ========================================== -->
    @if ($showWorkspaceModal)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="editWorkspaceModalTitle" style="background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content finora-card border-0 shadow-lg">
                    <div class="modal-header border-bottom py-3" style="border-color: var(--finora-border) !important;">
                        <h6 class="modal-title fw-bold text-dark" id="editWorkspaceModalTitle">
                            <i class="bi bi-pencil-square text-success me-2"></i>Edit Workspace &amp; Quota
                        </h6>
                        <button type="button" class="btn-close" wire:click="$set('showWorkspaceModal', false)" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Workspace Name</label>
                            <input type="text" wire:model="editWorkspaceName" class="form-control bg-white border text-dark">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Subscription Plan Tier</label>
                            <select wire:model="editPlanType" class="form-select bg-white border text-dark">
                                <option value="starter">Starter Plan (Basic)</option>
                                <option value="professional">Professional Plan</option>
                                <option value="agency">Agency Scale Plan</option>
                                <option value="enterprise">Enterprise Tier</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Maximum Connected Profiles Limit</label>
                            <input type="number" wire:model="editMaxProfiles" class="form-control bg-white border text-dark" min="1" max="1000">
                        </div>
                    </div>
                    <div class="modal-footer border-top py-3" style="border-color: var(--finora-border) !important;">
                        <button type="button" class="btn btn-sm btn-finora-white px-3" wire:click="$set('showWorkspaceModal', false)">Cancel</button>
                        <button type="button" class="btn btn-sm btn-finora-emerald px-4" wire:click="saveWorkspacePlan">Save Changes</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- ========================================== -->
    <!-- MODAL 4: WORKSPACE TEAM MEMBERS MODAL      -->
    <!-- ========================================== -->
    @if ($showTeamModal && $selectedWorkspace)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="teamModalTitle" style="background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <div class="modal-content finora-card border-0 shadow-lg">
                    <div class="modal-header border-bottom py-3" style="border-color: var(--finora-border) !important;">
                        <h6 class="modal-title fw-bold text-dark" id="teamModalTitle">
                            <i class="bi bi-people-fill text-success me-2"></i>Team Members in "{{ $selectedWorkspace->name }}"
                        </h6>
                        <button type="button" class="btn-close" wire:click="closeTeamModal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-3 p-sm-4">
                        <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Workspace team members">
                            <table class="table finora-table table-hover align-middle mb-0 table-stack-mobile">
                                <thead>
                                    <tr>
                                        <th>Member Name</th>
                                        <th>Email</th>
                                        <th>Assigned Role</th>
                                        <th class="text-end">Change Role</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($selectedWorkspace->members as $mem)
                                        <tr>
                                            <td class="td-primary-stack" data-label="Member">
                                                <div class="fw-bold text-dark">{{ $mem->user?->name ?? 'User #' . $mem->user_id }}</div>
                                            </td>
                                            <td data-label="Email">
                                                <small class="text-muted text-break">{{ $mem->user?->email ?? 'N/A' }}</small>
                                            </td>
                                            <td data-label="Role">
                                                <span class="pill-badge pill-neutral">{{ ucfirst($mem->role->value) }}</span>
                                            </td>
                                            <td class="text-end" data-label="Change Role">
                                                <select class="form-select form-select-sm bg-white border text-dark d-inline-block w-auto"
                                                    wire:change="updateMemberRole({{ $mem->id }}, $event.target.value)">
                                                    @foreach (\App\Enums\WorkspaceRole::cases() as $roleOption)
                                                        <option value="{{ $roleOption->value }}" {{ $mem->role->value === $roleOption->value ? 'selected' : '' }}>{{ $roleOption->label() }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted">No members found.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer border-top py-3" style="border-color: var(--finora-border) !important;">
                        <button type="button" class="btn btn-sm btn-finora-white px-4" wire:click="closeTeamModal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
