<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class SocialProfile extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'workspace_id',
        'client_id',
        'connection_id',
        'platform',
        'profile_id',
        'name',
        'username',
        'avatar_url',
        'profile_url',
        'access_token',
        'capabilities',
        'metadata',
        'is_active',
        'publishing_enabled',
        'last_health_check_at',
    ];

    protected function casts(): array
    {
        return [
            'platform' => \App\Enums\SocialPlatform::class,
            'capabilities' => 'array',
            'metadata' => 'array',
            'is_active' => 'boolean',
            'publishing_enabled' => 'boolean',
            'last_health_check_at' => 'datetime',
        ];
    }

    /**
     * Optional Page/Profile Token Encryption.
     */
    protected function accessToken(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Crypt::decryptString($value) : null,
            set: fn ($value) => $value ? Crypt::encryptString($value) : null,
        );
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(SocialConnection::class, 'connection_id');
    }

    public function getValidAccessToken(): ?string
    {
        return $this->access_token ?? $this->connection?->getValidAccessToken();
    }

    public function analyticsSnapshots(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AnalyticsSnapshot::class);
    }

    public function postVariants(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PostVariant::class);
    }

    public function conversations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function syncLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AnalyticsSyncLog::class);
    }

    public function supportsCapability(string $capability): bool
    {
        return !empty($this->capabilities[$capability]);
    }

    public function isAssistedChannel(): bool
    {
        return ($this->metadata['publishing_mode'] ?? null) === 'assisted';
    }

    public function assistedTargetUrl(): ?string
    {
        return $this->metadata['target_url'] ?? $this->profile_url;
    }

    public function channelSubtypeLabel(): ?string
    {
        return match ($this->metadata['channel_subtype'] ?? null) {
            'group' => 'FB Group',
            'profile' => 'Personal Profile',
            default => null,
        };
    }

    /**
     * Update, restore if soft-deleted, or create a profile matching the unique workspace/platform/profile key.
     */
    public static function upsertRestoringTrashed(int $workspaceId, string $platform, string $profileId, array $attributes): self
    {
        $profile = static::withoutGlobalScopes()
            ->withTrashed()
            ->where('workspace_id', $workspaceId)
            ->where('platform', $platform)
            ->where('profile_id', $profileId)
            ->first();

        if ($profile) {
            if ($profile->trashed()) {
                $profile->restore();
            }
            $profile->update($attributes);

            return $profile->fresh() ?? $profile;
        }

        return static::withoutGlobalScopes()->create(array_merge([
            'workspace_id' => $workspaceId,
            'platform' => $platform,
            'profile_id' => $profileId,
        ], $attributes));
    }

    /**
     * Register or restore an Assisted Share Facebook Group or Personal Profile destination.
     */
    public static function createAssistedFacebookChannel(
        int $workspaceId,
        string $subtype,
        string $name,
        string $targetUrl,
        ?int $clientId = null
    ): self {
        $cleanUrl = trim($targetUrl);
        $cleanName = trim($name);
        $accountKey = 'assisted_fb_' . substr(md5(strtolower($cleanUrl)), 0, 16);

        $connection = SocialConnection::upsertRestoringTrashed(
            $workspaceId,
            \App\Enums\SocialPlatform::FACEBOOK->value,
            $accountKey,
            [
                'account_name' => "{$cleanName} (Assisted)",
                'access_token' => 'assisted_share_mode',
                'status' => \App\Enums\ConnectionStatus::CONNECTED,
                'scopes' => ['assisted_share'],
                'last_sync_at' => now(),
                'last_error_message' => null,
            ]
        );

        return static::upsertRestoringTrashed(
            $workspaceId,
            \App\Enums\SocialPlatform::FACEBOOK->value,
            $accountKey,
            [
                'connection_id' => $connection->id,
                'client_id' => $clientId,
                'name' => $cleanName,
                'avatar_url' => null,
                'profile_url' => $cleanUrl,
                'access_token' => 'assisted_share_mode',
                'capabilities' => [
                    'text_limit' => 63206,
                    'supports_text' => true,
                    'supports_images' => true,
                    'max_images' => 10,
                    'supports_video' => true,
                    'supports_links' => true,
                    'supports_scheduling' => true,
                ],
                'metadata' => [
                    'publishing_mode' => 'assisted',
                    'channel_subtype' => $subtype,
                    'target_url' => $cleanUrl,
                ],
                'is_active' => true,
                'publishing_enabled' => true,
                'last_health_check_at' => now(),
            ]
        );
    }
}

