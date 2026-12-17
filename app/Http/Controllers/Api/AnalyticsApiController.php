<?php

namespace App\Http\Controllers\Api;

use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Jobs\Analytics\SyncProfileAnalyticsJob;
use App\Models\AnalyticsSnapshot;
use App\Models\AnalyticsSyncLog;
use App\Models\PostVariant;
use App\Models\SocialProfile;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalyticsApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $range = (string) $request->query('date_range', '30d');
        $profileId = $request->query('profile_id');

        [$startDate, $endDate, $prevStartDate, $prevEndDate] = $this->resolveBoundaries($range);

        $allProfiles = SocialProfile::with(['connection', 'client'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $selectedProfile = $profileId ? $allProfiles->firstWhere('id', (int) $profileId) : null;
        $targetProfiles = $selectedProfile ? collect([$selectedProfile]) : $allProfiles;

        SyncProfileAnalyticsJob::syncStaleProfiles($targetProfiles);

        $curr = $this->aggregateSnapshots($targetProfiles, $startDate, $endDate);
        $prev = $this->aggregateSnapshots($targetProfiles, $prevStartDate, $prevEndDate);

        $targetIds = $targetProfiles->pluck('id')->all();
        $publishedPosts = PostVariant::where('status', PostStatus::PUBLISHED)
            ->whereIn('social_profile_id', $targetIds)
            ->whereNotNull('published_at')
            ->whereBetween('published_at', [$startDate, $endDate])
            ->count();

        $calcDelta = function (float $currVal, float $prevVal): float {
            if ($prevVal == 0.0) {
                return $currVal > 0 ? 100.0 : 0.0;
            }
            return round((($currVal - $prevVal) / $prevVal) * 100, 1);
        };

        $engagementRate = $curr['reach'] > 0
            ? round(($curr['engagement'] / $curr['reach']) * 100, 2)
            : ($curr['views'] > 0 ? round(($curr['engagement'] / $curr['views']) * 100, 2) : 0.0);

        $dailyGrouped = $curr['snapshots']->groupBy(fn ($s) => $s->metric_date->toDateString())->sortKeys();
        $dailySeries = [];
        foreach ($dailyGrouped->take(-14) as $dateStr => $items) {
            $dailySeries[] = [
                'date' => $dateStr,
                'label' => Carbon::parse($dateStr)->format('d M'),
                'impressions' => (int) $items->where('metric_name', 'impressions')->sum('metric_value'),
                'reach' => (int) $items->where('metric_name', 'reach')->sum('metric_value'),
                'engagement' => (int) $items->whereIn('metric_name', ['engagement', 'likes', 'comments', 'shares'])->sum('metric_value'),
            ];
        }

        $channelBreakdown = $allProfiles->map(function (SocialProfile $prof) use ($startDate, $endDate) {
            $stats = $this->aggregateSnapshots(collect([$prof]), $startDate, $endDate);
            $posts = PostVariant::where('status', PostStatus::PUBLISHED)
                ->where('social_profile_id', $prof->id)
                ->whereBetween('published_at', [$startDate, $endDate])
                ->count();

            return [
                'id' => $prof->id,
                'name' => $prof->name,
                'platform' => $prof->platform->value,
                'platform_label' => $prof->platform->label(),
                'followers' => $stats['followers'],
                'impressions' => (int) $stats['views'],
                'reach' => (int) $stats['reach'],
                'engagement' => (int) $stats['engagement'],
                'posts' => $posts,
            ];
        })->values();

        $topPosts = PostVariant::where('status', PostStatus::PUBLISHED)
            ->whereIn('social_profile_id', $targetIds)
            ->whereNotNull('published_at')
            ->whereBetween('published_at', [$startDate, $endDate])
            ->with(['post', 'socialProfile', 'analyticsSnapshots'])
            ->latest('published_at')
            ->take(10)
            ->get()
            ->map(function (PostVariant $v) {
                $snaps = $v->analyticsSnapshots;
                return [
                    'id' => $v->id,
                    'caption' => $v->getEffectiveCaption(),
                    'published_at' => $v->published_at?->toIso8601String(),
                    'platform' => $v->socialProfile?->platform?->value,
                    'profile_name' => $v->socialProfile?->name,
                    'impressions' => (int) $snaps->where('metric_name', 'impressions')->sum('metric_value'),
                    'likes' => (int) $snaps->where('metric_name', 'likes')->sum('metric_value'),
                    'comments' => (int) $snaps->where('metric_name', 'comments')->sum('metric_value'),
                ];
            })->values();

        $lastSync = AnalyticsSyncLog::whereIn('social_profile_id', $targetIds)->latest('synced_at')->first();

        return response()->json([
            'date_range' => $range,
            'date_label' => $range === 'all' ? 'All Time' : ($startDate->format('M d, Y') . ' – ' . $endDate->format('M d, Y')),
            'kpis' => [
                'followers' => $curr['followers'],
                'impressions' => (int) $curr['views'],
                'impressions_delta' => $calcDelta($curr['views'], $prev['views']),
                'reach' => (int) $curr['reach'],
                'reach_delta' => $calcDelta($curr['reach'], $prev['reach']),
                'engagement' => (int) $curr['engagement'],
                'engagement_delta' => $calcDelta($curr['engagement'], $prev['engagement']),
                'engagement_rate' => $engagementRate,
                'published_posts' => $publishedPosts,
            ],
            'daily_series' => $dailySeries,
            'channels' => $channelBreakdown,
            'top_posts' => $topPosts,
            'last_sync' => $lastSync ? [
                'status' => $lastSync->status,
                'records_ingested' => (int) $lastSync->records_ingested,
                'synced_at' => $lastSync->synced_at?->toIso8601String(),
            ] : null,
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $profileId = $request->input('profile_id');
        $query = SocialProfile::where('is_active', true);
        if ($profileId) {
            $query->where('id', (int) $profileId);
        }

        $profiles = $query->get();
        $startDate = now()->subDays(90)->toDateString();
        $endDate = now()->toDateString();
        $totalRecords = 0;

        foreach ($profiles as $profile) {
            try {
                SyncProfileAnalyticsJob::dispatchSync($profile->id, $startDate, $endDate);
                $log = AnalyticsSyncLog::where('social_profile_id', $profile->id)->latest('id')->first();
                $totalRecords += (int) ($log?->records_ingested ?? 0);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('API SyncProfileAnalytics error: ' . $e->getMessage());
            }
        }

        return response()->json([
            'message' => "Synced {$totalRecords} metric records across {$profiles->count()} active channel(s).",
            'records_synced' => $totalRecords,
            'profiles_count' => $profiles->count(),
        ]);
    }

    private function resolveBoundaries(string $range): array
    {
        if ($range === 'all') {
            $end = now()->endOfDay();
            $start = now()->subYears(5)->startOfDay();
            $prevEnd = $start->copy()->subSecond();
            $prevStart = $prevEnd->copy()->subYears(5)->startOfDay();
            return [$start, $end, $prevStart, $prevEnd];
        }

        $days = match ($range) {
            '7d' => 7,
            '14d' => 14,
            '90d' => 90,
            default => 30,
        };

        $end = now()->endOfDay();
        $start = now()->subDays($days)->startOfDay();
        $prevEnd = $start->copy()->subSecond();
        $prevStart = $prevEnd->copy()->subDays($days)->startOfDay();

        return [$start, $end, $prevStart, $prevEnd];
    }

    private function aggregateSnapshots($profiles, Carbon $from, Carbon $to): array
    {
        $ids = $profiles->pluck('id')->all();
        if (empty($ids)) {
            return ['views' => 0.0, 'reach' => 0.0, 'engagement' => 0.0, 'followers' => 0, 'snapshots' => collect()];
        }

        $all = AnalyticsSnapshot::whereIn('social_profile_id', $ids)
            ->whereBetween('metric_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('metric_date')
            ->get();

        $profLevel = $all->whereNull('post_variant_id');
        $postLevel = $all->whereNotNull('post_variant_id');

        $views = 0.0;
        $reach = 0.0;
        $engagement = 0.0;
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

            $meta = $prof->metadata ?? [];
            $pFollowers = (int) ($meta['subscriberCount'] ?? $meta['followers_count'] ?? $meta['fan_count'] ?? 0);
            if ($pFollowers <= 0) {
                $pFollowers = (int) ($pSnap->where('metric_name', 'followers_count')->sortByDesc('metric_date')->first()?->metric_value ?? 0);
            }

            $views += $pViews;
            $reach += $pReach;
            $engagement += $pEng;
            $followers += $pFollowers;
        }

        return [
            'views' => $views,
            'reach' => $reach,
            'engagement' => $engagement,
            'followers' => $followers,
            'snapshots' => $profLevel->isNotEmpty() ? $profLevel : $postLevel,
        ];
    }
}

