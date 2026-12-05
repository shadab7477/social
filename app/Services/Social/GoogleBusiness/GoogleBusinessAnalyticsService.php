<?php

namespace App\Services\Social\GoogleBusiness;

use App\Models\PostVariant;
use App\Models\SocialProfile;
use App\Services\Social\Contracts\AnalyticsProviderInterface;

class GoogleBusinessAnalyticsService implements AnalyticsProviderInterface
{
    /**
     * Safely return profile metrics without misrouting to unrelated platform endpoints.
     */
    public function fetchProfileMetrics(SocialProfile $profile, string $startDate, string $endDate): array
    {
        return [];
    }

    /**
     * Fetch post metrics placeholder for Google Business Profile local posts.
     */
    public function fetchPostMetrics(SocialProfile $profile, PostVariant $variant): array
    {
        return [
            'impressions' => 0,
            'reach' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
        ];
    }
}

