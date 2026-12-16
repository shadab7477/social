<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model
{
    protected $fillable = [
        'user_id',
        'workspace_id',
        'name',
        'token',
        'last_used_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Issue a new hashed API token and return both the record and plain secret.
     *
     * @return array{plain_text_token: string, access_token: self}
     */
    public static function issue(User $user, ?Workspace $workspace = null, string $name = 'mobile-app', int $ttlDays = 90): array
    {
        $plain = Str::random(64);

        $record = static::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace?->id,
            'name' => $name,
            'token' => hash('sha256', $plain),
            'last_used_at' => now(),
            'expires_at' => now()->addDays($ttlDays),
        ]);

        return [
            'plain_text_token' => $record->id . '|' . $plain,
            'access_token' => $record,
        ];
    }

    public static function findValidToken(string $bearer): ?self
    {
        $raw = str_contains($bearer, '|') ? explode('|', $bearer, 2)[1] : $bearer;
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        $record = static::with(['user', 'workspace'])
            ->where('token', hash('sha256', $raw))
            ->first();

        if (!$record || !$record->user) {
            return null;
        }

        if ($record->expires_at && $record->expires_at->isPast()) {
            return null;
        }

        return $record;
    }
}

