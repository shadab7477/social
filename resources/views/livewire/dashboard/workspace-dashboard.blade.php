<div>
    <div class="row g-4">
        <!-- Main Column (Left / Center, 8 cols) -->
        <div class="col-xl-8 col-lg-7">
            <!-- Section 1: Sleek Dark Command Banner -->
            <div class="dashboard-hero-banner p-3 p-sm-4 mb-3">
                <div class="hero-glow" aria-hidden="true"></div>
                <div class="position-relative d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="min-w-0">
                        <span class="badge bg-white bg-opacity-10 text-white border border-white border-opacity-25 rounded-pill px-2 py-1 mb-2" style="font-size: 0.68rem; letter-spacing: 0.04em;">
                            <span class="pulse-online me-1"></span>
                            {{ $totalConnectedProfiles > 0 ? $totalConnectedProfiles . ' Active ' . ($totalConnectedProfiles === 1 ? 'Channel' : 'Channels') : 'Workspace Ready' }}
                        </span>
                        @if ($totalConnectedProfiles > 0)
                            <h2 class="h5 fw-bold text-white mb-1">
                                Publish Once Across Your Brand Channels
                            </h2>
                            <p class="text-white-50 small mb-0">
                                @if ($nextScheduledVariant && $nextScheduledVariant->scheduled_at)
                                    Next post scheduled {{ $nextScheduledVariant->scheduled_at->diffForHumans() }} ({{ $workspace->timezone ?? 'Asia/Kolkata' }}).
                                @else
                                    Compose media posts, schedule campaigns, or inspect live performance metrics.
                                @endif
                            </p>
                        @else
                            <h2 class="h5 fw-bold text-white mb-1">Step 1: Connect your social accounts</h2>
                            <p class="text-white-50 small mb-0">
                                Link Facebook, Instagram, LinkedIn, YouTube, Pinterest, or Google Business to start publishing.
                            </p>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                        <a href="{{ route('social-accounts.index') }}" wire:navigate class="btn btn-sm btn-light rounded-pill px-3 fw-semibold text-dark" style="font-size: 0.78rem;">
                            <i class="bi bi-share me-1" aria-hidden="true"></i> Connected Accounts
                        </a>
                        <a href="{{ route('composer') }}" wire:navigate class="btn btn-sm btn-gradient-primary rounded-pill px-3 fw-semibold" style="font-size: 0.78rem;">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> New Post
                        </a>
                    </div>
                </div>
            </div>

            <!-- Section 2: Crisp 4-Metric KPI Row -->
            <div class="row g-2 g-sm-3 mb-3">
                <div class="col-6 col-md-3">
                    <a href="{{ route('posts.index') }}" wire:navigate class="card-finora-hero p-3 h-100 d-flex flex-column justify-content-between text-decoration-none">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="small fw-bold text-dark">Published</span>
                            <span class="icon-chip chip-emerald" style="width: 26px; height: 26px; font-size: 0.8rem; background: #ffffff;">
                                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                            </span>
                        </div>
                        <div class="fs-4 fw-bold text-dark lh-1 tabular-nums">{{ $publishedPostsCount }}</div>
                    </a>
                </div>

                <div class="col-6 col-md-3">
                    <a href="{{ route('calendar') }}" wire:navigate class="card-frosted kpi-accent-amber p-3 h-100 d-flex flex-column justify-content-between text-decoration-none">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="small fw-semibold text-muted">Scheduled</span>
                            <span class="icon-chip chip-amber" style="width: 26px; height: 26px; font-size: 0.8rem;">
                                <i class="bi bi-clock" aria-hidden="true"></i>
                            </span>
                        </div>
                        <div class="fs-4 fw-bold text-dark lh-1 tabular-nums">{{ $scheduledPostsCount }}</div>
                    </a>
                </div>

                <div class="col-6 col-md-3">
                    <a href="{{ route('approvals.index') }}" wire:navigate class="card-frosted kpi-accent-indigo p-3 h-100 d-flex flex-column justify-content-between text-decoration-none">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="small fw-semibold text-muted">Approvals</span>
                            <span class="icon-chip chip-indigo" style="width: 26px; height: 26px; font-size: 0.8rem;">
                                <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                            </span>
                        </div>
                        <div class="fs-4 fw-bold text-dark lh-1 tabular-nums">{{ $pendingApprovalsCount }}</div>
                    </a>
                </div>

                <div class="col-6 col-md-3">
                    <a href="{{ route('clients.index') }}" wire:navigate class="card-frosted kpi-accent-sky p-3 h-100 d-flex flex-column justify-content-between text-decoration-none">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="small fw-semibold text-muted">Clients</span>
                            <span class="icon-chip chip-sky" style="width: 26px; height: 26px; font-size: 0.8rem;">
                                <i class="bi bi-buildings" aria-hidden="true"></i>
                            </span>
                        </div>
                        <div class="fs-4 fw-bold text-dark lh-1 tabular-nums">{{ $clientsCount }}</div>
                    </a>
                </div>
            </div>

            <!-- Section 3: Upcoming Queue Table -->
            <div class="card-frosted p-3 mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div>
                        <h2 class="h6 fw-bold text-dark mb-0">Publishing Timeline</h2>
                        <span class="text-muted small">Upcoming scheduled posts across your connected channels</span>
                    </div>
                    <a href="{{ route('posts.index') }}" wire:navigate class="text-dark small fw-semibold text-decoration-none">
                        View All Posts &rarr;
                    </a>
                </div>

                @if ($upcomingVariants->count() > 0)
                    <div class="table-wrapper table-responsive" tabindex="0" role="region" aria-label="Publishing timeline">
                        <table class="table table-borderless align-middle mb-0 table-stack-mobile">
                            <thead>
                                <tr class="text-muted small text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                                    <th scope="col">Post Caption</th>
                                    <th scope="col">Channel</th>
                                    <th scope="col">Client</th>
                                    <th scope="col">Scheduled Time</th>
                                    <th scope="col" class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($upcomingVariants as $v)
                                    @php
                                        $plat = $v->socialProfile?->platform instanceof \App\Enums\SocialPlatform ? $v->socialProfile->platform : \App\Enums\SocialPlatform::tryFrom($v->socialProfile?->platform ?? '');
                                        $caption = $v->custom_caption ?: ($v->post?->base_caption ?: 'No caption');
                                    @endphp
                                    <tr class="border-top border-light-subtle">
                                        <td class="py-3 td-primary-stack" data-label="Post Caption">
                                            <div class="fw-semibold text-dark text-truncate" style="max-width: 100%;" title="{{ $caption }}">
                                                {{ $caption }}
                                            </div>
                                        </td>
                                        <td data-label="Channel">
                                            <span class="badge bg-light text-dark border rounded-pill px-2 py-1 small">
                                                <i class="bi {{ $plat?->icon() ?? 'bi-share' }} me-1" aria-hidden="true"></i> {{ $v->socialProfile?->name ?? 'Channel' }}
                                            </span>
                                        </td>
                                        <td data-label="Client">
                                            @if ($v->post?->client)
                                                <span class="badge bg-light text-dark border">{{ $v->post->client->name }}</span>
                                            @else
                                                <span class="text-muted small">&mdash;</span>
                                            @endif
                                        </td>
                                        <td data-label="Scheduled">
                                            <span class="small fw-semibold text-dark">
                                                {{ $v->scheduled_at ? $v->scheduled_at->format('M d, g:i A') : 'Immediately' }}
                                            </span>
                                        </td>
                                        <td class="text-end" data-label="Action">
                                            <a href="{{ route('calendar') }}" wire:navigate class="btn btn-sm btn-white bg-white border rounded-pill px-3 py-1" style="font-size: 0.75rem; font-weight: 600;">
                                                Manage
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="text-center py-4 text-muted">
                        <i class="bi bi-calendar-check fs-2 text-secondary opacity-50 d-block mb-2" aria-hidden="true"></i>
                        <h3 class="h6 fw-bold text-dark mb-1">No Scheduled Posts</h3>
                        <p class="small text-muted mb-3">Your queue is empty. Schedule a post or publish immediately.</p>
                        <a href="{{ route('composer') }}" wire:navigate class="btn-black-pill text-decoration-none">
                            <i class="bi bi-plus-lg" aria-hidden="true"></i> Schedule Post
                        </a>
                    </div>
                @endif
            </div>
        </div>

        <!-- Right Column: Mini Calendar & Client Workspaces (4 cols) -->
        <div class="col-xl-4 col-lg-5">
            <!-- Mini Calendar Card -->
            <div class="card-frosted mini-calendar-card p-3 mb-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h2 class="h6 fw-bold text-dark mb-0">{{ $currentMonthYear }}</h2>
                    <a href="{{ route('calendar') }}" wire:navigate class="small fw-semibold text-primary text-decoration-none">
                        Open Calendar &rarr;
                    </a>
                </div>

                <!-- Calendar Weekdays -->
                <div class="calendar-grid mb-1">
                    <div class="calendar-weekday">MON</div>
                    <div class="calendar-weekday">TUE</div>
                    <div class="calendar-weekday">WED</div>
                    <div class="calendar-weekday">THU</div>
                    <div class="calendar-weekday">FRI</div>
                    <div class="calendar-weekday">SAT</div>
                    <div class="calendar-weekday">SUN</div>
                </div>

                <!-- Calendar Days Grid -->
                <div class="calendar-grid">
                    @foreach ($calendarDays as $cell)
                        <div class="calendar-day-cell {{ !$cell['inMonth'] ? 'other-month' : '' }} {{ $cell['hasPost'] ? 'has-post' : '' }} {{ $cell['isToday'] ? 'active-today' : '' }}" title="{{ $cell['hasPost'] ? 'Posts scheduled on this day' : '' }}">
                            {{ $cell['day'] }}
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Up Next Queue (Max 3 Clean Items) -->
            @if ($upcomingVariants->count() > 0)
                <div class="card-frosted p-3 p-sm-4 mb-4">
                    <h2 class="h6 fw-bold text-dark mb-3">Up Next</h2>
                    <div class="d-flex flex-column gap-2">
                        @foreach ($upcomingVariants->take(3) as $schItem)
                            @php
                                $sPlat = $schItem->socialProfile?->platform instanceof \App\Enums\SocialPlatform ? $schItem->socialProfile->platform : \App\Enums\SocialPlatform::tryFrom($schItem->socialProfile?->platform ?? '');
                                $sCaption = $schItem->custom_caption ?: ($schItem->post?->base_caption ?: 'Scheduled Post');
                            @endphp
                            <a href="{{ route('calendar') }}" wire:navigate class="d-flex align-items-center gap-3 p-2 rounded-3 bg-light border text-decoration-none">
                                <div class="bg-white rounded-circle border d-flex align-items-center justify-content-center flex-shrink-0 text-dark" style="width: 36px; height: 36px;">
                                    <i class="bi {{ $sPlat?->icon() ?? 'bi-send-fill' }}" aria-hidden="true"></i>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="fw-semibold text-dark text-truncate small">{{ $sCaption }}</div>
                                    <span class="text-muted d-block" style="font-size: 0.74rem;">
                                        {{ $schItem->scheduled_at ? $schItem->scheduled_at->format('M d \a\t g:i A') : 'Immediately' }}
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Client Brands Quick Card -->
            <div class="card-frosted p-3 p-sm-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h2 class="h6 fw-bold text-dark mb-0">Client Workspaces</h2>
                    <a href="{{ route('clients.index') }}" wire:navigate class="small fw-semibold text-dark text-decoration-none">
                        Manage &rarr;
                    </a>
                </div>
                @if ($activeClients->count() > 0)
                    <div class="d-flex flex-column gap-2">
                        @foreach ($activeClients->take(3) as $cl)
                            <div class="d-flex align-items-center justify-content-between gap-2 p-2 rounded-3 bg-light border">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <div class="rounded-circle bg-white border d-flex align-items-center justify-content-center fw-bold text-dark flex-shrink-0" style="width: 30px; height: 30px; font-size: 0.75rem;">
                                        {{ substr($cl->name, 0, 1) }}
                                    </div>
                                    <span class="small fw-semibold text-dark text-truncate">{{ $cl->name }}</span>
                                </div>
                                <span class="badge bg-white text-muted border small flex-shrink-0">{{ $cl->profiles_count }} channels</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="small text-muted mb-3">Organize separate brands or clients into dedicated spaces.</p>
                    <a href="{{ route('clients.index') }}" wire:navigate class="btn btn-sm btn-outline-dark rounded-pill w-100">
                        + Add Client Brand
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
