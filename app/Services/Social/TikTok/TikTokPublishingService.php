<?php

namespace App\Services\Social\TikTok;

use App\Enums\SocialPlatform;
use App\Models\SocialProfile;
use App\Services\Social\Contracts\PublishingProviderInterface;
use App\Services\Social\Contracts\SocialProviderInterface;
use App\Services\Social\DTOs\PublishingPayloadDTO;
use App\Services\Social\DTOs\PublishingResultDTO;
use App\Services\Social\Registry\PlatformCapabilityRegistry;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TikTokPublishingService implements SocialProviderInterface, PublishingProviderInterface
{
    protected function apiBase(): string
    {
        return rtrim(config('services.tiktok.api_base', 'https://open.tiktokapis.com/v2'), '/');
    }

    public function getPlatform(): SocialPlatform
    {
        return SocialPlatform::TIKTOK;
    }

    public function getCapabilities(): array
    {
        return PlatformCapabilityRegistry::getCapabilities(SocialPlatform::TIKTOK);
    }

    public function publish(SocialProfile $profile, PublishingPayloadDTO $payload): PublishingResultDTO
    {
        $accessToken = $profile->access_token ?? $profile->connection?->access_token;
        if (!$accessToken) {
            return PublishingResultDTO::failed("Missing TikTok access token.", 'TOKEN_MISSING', false);
        }

        if (empty($payload->mediaUrls)) {
            return PublishingResultDTO::failed("TikTok publishing requires at least one video or image asset.", 'MEDIA_REQUIRED', false);
        }

        if (app()->environment('testing') && !config('services.tiktok.live_publishing', false)) {
            $publishId = 'tt_pub_' . Str::random(10);
            return PublishingResultDTO::successful($publishId, 'https://www.tiktok.com', ['publish_id' => $publishId]);
        }

        // Proactively refresh short-lived TikTok access token (~24h) before publishing
        $connection = $profile->connection;
        if ($connection && $connection->refresh_token && ($connection->token_expires_at === null || $connection->token_expires_at->isPast())) {
            try {
                $refreshed = app(TikTokOAuthService::class)->refreshToken($connection->refresh_token);
                if (!empty($refreshed->accessToken)) {
                    $accessToken = $refreshed->accessToken;
                    $connection->update([
                        'access_token' => $refreshed->accessToken,
                        'refresh_token' => $refreshed->refreshToken ?? $connection->refresh_token,
                        'token_expires_at' => $refreshed->expiresAt,
                    ]);
                    $profile->update(['access_token' => $refreshed->accessToken]);
                }
            } catch (\Throwable $e) {
                Log::warning('TikTok token refresh warning: ' . $e->getMessage());
            }
        }

        try {
            $privacyLevel = $this->resolvePrivacyLevel($accessToken, $payload->platformSettings['privacy_level'] ?? null);
            $mediaUrls = array_values(array_filter($payload->mediaUrls));
            $firstUrl = $mediaUrls[0];
            $caption = Str::limit(trim($payload->caption), 2200, '');

            if ($this->isVideoUrl($firstUrl)) {
                return $this->publishVideo($accessToken, $firstUrl, $caption, $privacyLevel, $payload->platformSettings);
            }

            return $this->publishPhotos($accessToken, $mediaUrls, $caption, $privacyLevel, $payload->platformSettings);
        } catch (Exception $e) {
            return PublishingResultDTO::failed('TikTok Publishing Exception: ' . $e->getMessage(), 'ERR_EXCEPTION', true);
        }
    }

    protected function publishVideo(
        string $accessToken,
        string $videoUrl,
        string $caption,
        string $privacyLevel,
        array $settings
    ): PublishingResultDTO {
        $initRes = Http::withToken($accessToken)
            ->timeout(30)
            ->post($this->apiBase() . '/post/publish/video/init/', [
                'post_info' => [
                    'title' => $caption,
                    'privacy_level' => $privacyLevel,
                    'disable_duet' => (bool) ($settings['disable_duet'] ?? false),
                    'disable_comment' => (bool) ($settings['disable_comment'] ?? false),
                    'disable_stitch' => (bool) ($settings['disable_stitch'] ?? false),
                ],
                'source_info' => [
                    'source' => 'PULL_FROM_URL',
                    'video_url' => $videoUrl,
                ],
            ]);

        if ($initRes->failed() || ($initRes->json('error.code') && $initRes->json('error.code') !== 'ok')) {
            $errMsg = $initRes->json('error.message') ?? $initRes->body();
            $errCode = (string) ($initRes->json('error.code') ?? 'ERR_TIKTOK_VIDEO');
            return PublishingResultDTO::failed("TikTok video publish failed: {$errMsg}", $errCode, $initRes->status() >= 500);
        }

        $publishId = (string) ($initRes->json('data.publish_id') ?? '');
        $statusPayload = $this->pollPublishStatus($accessToken, $publishId);

        if (($statusPayload['status'] ?? null) === 'FAILED') {
            $reason = $statusPayload['fail_reason'] ?? 'TikTok video processing failed.';
            return PublishingResultDTO::failed($reason, 'TIKTOK_PROCESS_FAILED', false);
        }

        return PublishingResultDTO::successful($publishId ?: 'tt_' . Str::random(8), 'https://www.tiktok.com', [
            'publish_id' => $publishId,
            'status' => $statusPayload['status'] ?? 'PROCESSING_UPLOAD',
        ]);
    }

    protected function publishPhotos(
        string $accessToken,
        array $imageUrls,
        string $caption,
        string $privacyLevel,
        array $settings
    ): PublishingResultDTO {
        $initRes = Http::withToken($accessToken)
            ->timeout(30)
            ->post($this->apiBase() . '/post/publish/content/init/', [
                'media_type' => 'PHOTO',
                'post_mode' => 'DIRECT_POST',
                'post_info' => [
                    'title' => Str::limit($caption, 90, ''),
                    'description' => $caption,
                    'privacy_level' => $privacyLevel,
                    'disable_comment' => (bool) ($settings['disable_comment'] ?? false),
                ],
                'source_info' => [
                    'source' => 'PULL_FROM_URL',
                    'photo_cover_index' => 0,
                    'photo_images' => array_slice($imageUrls, 0, 35),
                ],
            ]);

        if ($initRes->failed() || ($initRes->json('error.code') && $initRes->json('error.code') !== 'ok')) {
            $errMsg = $initRes->json('error.message') ?? $initRes->body();
            $errCode = (string) ($initRes->json('error.code') ?? 'ERR_TIKTOK_PHOTO');
            return PublishingResultDTO::failed("TikTok photo publish failed: {$errMsg}", $errCode, $initRes->status() >= 500);
        }

        $publishId = (string) ($initRes->json('data.publish_id') ?? '');

        return PublishingResultDTO::successful($publishId ?: 'tt_' . Str::random(8), 'https://www.tiktok.com', [
            'publish_id' => $publishId,
        ]);
    }

    public function checkPublishStatus(SocialProfile $profile, string $providerPostId): PublishingResultDTO
    {
        $accessToken = $profile->access_token ?? $profile->connection?->access_token;
        if (!$accessToken) {
            return PublishingResultDTO::failed("Missing TikTok access token.", 'TOKEN_MISSING', false);
        }

        if (app()->environment('testing') && !config('services.tiktok.live_publishing', false)) {
            return PublishingResultDTO::successful($providerPostId, 'https://www.tiktok.com', ['status' => 'PUBLISH_COMPLETE']);
        }

        $statusPayload = $this->pollPublishStatus($accessToken, $providerPostId);
        if (($statusPayload['status'] ?? null) === 'FAILED') {
            $reason = $statusPayload['fail_reason'] ?? 'TikTok video processing failed.';
            return PublishingResultDTO::failed($reason, 'TIKTOK_PROCESS_FAILED', false);
        }

        return PublishingResultDTO::successful($providerPostId, 'https://www.tiktok.com', $statusPayload);
    }

    protected function resolvePrivacyLevel(string $accessToken, ?string $preferred): string
    {
        try {
            $creatorRes = Http::withToken($accessToken)
                ->timeout(15)
                ->post($this->apiBase() . '/post/publish/creator_info/query/');

            if ($creatorRes->successful()) {
                $options = $creatorRes->json('data.privacy_level_options') ?? [];
                if (!empty($options)) {
                    if ($preferred && in_array($preferred, $options, true)) {
                        return $preferred;
                    }
                    // Unaudited TikTok apps only permit SELF_ONLY; audited apps permit PUBLIC_TO_EVERYONE.
                    if (in_array('PUBLIC_TO_EVERYONE', $options, true)) {
                        return 'PUBLIC_TO_EVERYONE';
                    }
                    return (string) $options[0];
                }
            }
        } catch (Exception $e) {
            Log::warning('TikTok creator_info query skipped: ' . $e->getMessage());
        }

        return $preferred ?: 'SELF_ONLY';
    }

    protected function pollPublishStatus(string $accessToken, string $publishId): array
    {
        if (empty($publishId)) {
            return [];
        }

        try {
            $res = Http::withToken($accessToken)
                ->timeout(15)
                ->post($this->apiBase() . '/post/publish/status/fetch/', [
                    'publish_id' => $publishId,
                ]);

            if ($res->successful()) {
                return $res->json('data') ?? [];
            }
        } catch (Exception $e) {
            Log::warning('TikTok status check warning: ' . $e->getMessage());
        }

        return [];
    }

    protected function isVideoUrl(string $url): bool
    {
        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?: $url));
        return str_ends_with($path, '.mp4')
            || str_ends_with($path, '.mov')
            || str_ends_with($path, '.webm')
            || str_ends_with($path, '.m4v');
    }
}

