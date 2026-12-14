<div class="analytics-recur-layout">
    <style>
        .recur-wrapper {
            display: flex;
            gap: 1rem;
            min-height: calc(100dvh - 110px);
        }

        /* Middle Sub-Sidebar (Social Profiles) */
        .recur-profiles-col {
            width: 256px;
            flex-shrink: 0;
            background: #ffffff;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 12px rgba(15, 23, 42, 0.03);
            padding: 0.9rem 0.8rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .recur-menu-item {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.5rem 0.65rem;
            border-radius: 10px;
            cursor: pointer;
            text-decoration: none;
            color: #334155;
            transition: all 0.15s ease;
            border: 1px solid transparent;
        }

        .recur-menu-item:hover {
            background: #f8fafc;
            color: #0f172a;
        }

        .recur-menu-item.active {
            background: #eef6d6;
            border-color: #dcebc2;
            color: #064e3b;
            font-weight: 700;
        }

        .recur-menu-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
        }

        .recur-profile-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.55rem 0.65rem;
            border-radius: 10px;
            border: 1px solid #f1f5f9;
            background: #ffffff;
            cursor: pointer;
            transition: all 0.15s ease;
            margin-bottom: 0.4rem;
        }

        .recur-profile-card:hover {
            background: #f8fafc;
            border-color: #e2e8f0;
        }

        .recur-profile-card.selected {
            border-color: #047857;
            background: #f9fcf5;
            box-shadow: 0 0 0 1px #047857, 0 4px 12px rgba(6, 78, 59, 0.08);
        }

        .profile-avatar-box {
            position: relative;
            width: 38px;
            height: 38px;
            flex-shrink: 0;
        }

        .profile-avatar-img {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            object-fit: cover;
            background: #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: #475569;
            font-size: 0.9rem;
        }

        .profile-platform-badge {
            position: absolute;
            bottom: -3px;
            right: -3px;
            width: 17px;
            height: 17px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            border: 2px solid #ffffff;
            color: #ffffff;
        }

        /* Right Content Area */
        .recur-content-col {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        /* Profile Header Banner */
        .recur-banner-card {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
            padding: 0.9rem 1.15rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        /* Metric Cards */
        .recur-metric-box {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.02);
            padding: 0.9rem 1rem;
            height: 100%;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .recur-metric-box:hover {
            border-color: #cbd5e1;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        }

        .metric-icon-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.78rem;
            color: #64748b;
            font-weight: 500;
        }

        .metric-big-num {
            font-size: clamp(1.15rem, 1rem + 0.65vw, 1.48rem);
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
            margin-top: 0.4rem;
            margin-bottom: 0.25rem;
            word-break: break-word;
        }

        .delta-tag {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: #10b981;
        }

        .delta-tag.neutral {
            color: #64748b;
        }

        .btn-recur-pill {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            color: #1e293b;
            font-weight: 600;
            font-size: 0.85rem;
            border-radius: 50rem;
            padding: 0.5rem 1.15rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.15s ease;
        }

        .btn-recur-pill:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #0f172a;
        }

        .btn-recur-primary {
            background: #064e3b;
            border: 1px solid #064e3b;
            color: #ffffff;
            font-weight: 600;
            font-size: 0.85rem;
            border-radius: 50rem;
            padding: 0.5rem 1.25rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            box-shadow: 0 4px 12px rgba(6, 78, 59, 0.22);
            transition: all 0.15s ease;
        }

        .btn-recur-primary:hover {
            background: #047857;
            border-color: #047857;
            color: #ffffff;
        }

        @media (max-width: 991.98px) {
            .recur-wrapper {
                flex-direction: column;
                gap: 1rem;
            }
            .recur-profiles-col {
                width: 100%;
                padding: 1rem;
            }
            .recur-banner-card {
                padding: 1rem;
            }
            .recur-metric-box {
                padding: 1rem;
            }
        }
    </style>

    <!-- Top Trial Notification Banner (Matching Reference) -->
 


    <!-- Flash message -->
    @if($feedbackMessage)
        <div class="alert alert-{{ $feedbackType }} alert-dismissible fade show mb-4 py-2 d-flex align-items-center" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i>
            <div>{{ $feedbackMessage }}</div>
            <button type="button" class="btn-close py-2" wire:click="$set('feedbackMessage', null)"></button>
        </div>
    @endif

    <div class="recur-wrapper">
        <!-- ============================================== -->
        <!-- MIDDLE COLUMN: SOCIAL PROFILES SUB-SIDEBAR     -->
        <!-- ============================================== -->
        <aside class="recur-profiles-col" x-data="{ profilesOpen: window.innerWidth >= 992 }" @resize.window="if (window.innerWidth >= 992) profilesOpen = true">
            <div class="d-flex align-items-center justify-content-between pb-1">
                <h6 class="fw-bold mb-0 text-dark">Social Profiles ({{ $allProfiles->count() }})</h6>
                <button type="button" @click="profilesOpen = !profilesOpen" class="btn btn-sm btn-light border rounded-pill px-2 py-0 d-lg-none small fw-semibold" :aria-expanded="profilesOpen">
                    <span x-text="profilesOpen ? 'Hide' : 'Select'"></span>
                    <i class="bi ms-1" :class="profilesOpen ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                </button>
            </div>

            <!-- Top Filter Category Items -->
            <div class="status-pills-scroller flex-lg-column gap-2 gap-lg-1 pb-1 pb-lg-0">
                <div wire:click="setViewMode('overview')" class="recur-menu-item flex-shrink-0 {{ $viewMode === 'overview' ? 'active' : '' }}">
                    <div class="recur-menu-icon" style="background: #eef6df; color: #064e3b;">
                        <i class="bi bi-grid-fill"></i>
                    </div>
                    <div>
                        <div class="small fw-bold text-nowrap">Overview</div>
                        <div class="text-muted text-nowrap d-none d-lg-block" style="font-size: 0.74rem;">All social profiles</div>
                    </div>
                </div>

                <div wire:click="setViewMode('by_label')" class="recur-menu-item flex-shrink-0 {{ $viewMode === 'by_label' ? 'active' : '' }}">
                    <div class="recur-menu-icon" style="background: #ecfdf5; color: #047857;">
                        <i class="bi bi-bar-chart-line-fill"></i>
                    </div>
                    <div>
                        <div class="small fw-bold text-nowrap">By Channel</div>
                        <div class="text-muted text-nowrap d-none d-lg-block" style="font-size: 0.72rem;">Compare all profiles</div>
                    </div>
                </div>

                <div wire:click="setViewMode('custom_reports')" class="recur-menu-item flex-shrink-0 {{ $viewMode === 'custom_reports' ? 'active' : '' }}">
                    <div class="recur-menu-icon" style="background: #f1f6f3; color: #064e3b;">
                        <i class="bi bi-file-earmark-bar-graph"></i>
                    </div>
                    <div>
                        <div class="small fw-bold text-nowrap">Custom Reports</div>
                        <div class="text-muted text-nowrap d-none d-lg-block" style="font-size: 0.72rem;">PDF &amp; CSV exports</div>
                    </div>
                </div>
            </div>

            <div class="d-lg-flex flex-column gap-2" :class="{ 'd-none d-lg-flex': !profilesOpen, 'd-flex': profilesOpen }">
                <!-- Search Profile Input -->
                <div class="position-relative">
                    <input type="text" wire:model.live.debounce.300ms="profileSearch" class="form-control form-control-sm rounded-pill px-3 py-2 border bg-light" placeholder="Search profiles...">
                    <i class="bi bi-search position-absolute text-muted" style="right: 14px; top: 9px; font-size: 0.8rem;"></i>
                </div>

                <!-- Profile List Items -->
                <div class="overflow-y-auto pe-1" style="max-height: 460px;">
                @forelse($allProfiles as $prof)
                    @php
                        $isSelected = ($selectedProfileId === $prof->id) && ($viewMode === 'profile');
                        $badgeBg = match($prof->platform->value) {
                            'facebook' => '#1877f2',
                            'instagram' => '#e1306c',
                            'youtube' => '#ff0000',
                            'linkedin' => '#0a66c2',
                            'google_business' => '#4285f4',
                            default => '#6366f1',
                        };
                    @endphp
                    <div wire:click="selectProfile({{ $prof->id }})" class="recur-profile-card {{ $isSelected ? 'selected' : '' }}">
                        <div class="d-flex align-items-center gap-2 text-truncate">
                            <div class="profile-avatar-box">
                                @if($prof->avatar_url)
                                    <img src="{{ $prof->avatar_url }}" class="profile-avatar-img" alt="" onerror="this.classList.add('d-none'); if (this.nextElementSibling) this.nextElementSibling.classList.remove('d-none');">
                                    <div class="profile-avatar-img d-none">
                                        {{ strtoupper(substr($prof->name, 0, 1)) }}
                                    </div>
                                @else
                                    <div class="profile-avatar-img">
                                        {{ strtoupper(substr($prof->name, 0, 1)) }}
                                    </div>
                                @endif
                                <span class="profile-platform-badge" style="background: {{ $badgeBg }};">
                                    <i class="bi {{ $prof->platform->icon() }}"></i>
                                </span>
                            </div>
                            <div class="text-truncate">
                                <div class="text-dark small fw-bold text-truncate">{{ $prof->name }}</div>
                                <div class="text-muted text-truncate" style="font-size: 0.74rem;">
                                    {{ $prof->platform->label() }}
                                </div>
                            </div>
                        </div>

                        @if($isSelected)
                            <div class="text-success fs-5 ms-2">
                                <i class="bi bi-check-circle-fill"></i>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="text-center py-4 text-muted small">
                        No connected profiles found.
                    </div>
                @endforelse
                </div>
            </div>
        </aside>

        <!-- ============================================== -->
        <!-- RIGHT COLUMN: MAIN REPORTS & ANALYTICS PANE    -->
        <!-- ============================================== -->
        <section class="recur-content-col" aria-label="Analytics Details">
            <!-- Header bar -->
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <h2 class="h6 fw-bold mb-0 text-dark">Analytics Overview</h2>
                    @if($lastSyncLog)
                        <span class="badge {{ $lastSyncLog->status === 'success' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' }} rounded-pill fw-medium" style="font-size: 0.72rem;">
                            Last synced {{ $lastSyncLog->synced_at?->diffForHumans() ?? 'recently' }} ({{ $lastSyncLog->records_ingested }} metrics)
                        </span>
                    @else
                        <span class="badge bg-light text-muted border rounded-pill fw-medium" style="font-size: 0.72rem;">
                            Not synced yet
                        </span>
                    @endif
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button wire:click="openAiInsights" class="btn btn-sm btn-recur-pill" type="button">
                        <i class="bi bi-stars text-warning" aria-hidden="true"></i> AI Summary
                    </button>
                </div>
            </div>

            <!-- Dynamic Content (Hidden during loading) -->
            <div wire:loading.remove wire:target="selectProfile, setViewMode, setDateRange, syncNow, profileSearch" class="d-flex flex-column gap-3">
                <!-- Profile Banner Card -->
                <div class="recur-banner-card">
                <div class="d-flex align-items-center gap-2 gap-sm-3 min-w-0">
                    <div class="profile-avatar-box" style="width: 42px; height: 42px;">
                        @if($selectedProfile && $selectedProfile->avatar_url)
                            <img src="{{ $selectedProfile->avatar_url }}" class="profile-avatar-img" style="width: 42px; height: 42px; border-radius: 10px;" alt="" onerror="this.classList.add('d-none'); if (this.nextElementSibling) this.nextElementSibling.classList.remove('d-none');">
                            <div class="profile-avatar-img d-none" style="width: 42px; height: 42px; border-radius: 10px; background: #eef6df; color: #064e3b; font-size: 1rem;">
                                {{ strtoupper(substr($selectedProfile->name ?? 'A', 0, 1)) }}
                            </div>
                        @else
                            <div class="profile-avatar-img" style="width: 42px; height: 42px; border-radius: 10px; background: #eef6df; color: #064e3b; font-size: 1rem;">
                                {{ strtoupper(substr($selectedProfile->name ?? 'A', 0, 1)) }}
                            </div>
                        @endif
                        <span class="profile-platform-badge" style="width: 18px; height: 18px; font-size: 0.68rem; background: #0f172a;">
                            <i class="bi {{ $selectedProfile?->platform?->icon() ?? 'bi-share' }}" aria-hidden="true"></i>
                        </span>
                    </div>

                    <div class="min-w-0">
                        <h3 class="h6 fw-bold text-dark mb-0 text-truncate">{{ $selectedProfile?->name ?? 'All Connected Profiles' }}</h3>
                        <div class="d-flex align-items-center gap-1 text-muted small" style="font-size: 0.75rem;">
                            <span>{{ $selectedProfile?->platform?->label() ?? 'Workspace Overview' }}</span>
                            <span>&bull;</span>
                            <span>{{ $prevDateLabel }}</span>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <!-- Date Range Dropdown -->
                    <div class="dropdown">
                        <button class="btn btn-recur-pill dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.76rem; padding: 0.38rem 0.8rem;">
                            <i class="bi bi-calendar3 text-muted" aria-hidden="true"></i>
                            <span class="fw-semibold">{{ $dateLabel }}</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
                            <li><button type="button" class="dropdown-item @if($dateRange === '7d') active fw-bold @endif" wire:click="setDateRange('7d')">Last 7 Days</button></li>
                            <li><button type="button" class="dropdown-item @if($dateRange === '14d') active fw-bold @endif" wire:click="setDateRange('14d')">Last 14 Days</button></li>
                            <li><button type="button" class="dropdown-item @if($dateRange === '30d') active fw-bold @endif" wire:click="setDateRange('30d')">Last 30 Days</button></li>
                            <li><button type="button" class="dropdown-item @if($dateRange === '90d') active fw-bold @endif" wire:click="setDateRange('90d')">Last 90 Days</button></li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li><button type="button" class="dropdown-item @if($dateRange === 'all') active fw-bold @endif" wire:click="setDateRange('all')"><i class="bi bi-clock-history me-1"></i>All Time (Historical)</button></li>
                        </ul>
                    </div>

                    <!-- Sync Live & Old Data Button -->
                    <button wire:click="syncNow" wire:loading.attr="disabled" class="btn btn-recur-pill d-flex align-items-center gap-1" style="font-size: 0.76rem; padding: 0.38rem 0.85rem;" title="Fetch live stats and historical posts">
                        <span wire:loading.remove wire:target="syncNow" class="d-flex align-items-center gap-1">
                            <i class="bi bi-arrow-repeat text-primary" aria-hidden="true"></i>
                            <span>Sync Data</span>
                        </span>
                        <span wire:loading wire:target="syncNow" class="d-flex align-items-center gap-1">
                            <span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true" style="width: 13px; height: 13px;"></span>
                            <span>Syncing...</span>
                        </span>
                    </button>

                    <!-- Share / Export Button -->
                    <button wire:click="openShareModal" class="btn btn-recur-primary d-flex align-items-center gap-1" style="font-size: 0.76rem; padding: 0.38rem 0.9rem;" aria-label="Export or share report">
                        <i class="bi bi-download" aria-hidden="true"></i>
                        <span class="d-none d-sm-inline">Export</span>
                    </button>
                </div>
            </div>

            @if($viewMode === 'by_label')
                <!-- BY CHANNEL / CLIENT COMPARISON VIEW -->
                <div class="recur-metric-box">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div>
                            <h3 class="h6 fw-bold text-dark mb-0">Channel &amp; Client Comparison</h3>
                            <small class="text-muted">Compare metrics across every connected social account for {{ $dateLabel }}.</small>
                        </div>
                    </div>
                    <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Channel comparison metrics">
                        <table class="table table-hover align-middle mb-0 table-stack-mobile">
                            <thead class="small text-muted text-uppercase">
                                <tr>
                                    <th scope="col">Channel</th>
                                    <th scope="col">Client</th>
                                    <th scope="col" class="text-end">Audience</th>
                                    <th scope="col" class="text-end">Impressions</th>
                                    <th scope="col" class="text-end">Reach</th>
                                    <th scope="col" class="text-end">Engagements</th>
                                    <th scope="col" class="text-end">Posts</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($platformBreakdown as $row)
                                    <tr>
                                        <td class="td-primary-stack" data-label="Channel">
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="bi {{ $row['icon'] }} text-primary" aria-hidden="true"></i>
                                                <div>
                                                    <div class="fw-semibold text-dark small">{{ $row['name'] }}</div>
                                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $row['platform'] }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Client"><span class="badge bg-light text-dark border">{{ $row['client'] }}</span></td>
                                        <td data-label="Audience" class="text-end fw-semibold">{{ number_format($row['followers']) }}</td>
                                        <td data-label="Impressions" class="text-end fw-semibold">{{ number_format($row['impressions']) }}</td>
                                        <td data-label="Reach" class="text-end">{{ number_format($row['reach']) }}</td>
                                        <td data-label="Engagements" class="text-end">{{ number_format($row['engagement']) }}</td>
                                        <td data-label="Posts" class="text-end">{{ number_format($row['posts']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center py-4 text-muted small">No active profiles found.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @elseif($viewMode === 'custom_reports')
                <!-- CUSTOM REPORTS SHORTCUT VIEW -->
                <div class="recur-metric-box">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h3 class="h6 fw-bold text-dark mb-0">Quick Export &amp; Client Reports</h3>
                            <small class="text-muted">Download instant PDF/CSV summaries for {{ $dateLabel }} or open full Reports Builder.</small>
                        </div>
                        <div class="d-flex gap-2">
                            <button wire:click="exportReport('pdf')" class="btn btn-sm btn-dark rounded-pill px-3">Export PDF</button>
                            <button wire:click="exportReport('csv')" class="btn btn-sm btn-outline-dark rounded-pill px-3">Export CSV</button>
                            <a href="{{ route('reports.index') }}" wire:navigate class="btn btn-sm btn-light border rounded-pill px-3">All Reports &rarr;</a>
                        </div>
                    </div>

                    <div class="list-group list-group-flush">
                        @forelse($recentReports as $rep)
                            <div class="list-group-item px-0 d-flex align-items-center justify-content-between gap-2">
                                <div class="min-w-0">
                                    <div class="fw-semibold text-dark small text-truncate">{{ $rep->title }}</div>
                                    <div class="text-muted" style="font-size: 0.72rem;">
                                        {{ strtoupper($rep->format->value) }} &bull; {{ $rep->date_from->format('M d') }} – {{ $rep->date_to->format('M d, Y') }}
                                    </div>
                                </div>
                                <a href="{{ route('reports.download', $rep->id) }}" class="btn btn-xs btn-outline-primary rounded-pill px-3">Download</a>
                            </div>
                        @empty
                            <p class="text-muted small mb-0">No reports generated yet. Use Export PDF or CSV above to generate one now.</p>
                        @endforelse
                    </div>
                </div>
            @else
                <!-- SECTION 1: KPI Metric Grid (Real Synced Numbers) -->
                <div class="row g-2 g-sm-3">
                    <div class="col-6 col-xl-4 col-md-4">
                        <div class="recur-metric-box">
                            <div class="metric-icon-pill">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center p-1" style="background: #fdf2f8; color: #ec4899; width: 24px; height: 24px;">
                                    <i class="bi {{ $platformLabels['fansIcon'] ?? 'bi-person' }}" aria-hidden="true"></i>
                                </span>
                                <span>{{ $platformLabels['fansTitle'] ?? 'Total Audience' }}</span>
                            </div>
                            <div class="metric-big-num">{{ number_format($metrics['totalFans']) }}</div>
                            <span class="delta-tag neutral">Synced account total</span>
                        </div>
                    </div>

                    <div class="col-6 col-xl-4 col-md-4">
                        <div class="recur-metric-box">
                            <div class="metric-icon-pill">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center p-1" style="background: #ecfeff; color: #06b6d4; width: 24px; height: 24px;">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </span>
                                <span>{{ $platformLabels['viewsTitle'] ?? 'Total Impressions' }}</span>
                            </div>
                            <div class="metric-big-num">{{ number_format($metrics['totalViews']) }}</div>
                            <span class="delta-tag {{ $metrics['viewsIsPositive'] ? '' : 'text-danger' }}">
                                {{ $metrics['viewsDelta'] }} vs prev period
                            </span>
                        </div>
                    </div>

                    <div class="col-6 col-xl-4 col-md-4">
                        <div class="recur-metric-box">
                            <div class="metric-icon-pill">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center p-1" style="background: #f0f9ff; color: #0284c7; width: 24px; height: 24px;">
                                    <i class="bi bi-display" aria-hidden="true"></i>
                                </span>
                                <span>{{ $platformLabels['reachTitle'] ?? 'Reach' }}</span>
                            </div>
                            <div class="metric-big-num">{{ number_format($metrics['pageViews']) }}</div>
                            <span class="delta-tag {{ $metrics['pageViewsIsPositive'] ? '' : 'text-danger' }}">
                                {{ $metrics['pageViewsDelta'] }} vs prev period
                            </span>
                        </div>
                    </div>

                    <div class="col-6 col-xl-4 col-md-4">
                        <div class="recur-metric-box">
                            <div class="metric-icon-pill">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center p-1" style="background: #ecfdf5; color: #10b981; width: 24px; height: 24px;">
                                    <i class="bi bi-heart" aria-hidden="true"></i>
                                </span>
                                <span>{{ $platformLabels['engagementTitle'] ?? 'Engagement' }}</span>
                            </div>
                            <div class="metric-big-num">{{ number_format($metrics['engagement']) }}</div>
                            <span class="delta-tag neutral">Rate: {{ $metrics['engagementRate'] }}%</span>
                        </div>
                    </div>

                    <div class="col-6 col-xl-4 col-md-4">
                        <div class="recur-metric-box">
                            <div class="metric-icon-pill">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center p-1" style="background: #fffbeb; color: #f59e0b; width: 24px; height: 24px;">
                                    <i class="bi bi-hand-thumbs-up" aria-hidden="true"></i>
                                </span>
                                <span>{{ $platformLabels['interactionsTitle'] ?? 'Content Interactions' }}</span>
                            </div>
                            <div class="metric-big-num">{{ number_format($metrics['contentInteractions']) }}</div>
                            <span class="delta-tag neutral">{{ $metrics['reactionsDelta'] }}</span>
                        </div>
                    </div>

                    <div class="col-6 col-xl-4 col-md-4">
                        <div class="recur-metric-box">
                            <div class="metric-icon-pill">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center p-1" style="background: #fef2f2; color: #ef4444; width: 24px; height: 24px;">
                                    <i class="bi bi-share" aria-hidden="true"></i>
                                </span>
                                <span>{{ $platformLabels['publishedTitle'] ?? 'Published Posts' }}</span>
                            </div>
                            <div class="metric-big-num">{{ number_format($metrics['publishedPosts']) }}</div>
                            <span class="delta-tag neutral">{{ $metrics['postsDelta'] }} in period</span>
                        </div>
                    </div>
                </div>

                <!-- SECTION 2: Daily Performance Trend Chart -->
                <div class="recur-metric-box" wire:key="chart-{{ $selectedProfile?->id ?? 'all' }}-{{ $dateRange }}-{{ $viewMode }}">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div>
                            <h3 class="h6 fw-bold text-dark mb-0">Performance Trend</h3>
                            <small class="text-muted">{{ $platformLabels['overviewSubheading'] ?? 'Daily performance breakdown.' }}</small>
                        </div>
                    </div>
                    @if(!empty($chartSeries['labels']))
                        <div style="height: 210px;"
                             x-data="{
                                 init() {
                                     if (!window.Chart || !this.$refs.canvas) return;
                                     if (this.$refs.canvas._chart) this.$refs.canvas._chart.destroy();
                                     this.$refs.canvas._chart = new window.Chart(this.$refs.canvas, {
                                         type: 'line',
                                         data: {
                                             labels: @js($chartSeries['labels']),
                                             datasets: [
                                                 { label: 'Impressions / Views', data: @js($chartSeries['impressions']), borderColor: '#2563eb', backgroundColor: 'rgba(37, 99, 235, 0.08)', fill: true, tension: 0.35 },
                                                 { label: 'Reach', data: @js($chartSeries['reach']), borderColor: '#10b981', backgroundColor: 'transparent', tension: 0.35 },
                                                 { label: 'Engagement', data: @js($chartSeries['engagement']), borderColor: '#f59e0b', backgroundColor: 'transparent', tension: 0.35 }
                                             ]
                                         },
                                         options: {
                                             responsive: true,
                                             maintainAspectRatio: false,
                                             plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                                             scales: { x: { grid: { display: false }, ticks: { font: { size: 11 } } }, y: { beginAtZero: true, ticks: { font: { size: 11 } } } }
                                         }
                                     });
                                 }
                             }">
                            <canvas x-ref="canvas"></canvas>
                        </div>
                    @else
                        <div class="text-center py-4 text-muted small">
                            No daily metrics synced for this period yet. Click <strong>Sync Data</strong> above to fetch live stats and historical posts.
                        </div>
                    @endif
                </div>

                <!-- SECTION 3: Published & Imported Historical Content -->
                <div class="recur-metric-box">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h3 class="h6 fw-bold text-dark mb-0">Published &amp; Historical Content ({{ $topVariants->count() }})</h3>
                            <small class="text-muted">Recent and imported historical posts for {{ $dateLabel }}.</small>
                        </div>
                        <a href="{{ route('posts.index') }}" wire:navigate class="btn btn-sm btn-link text-primary text-decoration-none p-0">View All Posts &rarr;</a>
                    </div>

                    <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Top published content">
                        <table class="table table-hover align-middle mb-0 table-stack-mobile">
                            <thead class="small text-muted text-uppercase" style="border-bottom: 1px solid #f1f5f9;">
                                <tr>
                                    <th scope="col" style="width: 320px;">Content</th>
                                    <th scope="col">Published Date</th>
                                    <th scope="col">Impressions</th>
                                    <th scope="col">Likes &amp; Comments</th>
                                    <th scope="col" class="text-end">View</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($topVariants as $post)
                                    @php
                                        $thumbUrl = $post->mediaAssets->first()?->public_url ?? ($post->platform_settings['thumbnail_url'] ?? null);
                                        $postImpr = (int) ($post->analyticsSnapshots->where('metric_name', 'impressions')->first()?->metric_value ?? 0);
                                        $postLikes = (int) ($post->analyticsSnapshots->where('metric_name', 'likes')->first()?->metric_value ?? 0);
                                        $postComments = (int) ($post->analyticsSnapshots->where('metric_name', 'comments')->first()?->metric_value ?? 0);
                                    @endphp
                                    <tr>
                                        <td class="td-primary-stack" data-label="Content">
                                            <div class="d-flex align-items-center gap-2 min-w-0">
                                                @if($thumbUrl)
                                                    <img src="{{ $thumbUrl }}" class="rounded flex-shrink-0" style="width: 38px; height: 38px; object-fit: cover;" alt="">
                                                @else
                                                    <div class="rounded d-flex align-items-center justify-content-center bg-light text-muted flex-shrink-0" style="width: 38px; height: 38px;">
                                                        <i class="bi {{ $post->socialProfile?->platform?->icon() ?? 'bi-card-text' }}" aria-hidden="true"></i>
                                                    </div>
                                                @endif
                                                <div class="min-w-0 flex-grow-1">
                                                    <div class="fw-semibold text-dark text-truncate small">{{ $post->getEffectiveCaption() ?: 'Social Media Post' }}</div>
                                                    <small class="text-muted">
                                                        {{ $post->socialProfile?->platform?->label() ?? 'Social' }}
                                                        @if(!empty($post->platform_settings['imported_from_platform']))
                                                            &bull; Historical
                                                        @endif
                                                    </small>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Published">
                                            <small class="text-dark">{{ $post->published_at?->format('M d, Y h:i A') ?? 'N/A' }}</small>
                                        </td>
                                        <td data-label="Impressions">
                                            <span class="badge bg-light text-dark border">{{ number_format($postImpr) }}</span>
                                        </td>
                                        <td data-label="Engagement">
                                            <span class="badge bg-light text-dark border">{{ number_format($postLikes + $postComments) }}</span>
                                        </td>
                                        <td class="text-end" data-label="View">
                                            @if($post->external_post_url)
                                                <a href="{{ $post->external_post_url }}" target="_blank" class="btn btn-sm btn-outline-secondary rounded-pill px-2" aria-label="View live post">
                                                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted small">
                                            No posts found for this period. Click <strong>Sync Data</strong> or switch date filter to <strong>All Time (Historical)</strong>.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <!-- Skeleton Loading State (Shown during profile/filter updates) -->
        <div wire:loading.block wire:target="selectProfile, setViewMode, setDateRange, syncNow, profileSearch" class="w-100" style="display: none;">
            <div class="d-flex flex-column gap-4">
                <!-- Skeleton Banner -->
                <div class="recur-banner-card">
                    <div class="d-flex align-items-center gap-3">
                        <div class="skeleton-box" style="width: 48px; height: 48px; border-radius: 12px;"></div>
                        <div>
                            <div class="skeleton-box mb-2" style="width: 200px; height: 20px;"></div>
                            <div class="skeleton-box" style="width: 110px; height: 14px;"></div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="skeleton-box skeleton-pill" style="width: 160px; height: 36px;"></div>
                        <div class="skeleton-box skeleton-pill" style="width: 110px; height: 36px;"></div>
                        <div class="skeleton-box skeleton-pill" style="width: 90px; height: 36px;"></div>
                    </div>
                </div>

                <!-- Skeleton Profile Overview -->
                <div>
                    <div class="skeleton-box mb-3" style="width: 140px; height: 18px;"></div>
                    <div class="row g-3">
                        <div class="col-md-6 col-lg-4">
                            <div class="recur-metric-box">
                                <div class="skeleton-box mb-3" style="width: 100px; height: 24px; border-radius: 9999px;"></div>
                                <div class="skeleton-box" style="width: 120px; height: 32px;"></div>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-4">
                            <div class="recur-metric-box">
                                <div class="skeleton-box mb-3" style="width: 130px; height: 24px; border-radius: 9999px;"></div>
                                <div class="skeleton-box" style="width: 80px; height: 32px;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Skeleton Performance Snapshot -->
                <div>
                    <div class="skeleton-box mb-3" style="width: 180px; height: 18px;"></div>
                    <div class="row g-3">
                        @for($i = 0; $i < 7; $i++)
                            <div class="col-xl-3 col-lg-4 col-md-6">
                                <div class="recur-metric-box">
                                    <div class="skeleton-box mb-3" style="width: 120px; height: 24px; border-radius: 9999px;"></div>
                                    <div class="skeleton-box mb-2" style="width: 80px; height: 28px;"></div>
                                    <div class="skeleton-box" style="width: 65px; height: 18px; border-radius: 6px;"></div>
                                </div>
                            </div>
                        @endfor
                    </div>
                </div>

                <!-- Skeleton Content Table -->
                <div class="recur-metric-box p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="skeleton-box" style="width: 180px; height: 20px;"></div>
                        <div class="skeleton-box" style="width: 100px; height: 16px;"></div>
                    </div>
                    @for($i = 0; $i < 4; $i++)
                        <div class="skeleton-table-row">
                            <div class="skeleton-box" style="width: 40px; height: 40px; border-radius: 8px;"></div>
                            <div class="flex-grow-1">
                                <div class="skeleton-box mb-1" style="width: 55%; height: 14px;"></div>
                                <div class="skeleton-box" style="width: 30%; height: 12px;"></div>
                            </div>
                            <div class="skeleton-box" style="width: 90px; height: 16px;"></div>
                            <div class="skeleton-box" style="width: 60px; height: 16px;"></div>
                        </div>
                    @endfor
                </div>
            </div>
        </div>
        </section>
    </div>

    <!-- ============================================== -->
    <!-- MODAL 1: CHAT WITH AI INSIGHTS                 -->
    <!-- ============================================== -->
    @if($showAiChatModal)
        <div class="modal fade show d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <div class="modal-content border-0 shadow-lg rounded-4">
                    <div class="modal-header border-bottom py-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="rounded-circle p-2 bg-primary bg-opacity-10 text-primary">
                                <i class="bi bi-robot fs-5"></i>
                            </span>
                            <div>
                                <h6 class="modal-title fw-bold text-dark mb-0">AI Performance Intelligence</h6>
                                <small class="text-muted">Instant analytical insights for {{ $selectedProfile->name ?? 'Social Profiles' }}</small>
                            </div>
                        </div>
                        <button type="button" class="btn-close" wire:click="closeAiInsights"></button>
                    </div>

                    <div class="modal-body p-4">
                        <div class="p-3 rounded-4 mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0; font-size: 0.92rem; line-height: 1.6;">
                            {!! nl2br(e($aiAnalysisText)) !!}
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <input type="text" class="form-control rounded-pill px-3" placeholder="Ask AI a question about your engagement or reach...">
                            <button class="btn btn-primary rounded-pill px-4">Ask</button>
                        </div>
                    </div>

                    <div class="modal-footer border-top py-2">
                        <button type="button" class="btn btn-sm btn-light rounded-pill px-3" wire:click="closeAiInsights">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- ============================================== -->
    <!-- MODAL 2: SHARE / EXPORT REPORT                 -->
    <!-- ============================================== -->
    @if($showShareModal)
        <div class="modal fade show d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content border-0 shadow-lg rounded-4">
                    <div class="modal-header border-bottom py-3">
                        <h6 class="modal-title fw-bold text-dark mb-0">
                            <i class="bi bi-share-fill text-primary me-2"></i> Share & Download Performance Report
                        </h6>
                        <button type="button" class="btn-close" wire:click="closeShareModal"></button>
                    </div>

                    <div class="modal-body p-4">
                        <p class="small text-muted mb-4">Export or share client-ready social analytics reports with your agency branding.</p>

                        <div class="d-grid gap-3">
                            <button wire:click="exportReport('pdf')" class="btn btn-outline-primary text-start p-3 rounded-3 d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="fw-bold text-dark">Executive PDF Summary</div>
                                    <small class="text-muted">High-res, print-ready document with KPI breakdown and top posts.</small>
                                </div>
                                <i class="bi bi-file-earmark-pdf fs-3 text-danger"></i>
                            </button>

                            <button wire:click="exportReport('csv')" class="btn btn-outline-secondary text-start p-3 rounded-3 d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="fw-bold text-dark">Raw CSV Dataset Export</div>
                                    <small class="text-muted">Complete tabular numbers and daily metrics for spreadsheets.</small>
                                </div>
                                <i class="bi bi-file-earmark-spreadsheet fs-3 text-success"></i>
                            </button>
                        </div>
                    </div>

                    <div class="modal-footer border-top py-2">
                        <button type="button" class="btn btn-sm btn-light rounded-pill px-3" wire:click="closeShareModal">Cancel</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
