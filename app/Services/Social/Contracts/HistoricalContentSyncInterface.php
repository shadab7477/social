<?php

namespace App\Services\Social\Contracts;

use App\Models\SocialProfile;

interface HistoricalContentSyncInterface
{
    /**
     * Fetch existing/historical posts directly from the connected social account.
     *
     * @return array<int, array{
     *   external_post_id: string,
     *   caption: string,
     *   published_at: string,
     *   external_post_url: ?string,
     *   thumbnail_url: ?string,
     *   metrics: array<string, int|float>
     * }>
     */
    public function fetchHistoricalPosts(SocialProfile $profile, int $limit = 25): array;
}

