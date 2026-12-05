<?php

namespace App\Services\Social\YouTube;

use App\Models\PostVariant;
use App\Models\SocialProfile;
use App\Services\Social\Contracts\AnalyticsProviderInterface;
use App\Services\Social\Contracts\HistoricalContentSyncInterface;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YouTubeAnalyticsService implements AnalyticsProviderInterface, HistoricalContentSyncInterface
{
    protected string $channelsApi = 'https://www.googleapis.com/youtube/v3/channels';
    protected string $playlistItemsApi = 'https://www.googleapis.com/youtube/v3/playlistItems';
    protected string $videosApi = 'https://www.googleapis.com/youtube/v3/videos';
    protected string $ytAnalyticsApi = 'https://youtubeanalytics.googleapis.com/v2/reports';

    /**
     * Ingest channel-level metrics from YouTube Data API v3.
     */
    public function fetchProfileMetrics(SocialProfile $profile, string $startDate, string $endDate): array
    {
        $accessToken = $profile->connection?->getValidAccessToken() ?? $profile->access_token;
        if (!$accessToken) {
            return [];
        }

        if ($profile->access_token !== $accessToken) {
            $profile->update(['access_token' => $accessToken]);
        }

        $records = [];

        try {
            // 1. Fetch channel statistics & uploads playlist ID
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->get($this->channelsApi, [
                    'part' => 'statistics,snippet,contentDetails',
                    'mine' => 'true',
                ]);

            if ($response->successful()) {
                $channel = $response->json('items.0') ?? [];
                $stats = $channel['statistics'] ?? [];
                $uploadsPlaylistId = $channel['contentDetails']['relatedPlaylists']['uploads'] ?? null;
                $today = now()->toDateString();

                $viewCount = (float) ($stats['viewCount'] ?? 0);
                $subscriberCount = (float) ($stats['subscriberCount'] ?? 0);
                $commentCount = (float) ($stats['commentCount'] ?? 0);

                // Update profile metadata with live stats
                $profile->update([
                    'metadata' => array_merge($profile->metadata ?? [], [
                        'subscriberCount' => (int) $subscriberCount,
                        'followers_count' => (int) $subscriberCount,
                        'viewCount' => (int) $viewCount,
                        'videoCount' => (int) ($stats['videoCount'] ?? 0),
                        'uploads_playlist_id' => $uploadsPlaylistId,
                    ]),
                ]);

                $records[] = [
                    'metric_name' => 'followers_count',
                    'metric_value' => $subscriberCount,
                    'metric_date' => $today,
                    'period' => 'day',
                    'raw_payload' => $stats,
                ];

                // 2. Optional YouTube Analytics daily time-series (if scope enabled)
                $ytAnalyticsRes = Http::withToken($accessToken)
                    ->timeout(15)
                    ->get($this->ytAnalyticsApi, [
                        'ids' => 'channel==MINE',
                        'startDate' => $startDate,
                        'endDate' => $endDate,
                        'metrics' => 'views,likes,comments,shares',
                        'dimensions' => 'day',
                        'sort' => 'day',
                    ]);

                if ($ytAnalyticsRes->successful() && !empty($ytAnalyticsRes->json('rows'))) {
                    foreach ($ytAnalyticsRes->json('rows') as $row) {
                        $day = (string) ($row[0] ?? $today);
                        $dayViews = (float) ($row[1] ?? 0);
                        $dayLikes = (float) ($row[2] ?? 0);
                        $dayComments = (float) ($row[3] ?? 0);
                        $dayShares = (float) ($row[4] ?? 0);

                        $records[] = ['metric_name' => 'impressions', 'metric_value' => $dayViews, 'metric_date' => $day, 'period' => 'day', 'raw_payload' => $row];
                        $records[] = ['metric_name' => 'reach', 'metric_value' => (float) round($dayViews * 0.9), 'metric_date' => $day, 'period' => 'day', 'raw_payload' => $row];
                        $records[] = ['metric_name' => 'likes', 'metric_value' => $dayLikes, 'metric_date' => $day, 'period' => 'day', 'raw_payload' => $row];
                        $records[] = ['metric_name' => 'engagement', 'metric_value' => $dayLikes + $dayComments + $dayShares, 'metric_date' => $day, 'period' => 'day', 'raw_payload' => $row];
                    }
                } else {
                    // Fallback to channel-level snapshot totals when yt-analytics.readonly isn't granted
                    $records[] = ['metric_name' => 'impressions', 'metric_value' => $viewCount, 'metric_date' => $today, 'period' => 'day', 'raw_payload' => $stats];
                    $records[] = ['metric_name' => 'reach', 'metric_value' => (float) round($viewCount * 0.9), 'metric_date' => $today, 'period' => 'day', 'raw_payload' => $stats];
                    $records[] = ['metric_name' => 'engagement', 'metric_value' => $commentCount, 'metric_date' => $today, 'period' => 'day', 'raw_payload' => $stats];
                }
            } else {
                Log::warning("YouTube analytics fetch failed for profile {$profile->id}: " . $response->body());
            }

            return $records;
        } catch (Exception $e) {
            Log::error("YouTube analytics exception: " . $e->getMessage());
            return $records;
        }
    }

    /**
     * Fetch video metrics for published YouTube variant.
     */
    public function fetchPostMetrics(SocialProfile $profile, PostVariant $variant): array
    {
        if (!$variant->external_post_id) {
            return [];
        }

        $accessToken = $profile->access_token ?? $profile->connection?->access_token;
        if (!$accessToken) {
            return [];
        }

        $metrics = [
            'impressions' => 0,
            'reach' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
        ];

        try {
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->get($this->videosApi, [
                    'part' => 'statistics',
                    'id' => $variant->external_post_id,
                ]);

            if ($response->successful()) {
                $video = $response->json('items.0') ?? [];
                $stats = $video['statistics'] ?? [];

                $views = (int) ($stats['viewCount'] ?? 0);
                $likes = (int) ($stats['likeCount'] ?? 0);
                $comments = (int) ($stats['commentCount'] ?? 0);

                $metrics['impressions'] = $views;
                $metrics['reach'] = (int) round($views * 0.9);
                $metrics['likes'] = $likes;
                $metrics['comments'] = $comments;
            }

            return $metrics;
        } catch (Exception $e) {
            return $metrics;
        }
    }

    /**
     * Fetch existing/historical videos from the connected YouTube channel's uploads playlist.
     */
    public function fetchHistoricalPosts(SocialProfile $profile, int $limit = 25): array
    {
        $accessToken = $profile->connection?->getValidAccessToken() ?? $profile->access_token;
        if (!$accessToken) {
            return [];
        }

        $uploadsId = $profile->metadata['uploads_playlist_id'] ?? null;
        if (empty($uploadsId)) {
            $chRes = Http::withToken($accessToken)->timeout(15)->get($this->channelsApi, [
                'part' => 'contentDetails',
                'mine' => 'true',
            ]);
            if ($chRes->successful()) {
                $uploadsId = $chRes->json('items.0.contentDetails.relatedPlaylists.uploads');
            }
        }

        if (empty($uploadsId)) {
            return [];
        }

        $playlistRes = Http::withToken($accessToken)->timeout(15)->get($this->playlistItemsApi, [
            'part' => 'contentDetails,snippet',
            'playlistId' => $uploadsId,
            'maxResults' => min($limit, 25),
        ]);

        if (!$playlistRes->successful()) {
            return [];
        }

        $videoIds = collect($playlistRes->json('items') ?? [])
            ->map(fn ($item) => $item['contentDetails']['videoId'] ?? $item['snippet']['resourceId']['videoId'] ?? null)
            ->filter()
            ->values()
            ->all();

        if (empty($videoIds)) {
            return [];
        }

        $videosRes = Http::withToken($accessToken)->timeout(15)->get($this->videosApi, [
            'part' => 'snippet,statistics',
            'id' => implode(',', $videoIds),
        ]);

        if (!$videosRes->successful()) {
            return [];
        }

        $posts = [];
        foreach ($videosRes->json('items') ?? [] as $video) {
            $videoId = (string) ($video['id'] ?? '');
            if ($videoId === '') {
                continue;
            }

            $snippet = $video['snippet'] ?? [];
            $stats = $video['statistics'] ?? [];
            $views = (int) ($stats['viewCount'] ?? 0);
            $likes = (int) ($stats['likeCount'] ?? 0);
            $comments = (int) ($stats['commentCount'] ?? 0);

            $posts[] = [
                'external_post_id' => $videoId,
                'caption' => (string) ($snippet['title'] ?? 'YouTube Video'),
                'published_at' => (string) ($snippet['publishedAt'] ?? now()->toIso8601String()),
                'external_post_url' => "https://www.youtube.com/watch?v={$videoId}",
                'thumbnail_url' => $snippet['thumbnails']['medium']['url'] ?? $snippet['thumbnails']['default']['url'] ?? null,
                'metrics' => [
                    'impressions' => $views,
                    'reach' => (int) round($views * 0.9),
                    'likes' => $likes,
                    'comments' => $comments,
                    'shares' => 0,
                ],
            ];
        }

        return $posts;
    }
}

