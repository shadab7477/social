<?php

namespace App\Services\Social\YouTube;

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

class YouTubePublishingService implements SocialProviderInterface, PublishingProviderInterface
{
    public function __construct(
        protected YouTubeQuotaTrackerService $quotaTracker
    ) {}

    public function getPlatform(): SocialPlatform
    {
        return SocialPlatform::YOUTUBE;
    }

    public function getCapabilities(): array
    {
        return PlatformCapabilityRegistry::getCapabilities(SocialPlatform::YOUTUBE);
    }

    public function publish(SocialProfile $profile, PublishingPayloadDTO $payload): PublishingResultDTO
    {
        $accessToken = $profile->access_token ?? $profile->connection?->access_token;
        if (!$accessToken) {
            return new PublishingResultDTO(
                success: false,
                errorMessage: "Missing YouTube / Google access token.",
                errorCode: 'TOKEN_MISSING',
                retriable: false
            );
        }

        // 1. Quota Check
        if (!$this->quotaTracker->canUploadVideo($profile->workspace_id)) {
            return new PublishingResultDTO(
                success: false,
                errorMessage: "YouTube daily project quota exceeded (Limit: 10,000 units/day). Try again tomorrow.",
                errorCode: 'QUOTA_EXCEEDED',
                retriable: false
            );
        }

        // 2. Locate first video asset and optional image thumbnail from attached media
        if (empty($payload->mediaUrls)) {
            return new PublishingResultDTO(
                success: false,
                errorMessage: "YouTube publishing requires an attached video asset.",
                errorCode: 'VIDEO_REQUIRED',
                retriable: false
            );
        }

        $videoUrl = null;
        $videoPath = null;
        $fallbackImageThumbUrl = null;
        $fallbackImageThumbPath = null;

        foreach (array_values($payload->mediaUrls) as $idx => $url) {
            $path = $payload->mediaPaths[$idx] ?? null;
            if ($this->isVideoMedia($url, $path)) {
                if ($videoUrl === null) {
                    $videoUrl = $url;
                    $videoPath = $path;
                }
            } elseif ($fallbackImageThumbUrl === null && !empty($url)) {
                $fallbackImageThumbUrl = $url;
                $fallbackImageThumbPath = $path;
            }
        }

        if (empty($videoUrl)) {
            return new PublishingResultDTO(
                success: false,
                errorMessage: "YouTube requires a video file (MP4, MOV, WebM). Please attach a video (use Thumbnail field for your cover image).",
                errorCode: 'VIDEO_REQUIRED',
                retriable: false
            );
        }

        $isShorts = in_array($payload->platformSettings['post_type'] ?? '', ['shorts', 'short'], true);

        // Testing / Mock simulation
        if (app()->environment('testing') && !config('services.youtube.live_publishing', false)) {
            $mockVideoId = 'yt_' . Str::random(11);
            $this->quotaTracker->recordUsage($profile->workspace_id);

            return new PublishingResultDTO(
                success: true,
                providerPostId: $mockVideoId,
                postUrl: "https://www.youtube.com/watch?v={$mockVideoId}",
                rawResponse: [
                    'id' => $mockVideoId,
                    'post_type' => $isShorts ? 'shorts' : 'video',
                    'thumbnail_url' => $payload->platformSettings['thumbnail_url'] ?? null,
                ]
            );
        }

        // Proactively refresh expired Google OAuth token if refresh_token is available
        $connection = $profile->connection;
        if ($connection && $connection->refresh_token && ($connection->token_expires_at === null || $connection->token_expires_at->isPast() || $connection->token_expires_at->diffInMinutes(now(), false) > -5)) {
            try {
                $refreshed = app(YouTubeOAuthService::class)->refreshToken($connection->refresh_token);
                $accessToken = $refreshed->accessToken;
                $connection->update([
                    'access_token' => $refreshed->accessToken,
                    'refresh_token' => $refreshed->refreshToken ?? $connection->refresh_token,
                    'token_expires_at' => $refreshed->expiresAt,
                ]);
                $profile->update(['access_token' => $refreshed->accessToken]);
            } catch (\Throwable $refreshEx) {
                Log::warning("YouTube token proactive refresh failed: " . $refreshEx->getMessage());
            }
        }

        try {
            // Title from platform settings, or fallback to first line of caption, max 100 chars
            $customTitle = trim($payload->platformSettings['title'] ?? '');
            if (!empty($customTitle)) {
                $title = Str::limit($customTitle, 100, '');
            } else {
                $firstLine = strtok($payload->caption, "\r\n");
                $title = Str::limit($firstLine ?: 'New Video', 100, '');
            }

            if ($isShorts && !str_contains(strtolower($title), '#shorts')) {
                $title = Str::limit($title . ' #Shorts', 100, '');
            }

            $customDesc = trim((string) ($payload->platformSettings['description'] ?? ''));
            $description = $customDesc !== '' ? $customDesc : trim((string) $payload->caption);
            if ($isShorts && !str_contains(strtolower($description), '#shorts')) {
                $description = trim($description . "\n\n#Shorts");
            }

            $privacy = $payload->platformSettings['privacy_status'] ?? 'public';
            $categoryId = (string) ($payload->platformSettings['category_id'] ?? '22');
            $madeForKids = !empty($payload->platformSettings['made_for_kids']);

            // Parse tags
            $tags = [];
            if (!empty($payload->platformSettings['tags'])) {
                $rawTags = is_array($payload->platformSettings['tags']) 
                    ? $payload->platformSettings['tags'] 
                    : explode(',', $payload->platformSettings['tags']);
                $tags = array_values(array_filter(array_map('trim', $rawTags)));
            }
            if ($isShorts && !in_array('Shorts', $tags, true)) {
                $tags[] = 'Shorts';
            }

            // Step 1: Initialize Resumable Session
            $snippet = [
                'title' => $title,
                'description' => $description,
                'categoryId' => $categoryId,
            ];
            if (!empty($tags)) {
                $snippet['tags'] = $tags;
            }

            $initResponse = Http::withToken($accessToken)
                ->withHeaders([
                    'X-Upload-Content-Type' => 'video/*',
                    'Content-Type' => 'application/json; charset=UTF-8',
                ])
                ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                    'snippet' => $snippet,
                    'status' => [
                        'privacyStatus' => $privacy,
                        'selfDeclaredMadeForKids' => $madeForKids,
                    ],
                ]);

            if ($initResponse->status() === 401 && $connection && $connection->refresh_token) {
                $refreshed = app(YouTubeOAuthService::class)->refreshToken($connection->refresh_token);
                $accessToken = $refreshed->accessToken;
                $connection->update([
                    'access_token' => $refreshed->accessToken,
                    'refresh_token' => $refreshed->refreshToken ?? $connection->refresh_token,
                    'token_expires_at' => $refreshed->expiresAt,
                ]);
                $profile->update(['access_token' => $refreshed->accessToken]);

                $initResponse = Http::withToken($accessToken)
                    ->withHeaders([
                        'X-Upload-Content-Type' => 'video/*',
                        'Content-Type' => 'application/json; charset=UTF-8',
                    ])
                    ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                        'snippet' => $snippet,
                        'status' => [
                            'privacyStatus' => $privacy,
                            'selfDeclaredMadeForKids' => $madeForKids,
                        ],
                    ]);
            }

            if ($initResponse->status() !== 200) {
                return new PublishingResultDTO(
                    success: false,
                    errorMessage: "YouTube Resumable Upload Init failed: " . $initResponse->body(),
                    errorCode: (string) $initResponse->status(),
                    retriable: $initResponse->status() >= 500
                );
            }

            $uploadUrl = $initResponse->header('Location');
            if (!$uploadUrl) {
                return new PublishingResultDTO(
                    success: false,
                    errorMessage: "YouTube Location header missing from upload initialization.",
                    errorCode: 'NO_LOCATION',
                    retriable: true
                );
            }

            // Step 2: Read video from local disk (preferred on shared hosting) or remote URL and upload
            $videoBytes = ($videoPath && is_file($videoPath))
                ? @file_get_contents($videoPath)
                : Http::timeout(120)->get($videoUrl)->body();

            if (empty($videoBytes)) {
                return new PublishingResultDTO(
                    success: false,
                    errorMessage: "Could not read video binary data from storage ({$videoUrl}).",
                    errorCode: 'VIDEO_READ_FAILED',
                    retriable: false
                );
            }

            $uploadResponse = Http::timeout(300)->withBody($videoBytes, 'video/*')->put($uploadUrl);

            if ($uploadResponse->successful()) {
                $data = $uploadResponse->json();
                $videoId = $data['id'] ?? null;

                $this->quotaTracker->recordUsage($profile->workspace_id);

                // Step 3: Custom Thumbnail Upload (explicit thumbnail_url OR attached image fallback)
                $thumbnailUrl = trim((string) ($payload->platformSettings['thumbnail_url'] ?? '')) ?: $fallbackImageThumbUrl;
                $thumbnailWarning = null;
                if (!empty($thumbnailUrl) && !empty($videoId)) {
                    try {
                        $thumbBytes = null;
                        $thumbMime = 'image/jpeg';
                        if (empty($payload->platformSettings['thumbnail_url']) && $fallbackImageThumbPath && is_file($fallbackImageThumbPath)) {
                            $thumbBytes = @file_get_contents($fallbackImageThumbPath);
                            $thumbMime = @mime_content_type($fallbackImageThumbPath) ?: 'image/jpeg';
                        } elseif (preg_match('#/storage(?:-media)?/(.+)$#', $thumbnailUrl, $m)) {
                            $relPath = urldecode(strtok($m[1], '?') ?: $m[1]);
                            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($relPath)) {
                                $thumbBytes = \Illuminate\Support\Facades\Storage::disk('public')->get($relPath);
                                $thumbMime = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($relPath) ?: 'image/jpeg';
                            }
                        }
                        if (empty($thumbBytes)) {
                            $thumbBytes = Http::timeout(30)->get($thumbnailUrl)->body();
                        }
                        if (!empty($thumbBytes)) {
                            // YouTube thumbnails/set enforces 2MB binary limit
                            if (strlen($thumbBytes) > 1900000) {
                                [$thumbBytes, $thumbMime] = $this->compressThumbnailToLimit($thumbBytes, $thumbMime);
                            }

                            $thumbRes = Http::withToken($accessToken)
                                ->withBody($thumbBytes, $thumbMime)
                                ->post("https://www.googleapis.com/upload/youtube/v3/thumbnails/set?videoId={$videoId}&uploadType=media");

                            if (!$thumbRes->successful()) {
                                $thumbnailWarning = $thumbRes->json('error.message') ?? $thumbRes->body();
                                Log::warning("YouTube custom thumbnail upload non-fatal warning: " . $thumbnailWarning);
                            }
                        }
                    } catch (\Exception $thumbEx) {
                        $thumbnailWarning = $thumbEx->getMessage();
                        Log::warning("YouTube thumbnail exception: " . $thumbnailWarning);
                    }
                }

                $postUrl = $isShorts
                    ? "https://www.youtube.com/shorts/{$videoId}"
                    : "https://www.youtube.com/watch?v={$videoId}";

                if ($thumbnailWarning) {
                    $data['thumbnail_warning'] = $thumbnailWarning;
                }

                return new PublishingResultDTO(
                    success: true,
                    providerPostId: $videoId,
                    postUrl: $postUrl,
                    rawResponse: $data
                );
            }

            return new PublishingResultDTO(
                success: false,
                errorMessage: "YouTube Video Binary Upload failed: " . $uploadResponse->body(),
                errorCode: (string) $uploadResponse->status(),
                retriable: true
            );

        } catch (Exception $e) {
            Log::error("YouTube publishing exception: " . $e->getMessage());

            return new PublishingResultDTO(
                success: false,
                errorMessage: "YouTube Publishing Exception: " . $e->getMessage(),
                errorCode: 'EXCEPTION',
                retriable: true
            );
        }
    }

    public function checkPublishStatus(SocialProfile $profile, string $providerPostId): PublishingResultDTO
    {
        return new PublishingResultDTO(
            success: true,
            providerPostId: $providerPostId,
            postUrl: "https://www.youtube.com/watch?v={$providerPostId}"
        );
    }

    protected function isVideoMedia(string $url, ?string $localPath = null): bool
    {
        $candidate = strtolower((string) (parse_url($localPath ?: $url, PHP_URL_PATH) ?: $url));
        if (preg_match('/\.(mp4|mov|webm|m4v|avi|mkv|mpeg|mpg)$/i', $candidate)) {
            return true;
        }
        if ($localPath && is_file($localPath)) {
            $mime = @mime_content_type($localPath) ?: '';
            return str_starts_with($mime, 'video/');
        }
        return false;
    }

    protected function compressThumbnailToLimit(string $bytes, string $mime): array
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return [$bytes, $mime];
        }
        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            return [$bytes, $mime];
        }

        foreach ([85, 72, 58, 45] as $quality) {
            ob_start();
            imagejpeg($img, null, $quality);
            $encoded = ob_get_clean();
            if ($encoded !== false && strlen($encoded) <= 1900000) {
                imagedestroy($img);
                return [$encoded, 'image/jpeg'];
            }
        }
        imagedestroy($img);
        return [$bytes, $mime];
    }
}
