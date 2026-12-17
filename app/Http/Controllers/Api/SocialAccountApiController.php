<?php

namespace App\Http\Controllers\Api;

use App\Enums\SocialPlatform;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\SocialConnection;
use App\Models\SocialProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SocialAccountApiController extends Controller
{
    public function index(): JsonResponse
    {
        $workspace = app('current_workspace');
        $connections = SocialConnection::with('profiles.client')->latest()->get();
        $profiles = SocialProfile::with(['connection', 'client'])->latest()->get();

        $counts = [];
        foreach ($profiles as $profile) {
            $key = $profile->platform->value;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $platforms = collect(SocialPlatform::activeCases())->map(function (SocialPlatform $platform) use ($counts, $workspace) {
            return [
                'value' => $platform->value,
                'label' => $platform->label(),
                'connected_count' => $counts[$platform->value] ?? 0,
                'oauth_connect_url' => route('client-connect.oauth', [
                    'uuid' => $workspace->uuid,
                    'platform' => $platform->value,
                ]),
                'client_connect_url' => route('client-connect.oauth', [
                    'uuid' => $workspace->uuid,
                    'platform' => $platform->value,
                ]),
            ];
        })->values();

        return response()->json([
            'client_portal_connect_url' => route('client-connect.show', ['uuid' => $workspace->uuid]),
            'platforms' => $platforms,
            'profiles' => $profiles->map(fn (SocialProfile $p) => [
                'id' => $p->id,
                'connection_id' => $p->connection_id,
                'client_id' => $p->client_id,
                'client_name' => $p->client?->name,
                'name' => $p->name,
                'username' => $p->username,
                'avatar_url' => $p->avatar_url,
                'profile_url' => $p->profile_url,
                'platform' => $p->platform->value,
                'platform_label' => $p->platform->label(),
                'publishing_enabled' => (bool) $p->publishing_enabled,
                'is_active' => (bool) $p->is_active,
                'is_assisted' => $p->isAssistedChannel(),
                'subtype_label' => $p->channelSubtypeLabel(),
                'boards' => $p->metadata['boards'] ?? [],
                'health' => $p->connection?->status?->label() ?? 'Connected',
                'last_sync_at' => $p->connection?->last_sync_at?->toIso8601String(),
            ])->values(),
            'connections_count' => $connections->count(),
        ]);
    }

    public function storeAssistedFacebook(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subtype' => ['required', 'in:group,profile'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'url' => ['required', 'url', 'max:500'],
            'client_id' => ['nullable', 'integer'],
        ]);

        $workspace = app('current_workspace');
        $clientId = $validated['client_id'] ?? null;
        if ($clientId) {
            Client::findOrFail($clientId);
        }

        $profile = SocialProfile::createAssistedFacebookChannel(
            $workspace->id,
            $validated['subtype'],
            $validated['name'],
            $validated['url'],
            $clientId
        );

        return response()->json([
            'message' => 'Facebook channel added for assisted 1-Click sharing.',
            'profile' => [
                'id' => $profile->id,
                'name' => $profile->name,
                'platform' => $profile->platform->value,
                'platform_label' => $profile->platform->label(),
                'is_assisted' => true,
            ],
        ], 201);
    }

    public function togglePublishing(int $profileId): JsonResponse
    {
        $profile = SocialProfile::findOrFail($profileId);
        $profile->update(['publishing_enabled' => !$profile->publishing_enabled]);

        return response()->json([
            'publishing_enabled' => (bool) $profile->publishing_enabled,
            'message' => 'Publishing ' . ($profile->publishing_enabled ? 'enabled' : 'paused') . '.',
        ]);
    }

    public function assignClient(int $profileId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_id' => ['nullable', 'integer'],
        ]);

        $profile = SocialProfile::findOrFail($profileId);
        $clientId = $validated['client_id'] ?? null;
        if ($clientId !== null) {
            Client::findOrFail($clientId);
        }

        $profile->update(['client_id' => $clientId]);

        return response()->json([
            'client_id' => $profile->client_id,
            'message' => 'Client assignment updated.',
        ]);
    }

    public function destroyProfile(int $profileId): JsonResponse
    {
        $profile = SocialProfile::findOrFail($profileId);
        $profile->delete();

        return response()->json(['message' => 'Profile removed.']);
    }
}

