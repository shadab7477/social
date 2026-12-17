<?php

namespace App\Jobs\Analytics;

use App\Enums\PostStatus;
use App\Models\AnalyticsSnapshot;
use App\Models\AnalyticsSyncLog;
use App\Models\Post;
use App\Models\PostVariant;
use App\Models\SocialProfile;
use App\Services\Social\Contracts\HistoricalContentSyncInterface;
use App\Services\Social\Registry\SocialProviderManager;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncProfileAnalyticsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    /**
     * Automatically sync profiles that have never been synced or whose last sync
     * is older than $staleMinutes, using a short cooldown lock to prevent API storms.
     */
    public static function syncStaleProfiles(iterable $profiles, int $staleMinutes = 120, bool $forceInTests = false): int
    {
        if (app()->environment('testing') && !$forceInTests) {
            return 0;
        }

        $syncedCount = 0;
        $startDate = now()->subDays(90)->toDateString();
        $endDate = now()->toDateString();

        foreach ($profiles as $profile) {
            if (!$profile instanceof SocialProfile || !$profile->is_active) {
                continue;
            }

            $connection = $profile->relationLoaded('connection') ? $profile->connection : $profile->connection()->first();
            if (!$connection || !$connection->isPublishable()) {
                continue;
            }

            if ($staleMinutes > 0) {
                $lastLog = AnalyticsSyncLog::where('social_profile_id', $profile->id)
                    ->latest('synced_at')
                    ->first();

                if ($lastLog?->synced_at && $lastLog->synced_at->gte(now()->subMinutes($staleMinutes))) {
                    continue;
                }

                // Cooldown lock prevents repeated synchronous API calls if a provider recently errored
                if (!Cache::add("analytics_autosync_cooldown_{$profile->id}", true, now()->addMinutes(10))) {
                    continue;
                }
            }

            try {
                self::dispatchSync($profile->id, $startDate, $endDate);
                $syncedCount++;
            } catch (\Throwable $e) {
                Log::warning("Auto analytics sync skipped for profile {$profile->id}: " . $e->getMessage());
            }
        }

        return $syncedCount;
    }

    public function __construct(
        public int $profileId,
        public ?string $startDate = null,
        public ?string $endDate = null
    ) {}

    public function handle(SocialProviderManager $providerManager): void
    {
        $profile = SocialProfile::with('connection')->find($this->profileId);
        if (!$profile || !$profile->is_active || !$profile->connection?->isPublishable()) {
            return;
        }

        // Ensure fresh access token
        $profile->connection?->getValidAccessToken();

        $startDate = $this->startDate ?? now()->subDays(90)->toDateString();
        $endDate = $this->endDate ?? now()->toDateString();
        $recordsCount = 0;

        try {
            $adapter = $providerManager->getAnalyticsProvider($profile->platform);

            // 1. Ingest account-level metrics
            $profileMetrics = $adapter->fetchProfileMetrics($profile, $startDate, $endDate);
            foreach ($profileMetrics as $metric) {
                AnalyticsSnapshot::updateOrCreate(
                    [
                        'workspace_id' => $profile->workspace_id,
                        'social_profile_id' => $profile->id,
                        'post_variant_id' => null,
                        'metric_date' => $metric['metric_date'],
                        'metric_name' => $metric['metric_name'],
                        'period' => $metric['period'] ?? 'day',
                    ],
                    [
                        'metric_value' => $metric['metric_value'],
                        'raw_payload' => $metric['raw_payload'] ?? null,
                        'fetched_at' => now(),
                    ]
                );
                $recordsCount++;
            }

            // 2. Import historical/native posts from the connected social account (if supported)
            if ($adapter instanceof HistoricalContentSyncInterface) {
                $historicalPosts = $adapter->fetchHistoricalPosts($profile, 25);
                $recordsCount += $this->ingestHistoricalPosts($profile, $historicalPosts);
            }

            // 3. Ingest/refresh post-level metrics for published variants
            $variants = $profile->postVariants()
                ->where('status', PostStatus::PUBLISHED)
                ->whereNotNull('external_post_id')
                ->latest()
                ->take(20)
                ->get();

            foreach ($variants as $variant) {
                $postMetrics = $adapter->fetchPostMetrics($profile, $variant);
                foreach ($postMetrics as $metricName => $val) {
                    AnalyticsSnapshot::updateOrCreate(
                        [
                            'workspace_id' => $profile->workspace_id,
                            'social_profile_id' => $profile->id,
                            'post_variant_id' => $variant->id,
                            'metric_date' => $variant->published_at?->toDateString() ?? now()->toDateString(),
                            'metric_name' => $metricName,
                            'period' => 'lifetime',
                        ],
                        [
                            'metric_value' => (float) $val,
                            'fetched_at' => now(),
                        ]
                    );
                    $recordsCount++;
                }
            }

            AnalyticsSyncLog::create([
                'social_profile_id' => $profile->id,
                'status' => 'success',
                'records_ingested' => $recordsCount,
                'synced_at' => now(),
            ]);

            $profile->update(['last_health_check_at' => now()]);

        } catch (Exception $e) {
            Log::error("Analytics sync failed for profile {$profile->id}: " . $e->getMessage());

            AnalyticsSyncLog::create([
                'social_profile_id' => $profile->id,
                'status' => 'failed',
                'records_ingested' => $recordsCount,
                'error_message' => $e->getMessage(),
                'synced_at' => now(),
            ]);
        }
    }

    /**
     * Idempotently store native historical posts and their performance snapshots.
     *
     * @param  array<int, array<string, mixed>>  $historicalPosts
     */
    protected function ingestHistoricalPosts(SocialProfile $profile, array $historicalPosts): int
    {
        if (empty($historicalPosts)) {
            return 0;
        }

        $ownerId = $profile->workspace?->owner_id;
        $timezone = $profile->workspace?->timezone ?? 'Asia/Kolkata';
        $ingested = 0;

        foreach ($historicalPosts as $item) {
            $externalId = (string) ($item['external_post_id'] ?? '');
            if ($externalId === '') {
                continue;
            }

            $publishedAt = !empty($item['published_at'])
                ? Carbon::parse($item['published_at'])
                : now();

            $variant = PostVariant::where('social_profile_id', $profile->id)
                ->where('external_post_id', $externalId)
                ->first();

            if (!$variant) {
                $caption = trim((string) ($item['caption'] ?? '')) ?: "{$profile->platform->label()} Post";
                $post = Post::create([
                    'workspace_id' => $profile->workspace_id,
                    'client_id' => $profile->client_id,
                    'author_id' => $ownerId,
                    'title' => mb_substr($caption, 0, 80),
                    'base_caption' => $caption,
                    'destination_link' => $item['external_post_url'] ?? null,
                    'status' => PostStatus::PUBLISHED,
                    'scheduled_at' => $publishedAt,
                    'timezone' => $timezone,
                    'requires_approval' => false,
                ]);

                $variant = PostVariant::create([
                    'post_id' => $post->id,
                    'social_profile_id' => $profile->id,
                    'status' => PostStatus::PUBLISHED,
                    'scheduled_at' => $publishedAt,
                    'published_at' => $publishedAt,
                    'external_post_id' => $externalId,
                    'external_post_url' => $item['external_post_url'] ?? null,
                    'platform_settings' => [
                        'imported_from_platform' => true,
                        'thumbnail_url' => $item['thumbnail_url'] ?? null,
                    ],
                ]);
            } elseif (!empty($item['thumbnail_url']) && empty($variant->platform_settings['thumbnail_url'])) {
                $variant->update([
                    'platform_settings' => array_merge($variant->platform_settings ?? [], [
                        'thumbnail_url' => $item['thumbnail_url'],
                    ]),
                ]);
            }

            foreach ($item['metrics'] ?? [] as $metricName => $val) {
                AnalyticsSnapshot::updateOrCreate(
                    [
                        'workspace_id' => $profile->workspace_id,
                        'social_profile_id' => $profile->id,
                        'post_variant_id' => $variant->id,
                        'metric_date' => $publishedAt->toDateString(),
                        'metric_name' => $metricName,
                        'period' => 'lifetime',
                    ],
                    [
                        'metric_value' => (float) $val,
                        'fetched_at' => now(),
                    ]
                );
                $ingested++;
            }
        }

        return $ingested;
    }
}

