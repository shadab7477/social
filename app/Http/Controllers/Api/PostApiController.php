<?php

namespace App\Http\Controllers\Api;

use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Jobs\Publishing\PublishPostVariantJob;
use App\Models\Post;
use App\Models\PostVariant;
use App\Models\SocialProfile;
use App\Services\AI\AIAssistantService;
use App\Services\Approvals\ApprovalService;
use App\Services\Publishing\PostCreationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PostApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = app('current_workspace');
        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));
        $platform = (string) $request->query('platform', '');
        $clientId = $request->query('client_id');

        $baseQuery = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id));

        $metrics = [
            'all' => (clone $baseQuery)->count(),
            'scheduled' => (clone $baseQuery)->where('status', PostStatus::SCHEDULED)->count(),
            'published' => (clone $baseQuery)->where('status', PostStatus::PUBLISHED)->count(),
            'failed' => (clone $baseQuery)->where('status', PostStatus::FAILED)->count(),
            'approved' => (clone $baseQuery)->where('status', PostStatus::APPROVED)->count(),
            'pending_approval' => (clone $baseQuery)->where('status', PostStatus::PENDING_APPROVAL)->count(),
            'draft' => (clone $baseQuery)->where('status', PostStatus::DRAFT)->count(),
        ];

        $query = PostVariant::whereHas('post', function ($q) use ($workspace, $clientId) {
            $q->where('workspace_id', $workspace->id);
            if (!empty($clientId)) {
                $q->where('client_id', (int) $clientId);
            }
        })->with(['post.client', 'socialProfile', 'mediaAssets']);

        if ($status !== '' && $status !== 'all') {
            $statusEnum = PostStatus::tryFrom($status);
            if ($statusEnum) {
                $query->where('status', $statusEnum);
            }
        }

        if ($platform !== '') {
            $query->whereHas('socialProfile', fn ($q) => $q->where('platform', $platform));
        }

        if ($search !== '') {
            $term = "%{$search}%";
            $query->where(function ($q) use ($term) {
                $q->where('custom_caption', 'like', $term)
                    ->orWhereHas('post', fn ($pq) => $pq->where('base_caption', 'like', $term)
                        ->orWhere('title', 'like', $term));
            });
        }

        $variants = $query->latest('updated_at')->paginate(25);

        return response()->json([
            'metrics' => $metrics,
            'items' => $variants->getCollection()->map(fn (PostVariant $v) => $this->serializeVariant($v))->values(),
            'pagination' => [
                'current_page' => $variants->currentPage(),
                'last_page' => $variants->lastPage(),
                'total' => $variants->total(),
            ],
        ]);
    }

    public function store(
        Request $request,
        PostCreationService $creationService,
        ApprovalService $approvalService
    ): JsonResponse {
        $workspace = app('current_workspace');
        $user = $request->user();

        $validated = $request->validate([
            'profile_ids' => ['required', 'array', 'min:1'],
            'profile_ids.*' => ['integer'],
            'client_id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:255'],
            'base_caption' => ['required', 'string', 'min:1', 'max:10000'],
            'destination_link' => ['nullable', 'url', 'max:1024'],
            'action' => ['required', 'in:publish_now,schedule,draft,submit_approval'],
            'scheduled_at' => ['nullable', 'date'],
            'media_asset_ids' => ['nullable', 'array'],
            'media_asset_ids.*' => ['integer'],
            'variant_captions' => ['nullable', 'array'],
            'variant_settings' => ['nullable', 'array'],
        ]);

        // Ensure all selected profiles belong to the active workspace
        $validProfiles = SocialProfile::whereIn('id', $validated['profile_ids'])->get();
        $validProfileIds = $validProfiles->pluck('id')->all();
        if (empty($validProfileIds)) {
            return response()->json(['message' => 'Selected profiles were not found in this workspace.'], 422);
        }

        $variantSettings = $validated['variant_settings'] ?? [];
        $variantCaptions = $validated['variant_captions'] ?? [];
        foreach ($validProfiles as $prof) {
            $plat = $prof->platform instanceof \App\Enums\SocialPlatform ? $prof->platform->value : (string) $prof->platform;
            if ($plat === 'youtube' && empty(trim((string) ($variantSettings[$prof->id]['title'] ?? '')))) {
                $effCaption = trim((string) ($variantCaptions[$prof->id] ?? $validated['base_caption']));
                $firstLine = trim(strtok($effCaption, "\r\n") ?: '');
                $variantSettings[$prof->id]['title'] = mb_substr($firstLine ?: ($validated['title'] ?? 'New YouTube Video'), 0, 100);
            }
        }

        $action = $validated['action'];
        $status = match ($action) {
            'publish_now' => PostStatus::QUEUED,
            'schedule' => PostStatus::SCHEDULED,
            'submit_approval' => PostStatus::PENDING_APPROVAL,
            default => PostStatus::DRAFT,
        };

        $post = $creationService->createPost($workspace, $user, [
            'profile_ids' => $validProfileIds,
            'client_id' => $validated['client_id'] ?? null,
            'title' => $validated['title'] ?? null,
            'base_caption' => $validated['base_caption'],
            'destination_link' => $validated['destination_link'] ?? null,
            'status' => $status,
            'scheduled_at' => $validated['scheduled_at'] ?? null,
            'timezone' => $workspace->timezone ?: 'Asia/Kolkata',
            'requires_approval' => $action === 'submit_approval',
            'media_asset_ids' => $validated['media_asset_ids'] ?? [],
            'variant_captions' => $variantCaptions,
            'variant_settings' => $variantSettings,
        ]);

        if ($action === 'submit_approval') {
            $approvalService->submitForApproval($post, $user);
        } elseif ($action === 'publish_now') {
            foreach ($post->variants as $variant) {
                if (!$variant->socialProfile?->isAssistedChannel()) {
                    PublishPostVariantJob::dispatchSync($variant->id, (string) Str::uuid());
                } else {
                    $variant->update(['status' => PostStatus::APPROVED]);
                }
            }
        }

        $post->load(['variants.socialProfile', 'variants.mediaAssets', 'client']);

        return response()->json([
            'message' => match ($action) {
                'publish_now' => 'Post processed for publishing.',
                'schedule' => 'Post scheduled successfully.',
                'submit_approval' => 'Post submitted for approval.',
                default => 'Draft saved.',
            },
            'post' => [
                'id' => $post->id,
                'status' => $post->status->value,
                'variants' => $post->variants->map(fn (PostVariant $v) => $this->serializeVariant($v))->values(),
            ],
        ], 201);
    }

    public function generateAi(Request $request, AIAssistantService $aiService): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:caption,rewrite,hashtags'],
            'topic' => ['required', 'string', 'min:2', 'max:2000'],
            'tone' => ['nullable', 'string', 'max:50'],
            'platform' => ['nullable', 'string', 'max:50'],
        ]);

        $workspace = app('current_workspace');
        $tone = $validated['tone'] ?? 'engaging';
        $platform = $validated['platform'] ?? 'general';

        try {
            if ($validated['action'] === 'rewrite') {
                $text = $aiService->rewriteContent($workspace, $validated['topic'], $tone === 'urgent' ? 'punchier' : 'shorter');
            } elseif ($validated['action'] === 'hashtags') {
                $tags = $aiService->generateHashtags($workspace, $validated['topic'], 8, $platform);
                $text = implode(' ', $tags);
            } else {
                $text = $aiService->generateCaption($workspace, $validated['topic'], $tone, $platform);
            }

            return response()->json(['content' => $text]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Live AI unavailable: ' . $e->getMessage(),
            ], 502);
        }
    }

    public function retryVariant(int $variantId): JsonResponse
    {
        $workspace = app('current_workspace');
        $variant = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->findOrFail($variantId);

        $variant->update(['status' => PostStatus::QUEUED]);
        PublishPostVariantJob::dispatchSync($variant->id, (string) Str::uuid());
        $variant->refresh()->load(['post.client', 'socialProfile', 'mediaAssets']);

        return response()->json([
            'message' => $variant->status === PostStatus::PUBLISHED
                ? 'Variant published successfully.'
                : ($variant->error_message ?: 'Publishing failed.'),
            'variant' => $this->serializeVariant($variant),
        ]);
    }

    public function markAssistedPosted(int $variantId, Request $request): JsonResponse
    {
        $workspace = app('current_workspace');
        $variant = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->findOrFail($variantId);

        $validated = $request->validate([
            'external_post_url' => ['nullable', 'url', 'max:1024'],
        ]);

        $variant->update([
            'status' => PostStatus::PUBLISHED,
            'published_at' => now(),
            'external_post_url' => $validated['external_post_url'] ?? $variant->socialProfile?->assistedTargetUrl(),
            'error_message' => null,
        ]);

        $variant->post->update(['status' => PostStatus::PUBLISHED]);
        $variant->refresh()->load(['post.client', 'socialProfile', 'mediaAssets']);

        return response()->json([
            'message' => 'Marked as posted.',
            'variant' => $this->serializeVariant($variant),
        ]);
    }

    public function duplicatePost(int $postId, Request $request, PostCreationService $creationService): JsonResponse
    {
        $post = Post::findOrFail($postId);
        $copy = $creationService->duplicatePost($post, $request->user());

        return response()->json([
            'message' => 'Post duplicated into drafts.',
            'post_id' => $copy->id,
        ], 201);
    }

    public function deleteVariant(int $variantId): JsonResponse
    {
        $workspace = app('current_workspace');
        $variant = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->findOrFail($variantId);

        $variant->delete();

        return response()->json(['message' => 'Post variant deleted.']);
    }

    public function calendar(Request $request): JsonResponse
    {
        $workspace = app('current_workspace');
        $start = $request->query('from')
            ? Carbon::parse((string) $request->query('from'))->startOfDay()
            : now()->startOfMonth();
        $end = $request->query('to')
            ? Carbon::parse((string) $request->query('to'))->endOfDay()
            : now()->endOfMonth();

        $clientId = $request->query('client_id');
        $platform = (string) $request->query('platform', '');
        $status = (string) $request->query('status', '');

        $query = PostVariant::whereHas('post', function ($q) use ($workspace, $clientId) {
            $q->where('workspace_id', $workspace->id);
            if (!empty($clientId)) {
                $q->where('client_id', (int) $clientId);
            }
        })
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('scheduled_at', [$start, $end])
                    ->orWhereBetween('published_at', [$start, $end])
                    ->orWhere(function ($sub) use ($start, $end) {
                        $sub->whereNull('scheduled_at')
                            ->whereNull('published_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            });

        if ($platform !== '') {
            $query->whereHas('socialProfile', fn ($q) => $q->where('platform', $platform));
        }

        if ($status !== '' && $status !== 'all') {
            $statusEnum = PostStatus::tryFrom($status);
            if ($statusEnum) {
                $query->where('status', $statusEnum);
            }
        }

        $variants = $query
            ->with(['post.client', 'socialProfile', 'mediaAssets'])
            ->orderByRaw('COALESCE(scheduled_at, published_at, created_at) ASC')
            ->get()
            ->map(fn (PostVariant $v) => $this->serializeVariant($v))
            ->values();

        return response()->json([
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'events' => $variants,
        ]);
    }

    public function reschedule(int $variantId, Request $request): JsonResponse
    {
        $workspace = app('current_workspace');
        $variant = PostVariant::whereHas('post', fn ($q) => $q->where('workspace_id', $workspace->id))
            ->findOrFail($variantId);

        $validated = $request->validate([
            'scheduled_at' => ['required', 'date'],
        ]);

        $newDate = Carbon::parse($validated['scheduled_at']);
        $variant->update([
            'scheduled_at' => $newDate,
            'status' => PostStatus::SCHEDULED,
        ]);
        $variant->post->update(['scheduled_at' => $newDate]);

        return response()->json([
            'message' => 'Post rescheduled.',
            'variant' => $this->serializeVariant($variant->fresh(['post.client', 'socialProfile', 'mediaAssets'])),
        ]);
    }

    private function serializeVariant(PostVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'post_id' => $variant->post_id,
            'title' => $variant->post?->title,
            'caption' => $variant->getEffectiveCaption(),
            'status' => $variant->status->value,
            'status_label' => $variant->status->label(),
            'scheduled_at' => $variant->scheduled_at?->toIso8601String(),
            'published_at' => $variant->published_at?->toIso8601String(),
            'created_at' => $variant->created_at?->toIso8601String(),
            'error_message' => $variant->error_message,
            'external_post_url' => $variant->external_post_url,
            'client_name' => $variant->post?->client?->name,
            'media' => $variant->mediaAssets->map(fn ($m) => [
                'id' => $m->id,
                'url' => $m->public_url,
                'type' => $m->media_type,
                'file_name' => $m->file_name,
            ])->values(),
            'profile' => $variant->socialProfile ? [
                'id' => $variant->socialProfile->id,
                'name' => $variant->socialProfile->name,
                'username' => $variant->socialProfile->username,
                'platform' => $variant->socialProfile->platform->value,
                'platform_label' => $variant->socialProfile->platform->label(),
                'is_assisted' => $variant->socialProfile->isAssistedChannel(),
                'assisted_target_url' => $variant->socialProfile->assistedTargetUrl(),
            ] : null,
        ];
    }
}

