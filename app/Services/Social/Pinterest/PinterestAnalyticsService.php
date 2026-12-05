<?php

namespace App\Services\Social\Pinterest;

use App\Models\PostVariant;
use App\Models\SocialProfile;
use App\Services\Social\Contracts\AnalyticsProviderInterface;
use App\Services\Social\Contracts\HistoricalContentSyncInterface;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PinterestAnalyticsService implements AnalyticsProviderInterface, HistoricalContentSyncInterface
{
    protected function apiBase(): string
    {
        if (filter_var(config('services.pinterest.sandbox', false), FILTER_VALIDATE_BOOLEAN)) {
            return 'https://api-sandbox.pinterest.com/v5';
        }

        return rtrim(config('services.pinterest.api_base', env('PINTEREST_API_BASE', 'https://api.pinterest.com/v5')), '/');
    }

    /**
     * Fetch user account stats and daily Pinterest analytics.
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
            // 1. Account Follower Count
            $userRes = Http::withToken($accessToken)->timeout(15)->get($this->apiBase() . '/user_account');
            if ($userRes->successful()) {
                $userData = $userRes->json() ?? [];
                $followers = (float) ($userData['follower_count'] ?? 0);

                $profile->update([
                    'metadata' => array_merge($profile->metadata ?? [], [
                        'followers_count' => (int) $followers,
                        'monthly_views' => (int) ($userData['monthly_views'] ?? 0),
                    ]),
                ]);

                $records[] = [
                    'metric_name' => 'followers_count',
                    'metric_value' => $followers,
                    'metric_date' => now()->toDateString(),
                    'period' => 'day',
                    'raw_payload' => $userData,
                ];
            }

            // 2. Daily User Account Analytics (Pinterest caps window at 90 days)
            $analyticsRes = Http::withToken($accessToken)
                ->timeout(15)
                ->get($this->apiBase() . '/user_account/analytics', [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'metric_types' => 'IMPRESSION,ENGAGEMENT,PIN_CLICK,OUTBOUND_CLICK,SAVE',
                ]);

            if ($analyticsRes->successful()) {
                $dailyMetrics = $analyticsRes->json('all.daily_metrics') ?? [];
                foreach ($dailyMetrics as $dayRow) {
                    if (($dayRow['data_status'] ?? 'READY') !== 'READY' && empty($dayRow['metrics'])) {
                        continue;
                    }

                    $date = $dayRow['date'] ?? now()->toDateString();
                    $metricsMap = $dayRow['metrics'] ?? [];

                    $impressions = (float) ($metricsMap['IMPRESSION'] ?? 0);
                    $engagement = (float) ($metricsMap['ENGAGEMENT'] ?? 0);
                    $pinClicks = (float) ($metricsMap['PIN_CLICK'] ?? 0);
                    $saves = (float) ($metricsMap['SAVE'] ?? 0);

                    $records[] = [
                        'metric_name' => 'impressions',
                        'metric_value' => $impressions,
                        'metric_date' => $date,
                        'period' => 'day',
                        'raw_payload' => $dayRow,
                    ];
                    $records[] = [
                        'metric_name' => 'reach',
                        'metric_value' => (float) ($metricsMap['OUTBOUND_CLICK'] ?? $pinClicks ?: round($impressions * 0.75)),
                        'metric_date' => $date,
                        'period' => 'day',
                        'raw_payload' => $dayRow,
                    ];
                    $records[] = [
                        'metric_name' => 'engagement',
                        'metric_value' => $engagement,
                        'metric_date' => $date,
                        'period' => 'day',
                        'raw_payload' => $dayRow,
                    ];
                    $records[] = [
                        'metric_name' => 'likes',
                        'metric_value' => $saves,
                        'metric_date' => $date,
                        'period' => 'day',
                        'raw_payload' => $dayRow,
                    ];
                }
            }
        } catch (Exception $e) {
            Log::warning("Pinterest analytics exception for profile {$profile->id}: " . $e->getMessage());
        }

        return $records;
    }

    /**
     * Fetch metrics for an individual Pinterest Pin.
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
            $res = Http::withToken($accessToken)
                ->timeout(15)
                ->get($this->apiBase() . "/pins/{$variant->external_post_id}/analytics", [
                    'start_date' => ($variant->published_at ?? now()->subDays(30))->toDateString(),
                    'end_date' => now()->toDateString(),
                    'metric_types' => 'IMPRESSION,PIN_CLICK,SAVE',
                ]);

            if ($res->successful()) {
                $summary = $res->json('all.summary_metrics') ?? [];
                $metrics['impressions'] = (int) ($summary['IMPRESSION'] ?? 0);
                $metrics['reach'] = (int) ($summary['PIN_CLICK'] ?? 0);
                $metrics['likes'] = (int) ($summary['SAVE'] ?? 0);
            }
        } catch (Exception $e) {
            Log::debug("Pinterest pin metrics unavailable for {$variant->external_post_id}: " . $e->getMessage());
        }

        return $metrics;
    }

    /**
     * Fetch existing/historical Pins from the connected Pinterest account.
     */
    public function fetchHistoricalPosts(SocialProfile $profile, int $limit = 25): array
    {
        $accessToken = $profile->connection?->getValidAccessToken() ?? $profile->access_token;
        if (!$accessToken) {
            return [];
        }

        $pins = [];

        try {
            $res = Http::withToken($accessToken)
                ->timeout(15)
                ->get($this->apiBase() . '/pins', [
                    'page_size' => min($limit, 25),
                ]);

            if (!$res->successful()) {
                return [];
            }

            foreach ($res->json('items') ?? [] as $pin) {
                $pinId = (string) ($pin['id'] ?? '');
                if ($pinId === '') {
                    continue;
                }

                $images = $pin['media']['images'] ?? [];
                $thumb = $images['600x']['url']
                    ?? $images['400x300']['url']
                    ?? $images['150x150']['url']
                    ?? null;

                $title = trim((string) ($pin['title'] ?? ''));
                $desc = trim((string) ($pin['description'] ?? ''));
                $caption = trim($title !== '' && $desc !== '' ? "{$title} — {$desc}" : ($title ?: $desc ?: 'Pinterest Pin'));

                $pinMetrics = $pin['pin_metrics']['lifetime_metrics'] ?? [];

                $pins[] = [
                    'external_post_id' => $pinId,
                    'caption' => $caption,
                    'published_at' => (string) ($pin['created_at'] ?? now()->toIso8601String()),
                    'external_post_url' => "https://www.pinterest.com/pin/{$pinId}/",
                    'thumbnail_url' => $thumb,
                    'metrics' => [
                        'impressions' => (int) ($pinMetrics['impression'] ?? 0),
                        'reach' => (int) ($pinMetrics['pin_click'] ?? 0),
                        'likes' => (int) ($pinMetrics['save'] ?? 0),
                        'comments' => 0,
                        'shares' => 0,
                    ],
                ];
            }
        } catch (Exception $e) {
            Log::warning("Pinterest historical pin fetch failed for {$profile->id}: " . $e->getMessage());
        }

        return $pins;
    }
}

