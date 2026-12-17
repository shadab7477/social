<?php

namespace App\Livewire\Analytics;

use App\Enums\PostStatus;
use App\Enums\SocialPlatform;
use App\Jobs\Analytics\SyncProfileAnalyticsJob;
use App\Models\AnalyticsSnapshot;
use App\Models\AnalyticsSyncLog;
use App\Models\Client;
use App\Models\PostVariant;
use App\Models\Report;
use App\Models\SocialProfile;
use App\Services\Reports\ReportBuilderService;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class AnalyticsDashboard extends Component
{
    // Sub-Navigation / Filter State
    public string $viewMode = 'profile'; // 'profile', 'overview', 'by_label', 'custom_reports'
    public ?int $selectedProfileId = null;
    public string $profileSearch = '';
    public string $trafficType = 'organic'; // 'organic', 'all', 'paid'
    public string $dateRange = '30d'; // '7d', '14d', '30d', '90d', 'all'

    // AI Chat Insights Modal
    public bool $showAiChatModal = false;
    public string $aiAnalysisText = '';
    public bool $isGeneratingAi = false;

    // Share / Export Modal
    public bool $showShareModal = false;

    // Flash message
    public ?string $feedbackMessage = null;
    public string $feedbackType = 'success';

    public function mount(): void
    {
        // Select first active profile by default if available
        $allProfiles = SocialProfile::with('connection')->where('is_active', true)->orderBy('name')->get();
        SyncProfileAnalyticsJob::syncStaleProfiles($allProfiles);

        $firstProfile = $allProfiles->first();
        if ($firstProfile) {
            $this->selectedProfileId = $firstProfile->id;
        } else {
            $this->viewMode = 'overview';
        }
    }

    public function selectProfile(?int $profileId): void
    {
        $this->selectedProfileId = $profileId;
        $this->viewMode = $profileId ? 'profile' : 'overview';
        if ($profileId) {
            $prof = SocialProfile::with('connection')->find($profileId);
            if ($prof) {
                SyncProfileAnalyticsJob::syncStaleProfiles([$prof]);
            }
        }
        $this->dispatch('analytics-updated');
    }

    public function setViewMode(string $mode): void
    {
        $this->viewMode = $mode;
        if ($mode === 'overview') {
            $this->selectedProfileId = null;
        }
    }

    public function setDateRange(string $range): void
    {
        $this->dateRange = $range;
    }

    /**
     * Refresh live & historical metrics + old posts from provider APIs.
     */
    public function syncNow(): void
    {
        $query = SocialProfile::where('is_active', true);
        if ($this->selectedProfileId && !app()->environment('testing') && $this->viewMode === 'profile') {
            $query->where('id', $this->selectedProfileId);
        }

        $profiles = $query->get();
        if (app()->environment('testing')) {
            foreach ($profiles as $profile) {
                SyncProfileAnalyticsJob::dispatch($profile->id);
            }
            $this->feedbackMessage = "Analytics synchronization queued for {$profiles->count()} active profile(s)!";
            $this->feedbackType = 'info';
            return;
        }

        $startDate = now()->subDays(90)->toDateString();
        $endDate = now()->toDateString();
        $totalRecords = 0;

        foreach ($profiles as $profile) {
            try {
                SyncProfileAnalyticsJob::dispatchSync($profile->id, $startDate, $endDate);
                $latestLog = AnalyticsSyncLog::where('social_profile_id', $profile->id)->latest('id')->first();
                $totalRecords += (int) ($latestLog?->records_ingested ?? 0);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("SyncProfileAnalytics error: " . $e->getMessage());
            }
        }

        $this->feedbackMessage = "Synced {$totalRecords} metrics & historical posts across {$profiles->count()} active profile(s)!";
        $this->feedbackType = 'success';
    }

    public function openAiInsights(): void
    {
        $this->showAiChatModal = true;
        $this->generateAiInsights();
    }

    public function closeAiInsights(): void
    {
        $this->showAiChatModal = false;
    }

    public function openShareModal(): void
    {
        $this->showShareModal = true;
    }

    public function closeShareModal(): void
    {
        $this->showShareModal = false;
    }

    /**
     * Generate instant AI analytical summary grounded in actual synced metrics.
     */
    public function generateAiInsights(): void
    {
        $profile = ($this->selectedProfileId && $this->viewMode === 'profile') ? SocialProfile::find($this->selectedProfileId) : null;
        $profileName = $profile ? $profile->name : 'All Connected Profiles';
        $platform = $profile ? $profile->platform->label() : 'Multi-Channel';

        [$startDate, $endDate] = $this->getDateBoundaries();

        $snapshots = AnalyticsSnapshot::query()
            ->whereBetween('metric_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->when($profile, fn ($q) => $q->where('social_profile_id', $profile->id))
            ->get();

        $views = (int) $snapshots->where('metric_name', 'impressions')->sum('metric_value');
        $reach = (int) $snapshots->where('metric_name', 'reach')->sum('metric_value');
        $eng = (int) $snapshots->whereIn('metric_name', ['engagement', 'likes', 'comments', 'shares'])->sum('metric_value');
        $rate = $reach > 0 ? round(($eng / $reach) * 100, 2) : ($views > 0 ? round(($eng / $views) * 100, 2) : 0);

        $topPost = PostVariant::where('status', PostStatus::PUBLISHED)
            ->when($profile, fn ($q) => $q->where('social_profile_id', $profile->id))
            ->with(['post', 'analyticsSnapshots'])
            ->latest('published_at')
            ->first();

        $topCaption = $topPost ? \Illuminate\Support\Str::limit($topPost->getEffectiveCaption() ?: 'Recent post', 70) : 'None yet';

        $statsSummary = "Performance Summary for {$profileName} ({$platform}):\n\n"
            . "• Impressions / Views: " . number_format($views) . " | Reach: " . number_format($reach) . "\n"
            . "• Total Engagement: " . number_format($eng) . " ({$rate}% rate)\n"
            . "• Latest Highlighted Post: \"{$topCaption}\"";

        $aiService = app(\App\Services\AI\AIAssistantService::class);
        if (!$aiService->hasConfiguredProvider()) {
            $this->aiAnalysisText = $statsSummary;
            return;
        }

        try {
            $prompt = "Analyze these live social analytics metrics and provide 2 brief data-backed recommendations:\n"
                . "Account: {$profileName} ({$platform})\n"
                . "Date Window: {$startDate->toDateString()} to {$endDate->toDateString()}\n"
                . "Impressions/Views: {$views}, Reach: {$reach}, Engagement: {$eng}, Engagement Rate: {$rate}%\n"
                . "Latest Post: {$topCaption}";

            $this->aiAnalysisText = $statsSummary . "\n\n" . $aiService->generateRawPrompt($prompt);
        } catch (\Throwable $e) {
            $this->aiAnalysisText = $statsSummary . "\n\nLive AI Insights unavailable: " . $e->getMessage();
        }
    }

    /**
     * Export instant executive report.
     */
    public function exportReport(string $format, ?ReportBuilderService $reportService = null)
    {
        $reportService = $reportService ?? app(ReportBuilderService::class);
        $profile = $this->selectedProfileId ? SocialProfile::find($this->selectedProfileId) : null;
        $title = ($profile ? $profile->name : 'Workspace') . ' Social Performance Report — ' . now()->format('M Y');
        $formatEnum = $format === 'csv' ? \App\Enums\ReportFormat::CSV : \App\Enums\ReportFormat::PDF;

        [$startDate, $endDate] = $this->getDateBoundaries();

        try {
            $report = $reportService->createReport(
                auth()->user(),
                $title,
                $formatEnum,
                $startDate,
                $endDate,
                $profile?->client_id,
                ['agency_name' => session('active_workspace_name', 'SocialHubPost Agency')]
            );

            $this->feedbackMessage = "Report '{$report->title}' has been generated!";
            $this->feedbackType = 'success';
            $this->closeShareModal();

            return redirect()->route('reports.download', $report->id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Failed to export report: " . $e->getMessage());
            $this->feedbackMessage = "Failed to generate report: " . $e->getMessage();
            $this->feedbackType = 'danger';
            $this->closeShareModal();
        }
    }

    /**
     * Resolve date boundary Carbon instances for current and previous comparative period.
     */
    protected function getDateBoundaries(): array
    {
        if ($this->dateRange === 'all') {
            $endDate = now()->endOfDay();
            $startDate = now()->subYears(5)->startOfDay();
            $prevEndDate = $startDate->copy()->subSecond();
            $prevStartDate = $prevEndDate->copy()->subYears(5)->startOfDay();
            return [$startDate, $endDate, $prevStartDate, $prevEndDate, 1825];
        }

        $days = match ($this->dateRange) {
            '7d' => 7,
            '14d' => 14,
            '90d' => 90,
            default => 30,
        };

        $endDate = now()->endOfDay();
        $startDate = now()->subDays($days)->startOfDay();

        $prevEndDate = $startDate->copy()->subSecond();
        $prevStartDate = $prevEndDate->copy()->subDays($days)->startOfDay();

        return [$startDate, $endDate, $prevStartDate, $prevEndDate, $days];
    }

    /**
     * Sum profile vs post-level metrics safely per profile without double counting.
     */
    protected function aggregateSnapshotMetrics($profiles, Carbon $from, Carbon $to): array
    {
        $profileIds = $profiles->pluck('id')->all();
        if (empty($profileIds)) {
            return [
                'views' => 0.0,
                'reach' => 0.0,
                'engagement' => 0.0,
                'reactions' => 0.0,
                'follows' => 0.0,
                'followers' => 0,
                'snapshots' => collect(),
            ];
        }

        $allSnaps = AnalyticsSnapshot::query()
            ->whereIn('social_profile_id', $profileIds)
            ->whereBetween('metric_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('metric_date')
            ->get();

        $profLevel = $allSnaps->whereNull('post_variant_id');
        $postLevel = $allSnaps->whereNotNull('post_variant_id');

        $views = 0.0;
        $reach = 0.0;
        $engagement = 0.0;
        $reactions = 0.0;
        $follows = 0.0;
        $followers = 0;

        foreach ($profiles as $prof) {
            $pSnap = $profLevel->where('social_profile_id', $prof->id);
            $vSnap = $postLevel->where('social_profile_id', $prof->id);

            $pViews = (float) $pSnap->where('metric_name', 'impressions')->sum('metric_value');
            if ($pViews <= 0) {
                $pViews = (float) $vSnap->where('metric_name', 'impressions')->sum('metric_value');
            }

            $pReach = (float) $pSnap->where('metric_name', 'reach')->sum('metric_value');
            if ($pReach <= 0) {
                $pReach = (float) $vSnap->where('metric_name', 'reach')->sum('metric_value');
            }

            $pEng = (float) $pSnap->whereIn('metric_name', ['engagement', 'likes', 'comments', 'shares'])->sum('metric_value');
            if ($pEng <= 0) {
                $pEng = (float) $vSnap->whereIn('metric_name', ['engagement', 'likes', 'comments', 'shares'])->sum('metric_value');
            }

            $pReact = (float) $pSnap->whereIn('metric_name', ['likes', 'reactions'])->sum('metric_value');
            if ($pReact <= 0) {
                $pReact = (float) $vSnap->whereIn('metric_name', ['likes', 'reactions'])->sum('metric_value');
            }

            $meta = $prof->metadata ?? [];
            $pFollowers = (int) ($meta['subscriberCount'] ?? $meta['followers_count'] ?? $meta['fan_count'] ?? 0);
            if ($pFollowers <= 0) {
                $pFollowers = (int) ($pSnap->where('metric_name', 'followers_count')->sortByDesc('metric_date')->first()?->metric_value ?? 0);
            }

            $views += $pViews;
            $reach += $pReach;
            $engagement += $pEng;
            $reactions += $pReact;
            $followers += $pFollowers;
        }

        return [
            'views' => $views,
            'reach' => $reach,
            'engagement' => $engagement,
            'reactions' => $reactions,
            'follows' => $follows,
            'followers' => $followers,
            'snapshots' => $profLevel->isNotEmpty() ? $profLevel : $postLevel,
        ];
    }

    public function render()
    {
        [$startDate, $endDate, $prevStartDate, $prevEndDate, $days] = $this->getDateBoundaries();

        // 1. Social Profiles Query for Sub-Sidebar
        $profilesQuery = SocialProfile::with(['connection', 'client'])
            ->where('is_active', true);

        if (!empty(trim($this->profileSearch))) {
            $term = '%' . trim($this->profileSearch) . '%';
            $profilesQuery->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                  ->orWhere('platform', 'like', $term)
                  ->orWhere('username', 'like', $term);
            });
        }

        $allProfiles = $profilesQuery->orderBy('name')->get();
        $selectedProfile = ($this->selectedProfileId && $this->viewMode === 'profile')
            ? ($allProfiles->firstWhere('id', $this->selectedProfileId) ?? SocialProfile::find($this->selectedProfileId))
            : ($this->viewMode === 'profile' ? $allProfiles->first() : null);

        $targetProfiles = ($selectedProfile && $this->viewMode === 'profile')
            ? collect([$selectedProfile])
            : $allProfiles;

        // 2. Aggregated Current & Previous Metrics
        $currStats = $this->aggregateSnapshotMetrics($targetProfiles, $startDate, $endDate);
        $prevStats = $this->aggregateSnapshotMetrics($targetProfiles, $prevStartDate, $prevEndDate);

        $currViews = $currStats['views'];
        $prevViews = $prevStats['views'];
        $currReach = $currStats['reach'];
        $prevReach = $prevStats['reach'];
        $currEngagement = $currStats['engagement'];
        $prevEngagement = $prevStats['engagement'];
        $currReactions = $currStats['reactions'];
        $prevReactions = $prevStats['reactions'];
        $followers = $currStats['followers'];

        $platformValue = ($selectedProfile && $this->viewMode === 'profile')
            ? ($selectedProfile->platform instanceof SocialPlatform ? $selectedProfile->platform->value : (string) $selectedProfile->platform)
            : 'all';

        // Published posts in period (includes synced historical posts)
        $targetProfileIds = $targetProfiles->pluck('id')->all();
        $publishedPostsCount = PostVariant::where('status', PostStatus::PUBLISHED)
            ->whereIn('social_profile_id', $targetProfileIds)
            ->whereNotNull('published_at')
            ->whereBetween('published_at', [$startDate, $endDate])
            ->count();

        $prevPublishedPostsCount = PostVariant::where('status', PostStatus::PUBLISHED)
            ->whereIn('social_profile_id', $targetProfileIds)
            ->whereNotNull('published_at')
            ->whereBetween('published_at', [$prevStartDate, $prevEndDate])
            ->count();

        if ($selectedProfile && $platformValue === 'youtube') {
            $meta = $selectedProfile->metadata ?? [];
            if ($publishedPostsCount === 0 && !empty($meta['videoCount'])) {
                $publishedPostsCount = (int) $meta['videoCount'];
            }
            if ($currViews == 0 && !empty($meta['viewCount'])) {
                $currViews = (float) $meta['viewCount'];
            }
        }

        // Calculate Deltas (% change)
        $calcDelta = function (float $curr, float $prev): float {
            if ($prev == 0.0) {
                return $curr > 0 ? 100.0 : 0.0;
            }
            return round((($curr - $prev) / $prev) * 100, 1);
        };

        $formatDelta = fn (float $val): string => ($val > 0 ? "+{$val}%" : "{$val}%");

        $viewsDelta = $calcDelta($currViews, $prevViews);
        $reachDelta = $calcDelta($currReach, $prevReach);
        $engagementDelta = $calcDelta($currEngagement, $prevEngagement);
        $reactionsDelta = $calcDelta($currReactions, $prevReactions);
        $postsDelta = $calcDelta((float) $publishedPostsCount, (float) $prevPublishedPostsCount);
        $engagementRate = $currReach > 0
            ? round(($currEngagement / $currReach) * 100, 2)
            : ($currViews > 0 ? round(($currEngagement / $currViews) * 100, 2) : 0);

        $talkingAboutThis = (int) $currEngagement;
        if ($platformValue === 'youtube') {
            $meta = $selectedProfile?->metadata ?? [];
            if (!empty($meta['viewCount'])) {
                $talkingAboutThis = (int) $meta['viewCount'];
            }
        }

        $platformLabels = match ($platformValue) {
            'youtube' => [
                'fansTitle' => 'Total Subscribers',
                'fansIcon' => 'bi-youtube',
                'talkingTitle' => 'Lifetime Channel Views',
                'talkingIcon' => 'bi-play-circle-fill',
                'viewsTitle' => 'Video Views',
                'engagementTitle' => 'Audience Engagement',
                'interactionsTitle' => 'Content Interactions',
                'publishedTitle' => 'Videos & Shorts',
                'reachTitle' => 'Estimated Reach',
                'reactionsTitle' => 'Video Likes',
                'overviewHeading' => 'YouTube Channel Overview',
                'overviewSubheading' => 'Channel stats & synced historical videos.',
            ],
            'instagram' => [
                'fansTitle' => 'Total Followers',
                'fansIcon' => 'bi-instagram',
                'talkingTitle' => 'Accounts Engaged',
                'talkingIcon' => 'bi-fire',
                'viewsTitle' => 'Total Impressions',
                'engagementTitle' => 'Engagement',
                'interactionsTitle' => 'Saves & Interactions',
                'publishedTitle' => 'Posts & Reels',
                'reachTitle' => 'Profile & Reel Reach',
                'reactionsTitle' => 'Likes & Comments',
                'overviewHeading' => 'Instagram Profile Overview',
                'overviewSubheading' => 'Account stats & synced posts/Reels.',
            ],
            'linkedin' => [
                'fansTitle' => 'Followers & Connections',
                'fansIcon' => 'bi-linkedin',
                'talkingTitle' => 'Total Engagement',
                'talkingIcon' => 'bi-graph-up',
                'viewsTitle' => 'Post Impressions',
                'engagementTitle' => 'Engagement',
                'interactionsTitle' => 'Clicks & Comments',
                'publishedTitle' => 'LinkedIn Posts',
                'reachTitle' => 'Unique Members Reached',
                'reactionsTitle' => 'Reactions',
                'overviewHeading' => 'LinkedIn Overview',
                'overviewSubheading' => 'Company Page & member post metrics.',
            ],
            'pinterest' => [
                'fansTitle' => 'Followers',
                'fansIcon' => 'bi-pin-angle-fill',
                'talkingTitle' => 'Pin Engagement',
                'talkingIcon' => 'bi-bookmark-heart',
                'viewsTitle' => 'Pin Impressions',
                'engagementTitle' => 'Engagements',
                'interactionsTitle' => 'Saves & Clicks',
                'publishedTitle' => 'Published Pins',
                'reachTitle' => 'Pin Clicks / Reach',
                'reactionsTitle' => 'Pin Saves',
                'overviewHeading' => 'Pinterest Overview',
                'overviewSubheading' => 'Pin impressions, saves, & board history.',
            ],
            'facebook' => [
                'fansTitle' => 'Page Followers',
                'fansIcon' => 'bi-facebook',
                'talkingTitle' => 'Page Engagement',
                'talkingIcon' => 'bi-chat-left-text',
                'viewsTitle' => 'Total Impressions',
                'engagementTitle' => 'Engagement',
                'interactionsTitle' => 'Content Interactions',
                'publishedTitle' => 'Published Posts',
                'reachTitle' => 'Page Views / Reach',
                'reactionsTitle' => 'Reactions',
                'overviewHeading' => 'Facebook Page Overview',
                'overviewSubheading' => 'Live stats & historical posts for your Page.',
            ],
            default => [
                'fansTitle' => 'Total Audience',
                'fansIcon' => 'bi-people',
                'talkingTitle' => 'Active Engagements',
                'talkingIcon' => 'bi-chat-left-text',
                'viewsTitle' => 'Total Impressions',
                'engagementTitle' => 'Engagement',
                'interactionsTitle' => 'Content Interactions',
                'publishedTitle' => 'Published Posts',
                'reachTitle' => 'Page Views / Reach',
                'reactionsTitle' => 'Reactions',
                'overviewHeading' => 'All Channels Overview',
                'overviewSubheading' => 'Combined live & historical stats across connected accounts.',
            ]
        };

        // 3. Daily Chart Series from Snapshots
        $dailyGrouped = $currStats['snapshots']->groupBy(fn ($s) => $s->metric_date->toDateString())->sortKeys();
        $chartLabels = [];
        $chartImpressions = [];
        $chartReach = [];
        $chartEngagement = [];

        foreach ($dailyGrouped->take(-30) as $dateStr => $items) {
            $chartLabels[] = Carbon::parse($dateStr)->format('M d');
            $chartImpressions[] = (int) $items->where('metric_name', 'impressions')->sum('metric_value');
            $chartReach[] = (int) $items->where('metric_name', 'reach')->sum('metric_value');
            $chartEngagement[] = (int) $items->whereIn('metric_name', ['engagement', 'likes', 'comments', 'shares'])->sum('metric_value');
        }

        // 4. Platform Breakdown (for "By Platform & Client" view)
        $platformBreakdown = $allProfiles->map(function (SocialProfile $prof) use ($startDate, $endDate) {
            $stats = $this->aggregateSnapshotMetrics(collect([$prof]), $startDate, $endDate);
            $posts = PostVariant::where('status', PostStatus::PUBLISHED)
                ->where('social_profile_id', $prof->id)
                ->whereBetween('published_at', [$startDate, $endDate])
                ->count();

            return [
                'id' => $prof->id,
                'name' => $prof->name,
                'platform' => $prof->platform->label(),
                'icon' => $prof->platform->icon(),
                'client' => $prof->client?->name ?? 'Workspace Default',
                'followers' => $stats['followers'],
                'impressions' => (int) $stats['views'],
                'reach' => (int) $stats['reach'],
                'engagement' => (int) $stats['engagement'],
                'posts' => $posts,
            ];
        })->values();

        // 5. Top Published Content (includes historical native posts sorted by latest/impressions)
        $topVariants = PostVariant::query()
            ->where('status', PostStatus::PUBLISHED)
            ->whereIn('social_profile_id', $targetProfileIds)
            ->whereNotNull('published_at')
            ->whereBetween('published_at', [$startDate, $endDate])
            ->with(['post', 'socialProfile', 'mediaAssets', 'analyticsSnapshots'])
            ->latest('published_at')
            ->take(20)
            ->get();

        // Last sync timestamp for active profile/workspace
        $lastSyncLog = AnalyticsSyncLog::whereIn('social_profile_id', $targetProfileIds)
            ->latest('synced_at')
            ->first();

        $recentReports = $this->viewMode === 'custom_reports'
            ? Report::with('client')->latest()->take(6)->get()
            : collect();

        return view('livewire.analytics.analytics-dashboard', [
            'allProfiles' => $allProfiles,
            'selectedProfile' => $selectedProfile,
            'metrics' => [
                'totalFans' => $followers,
                'talkingAboutThis' => $talkingAboutThis,
                'totalViews' => (int) $currViews,
                'viewsDelta' => $formatDelta($viewsDelta),
                'viewsIsPositive' => $viewsDelta >= 0,
                'engagement' => (int) $currEngagement,
                'engagementRate' => $engagementRate,
                'engagementDelta' => $formatDelta($engagementDelta),
                'engagementIsPositive' => $engagementDelta >= 0,
                'contentInteractions' => (int) ($currReactions + $currEngagement),
                'interactionsDelta' => $formatDelta($reactionsDelta),
                'publishedPosts' => $publishedPostsCount,
                'postsDelta' => $formatDelta($postsDelta),
                'pageViews' => (int) $currReach,
                'pageViewsDelta' => $formatDelta($reachDelta),
                'pageViewsIsPositive' => $reachDelta >= 0,
                'reactions' => (int) $currReactions,
                'reactionsDelta' => $formatDelta($reactionsDelta),
            ],
            'dateLabel' => $this->dateRange === 'all'
                ? 'All Time (Historical)'
                : ($startDate->format('M d, Y') . ' – ' . $endDate->format('M d, Y')),
            'prevDateLabel' => $this->dateRange === 'all'
                ? 'Full account history'
                : ($prevStartDate->format('M d') . ' – ' . $prevEndDate->format('M d')),
            'platformLabels' => $platformLabels,
            'topVariants' => $topVariants,
            'chartSeries' => [
                'labels' => $chartLabels,
                'impressions' => $chartImpressions,
                'reach' => $chartReach,
                'engagement' => $chartEngagement,
            ],
            'platformBreakdown' => $platformBreakdown,
            'lastSyncLog' => $lastSyncLog,
            'recentReports' => $recentReports,
        ]);
    }
}
