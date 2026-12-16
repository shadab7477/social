<?php

namespace App\Http\Controllers\Api;

use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\PostVariant;
use App\Models\SocialProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = app('current_workspace');

        $connectedProfilesCount = SocialProfile::where('is_active', true)->count();
        $scheduledCount = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->where('status', PostStatus::SCHEDULED)
            ->count();
        $publishedCount = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->where('status', PostStatus::PUBLISHED)
            ->count();
        $failedCount = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->where('status', PostStatus::FAILED)
            ->count();
        $pendingApprovalsCount = Post::where('status', PostStatus::PENDING_APPROVAL)->count();
        $unreadInboxCount = Conversation::where('is_unread', true)
            ->where('external_conversation_id', 'not like', 'demo_%')
            ->count();
        $clientsCount = Client::count();
        $teamMembersCount = $workspace->members()->count();

        $upcomingVariants = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->whereIn('status', [PostStatus::SCHEDULED, PostStatus::QUEUED, PostStatus::PUBLISHING])
            ->with(['post.client', 'socialProfile'])
            ->orderBy('scheduled_at')
            ->take(8)
            ->get()
            ->map(fn (PostVariant $v) => $this->mapVariant($v))
            ->values();

        $failedVariants = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->where('status', PostStatus::FAILED)
            ->with(['post.client', 'socialProfile'])
            ->latest('updated_at')
            ->take(5)
            ->get()
            ->map(fn (PostVariant $v) => $this->mapVariant($v))
            ->values();

        $recentPublished = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->where('status', PostStatus::PUBLISHED)
            ->with(['post.client', 'socialProfile'])
            ->latest('published_at')
            ->take(5)
            ->get()
            ->map(fn (PostVariant $v) => $this->mapVariant($v))
            ->values();

        $connectedProfiles = SocialProfile::where('is_active', true)
            ->with(['connection', 'client'])
            ->latest()
            ->take(10)
            ->get()
            ->map(fn (SocialProfile $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'username' => $p->username,
                'platform' => $p->platform->value,
                'platform_label' => $p->platform->label(),
                'avatar_url' => $p->avatar_url,
                'publishing_enabled' => (bool) $p->publishing_enabled,
                'is_assisted' => $p->isAssistedChannel(),
                'client_name' => $p->client?->name,
                'health' => $p->connection?->status?->label() ?? 'Unknown',
            ])
            ->values();

        $activeClients = Client::withCount('profiles')
            ->latest()
            ->take(6)
            ->get()
            ->map(fn (Client $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'client_code' => $c->client_code,
                'status' => $c->status,
                'profiles_count' => (int) $c->profiles_count,
            ])
            ->values();

        return response()->json([
            'kpis' => [
                'connected_profiles' => $connectedProfilesCount,
                'scheduled_posts' => $scheduledCount,
                'published_posts' => $publishedCount,
                'failed_posts' => $failedCount,
                'pending_approvals' => $pendingApprovalsCount,
                'unread_inbox' => $unreadInboxCount,
                'clients' => $clientsCount,
                'team_members' => $teamMembersCount,
            ],
            'upcoming_variants' => $upcomingVariants,
            'failed_variants' => $failedVariants,
            'recent_published' => $recentPublished,
            'connected_profiles' => $connectedProfiles,
            'active_clients' => $activeClients,
        ]);
    }

    private function mapVariant(PostVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'post_id' => $variant->post_id,
            'caption' => $variant->getEffectiveCaption(),
            'status' => $variant->status->value,
            'status_label' => $variant->status->label(),
            'scheduled_at' => $variant->scheduled_at?->toIso8601String(),
            'published_at' => $variant->published_at?->toIso8601String(),
            'error_message' => $variant->error_message,
            'external_post_url' => $variant->external_post_url,
            'profile' => $variant->socialProfile ? [
                'id' => $variant->socialProfile->id,
                'name' => $variant->socialProfile->name,
                'platform' => $variant->socialProfile->platform->value,
                'platform_label' => $variant->socialProfile->platform->label(),
                'is_assisted' => $variant->socialProfile->isAssistedChannel(),
            ] : null,
            'client_name' => $variant->post?->client?->name,
        ];
    }
}

