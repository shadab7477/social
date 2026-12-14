<?php

namespace App\Services\Social\LinkedIn;

use App\Models\PostVariant;
use App\Models\SocialProfile;
use App\Services\Social\Contracts\AnalyticsProviderInterface;
use App\Services\Social\Contracts\HistoricalContentSyncInterface;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LinkedInAnalyticsService implements AnalyticsProviderInterface, HistoricalContentSyncInterface
{
    protected string $apiBase = 'https://api.linkedin.com/v2';
    protected string $restBase = 'https://api.linkedin.com/rest';

    protected function apiVersion(): string
    {
        return (string) (config('services.linkedin.api_version') ?: '202502');
    }

    /**
     * Fetch follower and share statistics for LinkedIn Personal Profiles or Company Pages.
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
        $authorUrn = $profile->profile_id;
        $today = now()->toDateString();

        if (!str_starts_with($authorUrn, 'urn:li:organization:')) {
            return $records;
        }

        try {
            $encodedUrn = urlencode($authorUrn);

            // 1. Organization Follower Count (Community Management API)
            $followerRes = Http::withToken($accessToken)
                ->timeout(15)
                ->get("{$this->apiBase}/networkSizes/{$encodedUrn}?edgeType=CompanyFollowedByMember");

            if ($followerRes->successful()) {
                $followers = (float) ($followerRes->json('firstDegreeSize') ?? 0);
                $profile->update([
                    'metadata' => array_merge($profile->metadata ?? [], ['followers_count' => (int) $followers]),
                ]);
                $records[] = [
                    'metric_name' => 'followers_count',
                    'metric_value' => $followers,
                    'metric_date' => $today,
                    'period' => 'day',
                    'raw_payload' => $followerRes->json(),
                ];
            }

            // 2. Organization Share Statistics
            $shareRes = Http::withToken($accessToken)
                ->timeout(15)
                ->get("{$this->apiBase}/organizationalEntityShareStatistics?q=organizationalEntity&organizationalEntity={$encodedUrn}");

            if ($shareRes->successful()) {
                $stats = $shareRes->json('elements.0.totalShareStatistics') ?? [];
                $impressions = (float) ($stats['impressionCount'] ?? 0);
                $clicks = (float) ($stats['clickCount'] ?? 0);
                $likes = (float) ($stats['likeCount'] ?? 0);
                $comments = (float) ($stats['commentCount'] ?? 0);
                $shares = (float) ($stats['shareCount'] ?? 0);

                $records[] = [
                    'metric_name' => 'impressions',
                    'metric_value' => $impressions,
                    'metric_date' => $today,
                    'period' => 'day',
                    'raw_payload' => $stats,
                ];
                if (isset($stats['uniqueImpressionsCount'])) {
                    $records[] = [
                        'metric_name' => 'reach',
                        'metric_value' => (float) $stats['uniqueImpressionsCount'],
                        'metric_date' => $today,
                        'period' => 'day',
                        'raw_payload' => $stats,
                    ];
                }
                $records[] = [
                    'metric_name' => 'engagement',
                    'metric_value' => $likes + $comments + $shares + $clicks,
                    'metric_date' => $today,
                    'period' => 'day',
                    'raw_payload' => $stats,
                ];
                $records[] = [
                    'metric_name' => 'likes',
                    'metric_value' => $likes,
                    'metric_date' => $today,
                    'period' => 'day',
                    'raw_payload' => $stats,
                ];
            }
        } catch (Exception $e) {
            Log::warning("LinkedIn analytics exception for profile {$profile->id}: " . $e->getMessage());
        }

        return $records;
    }

    /**
     * Fetch engagement counts for an individual LinkedIn post URN.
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
            $encodedPostUrn = urlencode($variant->external_post_id);
            $res = Http::withToken($accessToken)
                ->timeout(15)
                ->get("{$this->apiBase}/socialActions/{$encodedPostUrn}");

            if ($res->successful()) {
                $data = $res->json() ?? [];
                $metrics['likes'] = (int) ($data['likesSummary']['totalLikes'] ?? 0);
                $metrics['comments'] = (int) ($data['commentsSummary']['totalFirstLevelComments'] ?? 0);
            }
        } catch (Exception $e) {
            Log::debug("LinkedIn post metrics unavailable for {$variant->external_post_id}: " . $e->getMessage());
        }

        return $metrics;
    }

    /**
     * Import historical LinkedIn posts when read scope is available on the token.
     */
    public function fetchHistoricalPosts(SocialProfile $profile, int $limit = 25): array
    {
        $accessToken = $profile->connection?->getValidAccessToken() ?? $profile->access_token;
        if (!$accessToken) {
            return [];
        }

        $authorUrn = $profile->profile_id;
        $posts = [];

        try {
            $res = Http::withToken($accessToken)
                ->withHeaders([
                    'LinkedIn-Version' => $this->apiVersion(),
                    'X-Restli-Protocol-Version' => '2.0.0',
                ])
                ->timeout(15)
                ->get("{$this->restBase}/posts", [
                    'author' => $authorUrn,
                    'q' => 'author',
                    'count' => min($limit, 25),
                ]);

            if (!$res->successful()) {
                return [];
            }

            foreach ($res->json('elements') ?? [] as $item) {
                $postId = (string) ($item['id'] ?? '');
                if ($postId === '') {
                    continue;
                }

                $createdMs = (int) ($item['createdAt'] ?? $item['publishedAt'] ?? (time() * 1000));
                $publishedAt = date('c', (int) floor($createdMs / 1000));

                $posts[] = [
                    'external_post_id' => $postId,
                    'caption' => (string) ($item['commentary'] ?? 'LinkedIn Update'),
                    'published_at' => $publishedAt,
                    'external_post_url' => "https://www.linkedin.com/feed/update/{$postId}",
                    'thumbnail_url' => null,
                    'metrics' => [
                        'impressions' => 0,
                        'reach' => 0,
                        'likes' => 0,
                        'comments' => 0,
                        'shares' => 0,
                    ],
                ];
            }
        } catch (Exception $e) {
            Log::debug("LinkedIn historical post sync skipped for {$profile->id}: " . $e->getMessage());
        }

        return $posts;
    }
}

