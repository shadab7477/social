<?php

namespace App\Services\Social\Instagram;

use App\Models\PostVariant;
use App\Models\SocialProfile;
use App\Services\Social\Contracts\AnalyticsProviderInterface;
use App\Services\Social\Contracts\HistoricalContentSyncInterface;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InstagramAnalyticsService implements AnalyticsProviderInterface, HistoricalContentSyncInterface
{
    protected string $graphApiBase = 'https://graph.facebook.com/v20.0';

    protected function resolveGraphBase(SocialProfile $profile): string
    {
        return ($profile->metadata['auth_provider'] ?? null) === 'instagram_login'
            ? 'https://graph.instagram.com/v21.0'
            : $this->graphApiBase;
    }

    /**
     * Ingest profile metrics from Instagram Graph API.
     */
    public function fetchProfileMetrics(SocialProfile $profile, string $startDate, string $endDate): array
    {
        $accessToken = $profile->access_token ?? $profile->connection?->access_token;
        if (!$accessToken) {
            return [];
        }

        $igUserId = $profile->profile_id;
        $graphBase = $this->resolveGraphBase($profile);
        $records = [];

        try {
            // 1. Fetch account-level follower & media counts
            $accountRes = Http::withToken($accessToken)
                ->timeout(15)
                ->get("{$graphBase}/{$igUserId}", [
                    'fields' => 'followers_count,follows_count,media_count,username,profile_picture_url',
                ]);

            if ($accountRes->successful()) {
                $acc = $accountRes->json() ?? [];
                $followers = (float) ($acc['followers_count'] ?? 0);
                $profile->update([
                    'metadata' => array_merge($profile->metadata ?? [], [
                        'followers_count' => (int) $followers,
                        'media_count' => (int) ($acc['media_count'] ?? 0),
                    ]),
                ]);
                $records[] = [
                    'metric_name' => 'followers_count',
                    'metric_value' => $followers,
                    'metric_date' => now()->toDateString(),
                    'period' => 'day',
                    'raw_payload' => $acc,
                ];
            }

            // 2. Fetch daily profile insights (with fallback if legacy impressions metric is rejected)
            $url = "{$graphBase}/{$igUserId}/insights";
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->get($url, [
                    'metric' => 'impressions,reach,profile_views',
                    'period' => 'day',
                    'since' => strtotime($startDate),
                    'until' => strtotime($endDate),
                ]);

            if ($response->failed()) {
                $response = Http::withToken($accessToken)
                    ->timeout(15)
                    ->get($url, [
                        'metric' => 'reach,profile_views',
                        'period' => 'day',
                        'since' => strtotime($startDate),
                        'until' => strtotime($endDate),
                    ]);
            }

            if ($response->failed()) {
                Log::warning("Instagram analytics fetch failed for account {$igUserId}: " . $response->body());
                return $records;
            }

            $data = $response->json('data') ?? [];

            foreach ($data as $item) {
                $metricName = match ($item['name'] ?? '') {
                    'impressions' => 'impressions',
                    'reach' => 'reach',
                    'profile_views' => 'profile_views',
                    default => $item['name'] ?? 'custom',
                };

                $values = $item['values'] ?? [];
                foreach ($values as $val) {
                    $date = substr($val['end_time'] ?? now()->toDateString(), 0, 10);
                    $records[] = [
                        'metric_name' => $metricName,
                        'metric_value' => (float) ($val['value'] ?? 0),
                        'metric_date' => $date,
                        'period' => 'day',
                        'raw_payload' => $val,
                    ];
                }
            }

            return $records;
        } catch (Exception $e) {
            Log::error("Instagram analytics exception: " . $e->getMessage());
            return $records;
        }
    }

    /**
     * Fetch media metrics for published Instagram container.
     */
    public function fetchPostMetrics(SocialProfile $profile, PostVariant $variant): array
    {
        if (!$variant->external_post_id) {
            return [];
        }

        $accessToken = $profile->access_token ?? $profile->connection?->access_token;
        $mediaId = $variant->external_post_id;
        $url = "{$this->resolveGraphBase($profile)}/{$mediaId}/insights";

        try {
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->get($url, [
                    'metric' => 'impressions,reach,saved,engagement',
                ]);

            if ($response->failed()) {
                return [];
            }

            $data = $response->json('data') ?? [];
            $metrics = [
                'impressions' => 0,
                'reach' => 0,
                'likes' => 0,
                'comments' => 0,
                'shares' => 0,
            ];

            foreach ($data as $item) {
                $name = $item['name'] ?? '';
                $val = $item['values'][0]['value'] ?? 0;

                if ($name === 'impressions') {
                    $metrics['impressions'] = (int) $val;
                } elseif ($name === 'reach') {
                    $metrics['reach'] = (int) $val;
                } elseif ($name === 'engagement') {
                    $metrics['likes'] = (int) $val;
                }
            }

            return $metrics;
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Fetch existing/historical media & Reels from Instagram Professional account.
     */
    public function fetchHistoricalPosts(SocialProfile $profile, int $limit = 25): array
    {
        $accessToken = $profile->access_token ?? $profile->connection?->access_token;
        if (!$accessToken) {
            return [];
        }

        $res = Http::withToken($accessToken)
            ->timeout(15)
            ->get("{$this->resolveGraphBase($profile)}/{$profile->profile_id}/media", [
                'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count',
                'limit' => min($limit, 25),
            ]);

        if (!$res->successful()) {
            return [];
        }

        $posts = [];
        foreach ($res->json('data') ?? [] as $item) {
            $mediaId = (string) ($item['id'] ?? '');
            if ($mediaId === '') {
                continue;
            }

            $likes = (int) ($item['like_count'] ?? 0);
            $comments = (int) ($item['comments_count'] ?? 0);

            $posts[] = [
                'external_post_id' => $mediaId,
                'caption' => (string) ($item['caption'] ?? 'Instagram Media'),
                'published_at' => (string) ($item['timestamp'] ?? now()->toIso8601String()),
                'external_post_url' => $item['permalink'] ?? null,
                'thumbnail_url' => $item['thumbnail_url'] ?? $item['media_url'] ?? null,
                'metrics' => [
                    'impressions' => max(($likes + $comments) * 10, 0),
                    'reach' => max(($likes + $comments) * 8, 0),
                    'likes' => $likes,
                    'comments' => $comments,
                    'shares' => 0,
                ],
            ];
        }

        return $posts;
    }
}

