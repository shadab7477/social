<?php

namespace App\Services\Social\Registry;

use App\Enums\SocialPlatform;
use App\Services\Social\Contracts\OAuthProviderInterface;
use App\Services\Social\Contracts\ProfileDiscoveryInterface;
use App\Services\Social\Contracts\PublishingProviderInterface;
use App\Services\Social\Contracts\SocialProviderInterface;
use App\Services\Social\Facebook\FacebookOAuthService;
use App\Services\Social\Facebook\FacebookPublishingService;
use App\Services\Social\GoogleBusiness\GoogleBusinessOAuthService;
use App\Services\Social\GoogleBusiness\GoogleBusinessPublishingService;
use App\Services\Social\Instagram\InstagramOAuthService;
use App\Services\Social\Instagram\InstagramPublishingService;
use App\Services\Social\LinkedIn\LinkedInOAuthService;
use App\Services\Social\LinkedIn\LinkedInPublishingService;
use App\Services\Social\Pinterest\PinterestOAuthService;
use App\Services\Social\Pinterest\PinterestPublishingService;
use App\Services\Social\TikTok\TikTokOAuthService;
use App\Services\Social\TikTok\TikTokPublishingService;
use App\Services\Social\YouTube\YouTubeOAuthService;
use App\Services\Social\YouTube\YouTubePublishingService;
use InvalidArgumentException;

class SocialProviderManager
{
    public function usesDirectInstagramLogin(): bool
    {
        return !empty(config('services.instagram.client_id')) && !empty(config('services.instagram.client_secret'));
    }

    public function resolveClientId(SocialPlatform $platform): ?string
    {
        return match ($platform) {
            SocialPlatform::FACEBOOK => config('services.facebook.client_id', env('META_APP_ID')),
            SocialPlatform::INSTAGRAM => $this->usesDirectInstagramLogin()
                ? config('services.instagram.client_id', env('INSTAGRAM_CLIENT_ID'))
                : config('services.facebook.client_id', env('META_APP_ID')),
            SocialPlatform::LINKEDIN => config('services.linkedin.client_id', env('LINKEDIN_CLIENT_ID')),
            SocialPlatform::YOUTUBE,
            SocialPlatform::GOOGLE_BUSINESS => config('services.google.client_id', env('GOOGLE_CLIENT_ID')),
            SocialPlatform::PINTEREST => config('services.pinterest.client_id', env('PINTEREST_CLIENT_ID')),
            SocialPlatform::TIKTOK => config('services.tiktok.client_key', env('TIKTOK_CLIENT_KEY')),
            default => null,
        };
    }

    public function resolveCallbackPlatform(SocialPlatform $platform): string
    {
        if ($platform === SocialPlatform::INSTAGRAM) {
            return $this->usesDirectInstagramLogin() ? 'instagram' : 'facebook';
        }

        return $platform->value;
    }

    /**
     * Resolves the OAuth provider adapter for the given platform.
     */
    public function getOAuthProvider(SocialPlatform|string $platform): OAuthProviderInterface&ProfileDiscoveryInterface
    {
        $platformEnum = is_string($platform) ? SocialPlatform::from($platform) : $platform;

        return match ($platformEnum) {
            SocialPlatform::FACEBOOK => app(FacebookOAuthService::class),
            SocialPlatform::INSTAGRAM => $this->usesDirectInstagramLogin()
                ? app(InstagramOAuthService::class)
                : app(FacebookOAuthService::class),
            SocialPlatform::LINKEDIN => app(LinkedInOAuthService::class),
            SocialPlatform::YOUTUBE => app(YouTubeOAuthService::class),
            SocialPlatform::GOOGLE_BUSINESS => app(GoogleBusinessOAuthService::class),
            SocialPlatform::PINTEREST => app(PinterestOAuthService::class),
            SocialPlatform::TIKTOK => app(TikTokOAuthService::class),
            default => throw new InvalidArgumentException("OAuth integration for platform '{$platformEnum->value}' will be registered in subsequent phases."),
        };
    }

    /**
     * Resolves the publishing adapter for the given platform.
     */
    public function getPublishingProvider(SocialPlatform|string $platform): PublishingProviderInterface
    {
        $platformEnum = is_string($platform) ? SocialPlatform::from($platform) : $platform;

        return match ($platformEnum) {
            SocialPlatform::FACEBOOK => app(FacebookPublishingService::class),
            SocialPlatform::INSTAGRAM => app(InstagramPublishingService::class),
            SocialPlatform::LINKEDIN => app(LinkedInPublishingService::class),
            SocialPlatform::YOUTUBE => app(YouTubePublishingService::class),
            SocialPlatform::GOOGLE_BUSINESS => app(GoogleBusinessPublishingService::class),
            SocialPlatform::PINTEREST => app(PinterestPublishingService::class),
            SocialPlatform::TIKTOK => app(TikTokPublishingService::class),
            default => throw new InvalidArgumentException("Publishing adapter for '{$platformEnum->value}' not registered."),
        };
    }

    /**
     * Resolves the analytics provider adapter for the given platform.
     */
    public function getAnalyticsProvider(SocialPlatform|string $platform): \App\Services\Social\Contracts\AnalyticsProviderInterface
    {
        $platformEnum = is_string($platform) ? SocialPlatform::from($platform) : $platform;

        return match ($platformEnum) {
            SocialPlatform::FACEBOOK => app(\App\Services\Social\Facebook\FacebookAnalyticsService::class),
            SocialPlatform::INSTAGRAM => app(\App\Services\Social\Instagram\InstagramAnalyticsService::class),
            SocialPlatform::YOUTUBE => app(\App\Services\Social\YouTube\YouTubeAnalyticsService::class),
            SocialPlatform::LINKEDIN => app(\App\Services\Social\LinkedIn\LinkedInAnalyticsService::class),
            SocialPlatform::PINTEREST => app(\App\Services\Social\Pinterest\PinterestAnalyticsService::class),
            SocialPlatform::GOOGLE_BUSINESS => app(\App\Services\Social\GoogleBusiness\GoogleBusinessAnalyticsService::class),
            default => app(\App\Services\Social\Facebook\FacebookAnalyticsService::class),
        };
    }

    /**
     * Resolves the general provider service.
     */
    public function getProvider(SocialPlatform|string $platform): SocialProviderInterface
    {
        $platformEnum = is_string($platform) ? SocialPlatform::from($platform) : $platform;

        return match ($platformEnum) {
            SocialPlatform::FACEBOOK => app(FacebookPublishingService::class),
            SocialPlatform::INSTAGRAM => app(InstagramPublishingService::class),
            SocialPlatform::LINKEDIN => app(LinkedInPublishingService::class),
            SocialPlatform::YOUTUBE => app(YouTubePublishingService::class),
            SocialPlatform::GOOGLE_BUSINESS => app(GoogleBusinessPublishingService::class),
            SocialPlatform::PINTEREST => app(PinterestPublishingService::class),
            SocialPlatform::TIKTOK => app(TikTokPublishingService::class),
            default => throw new InvalidArgumentException("Provider service for '{$platformEnum->value}' not registered."),
        };
    }
}

