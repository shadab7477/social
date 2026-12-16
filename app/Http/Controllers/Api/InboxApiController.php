<?php

namespace App\Http\Controllers\Api;

use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\Inbox\SocialInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InboxApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $folder = (string) $request->query('folder', 'open');
        $search = trim((string) $request->query('search', ''));

        $base = Conversation::where('external_conversation_id', 'not like', 'demo_%');
        $counts = [
            'open' => (clone $base)->where('status', ConversationStatus::OPEN)->count(),
            'unread' => (clone $base)->where('is_unread', true)->count(),
            'resolved' => (clone $base)->where('status', ConversationStatus::RESOLVED)->count(),
        ];

        $query = Conversation::where('external_conversation_id', 'not like', 'demo_%')
            ->with(['socialProfile.client'])
            ->latest('last_activity_at');

        if ($folder === 'open') {
            $query->where('status', ConversationStatus::OPEN);
        } elseif ($folder === 'unread') {
            $query->where('is_unread', true);
        } elseif ($folder === 'resolved') {
            $query->where('status', ConversationStatus::RESOLVED);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('sender_name', 'like', "%{$search}%")
                    ->orWhere('snippet', 'like', "%{$search}%");
            });
        }

        $items = $query->take(40)->get()->map(fn (Conversation $c) => [
            'id' => $c->id,
            'sender_name' => $c->sender_name,
            'sender_avatar' => $c->sender_avatar,
            'snippet' => $c->snippet,
            'type' => $c->type?->value,
            'status' => $c->status?->value,
            'is_unread' => (bool) $c->is_unread,
            'last_activity_at' => $c->last_activity_at?->toIso8601String(),
            'profile' => $c->socialProfile ? [
                'id' => $c->socialProfile->id,
                'name' => $c->socialProfile->name,
                'platform' => $c->socialProfile->platform->value,
            ] : null,
        ])->values();

        return response()->json([
            'counts' => $counts,
            'conversations' => $items,
        ]);
    }

    public function show(int $conversationId): JsonResponse
    {
        $conversation = Conversation::with(['socialProfile', 'messages.sentByUser'])->findOrFail($conversationId);
        if ($conversation->is_unread) {
            $conversation->update(['is_unread' => false]);
        }

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'sender_name' => $conversation->sender_name,
                'status' => $conversation->status?->value,
                'type' => $conversation->type?->value,
                'profile_name' => $conversation->socialProfile?->name,
                'platform' => $conversation->socialProfile?->platform?->value,
            ],
            'messages' => $conversation->messages->map(fn ($m) => [
                'id' => $m->id,
                'direction' => $m->direction?->value ?? (string) $m->direction,
                'sender_name' => $m->sender_name ?? $m->sentByUser?->name ?? 'User',
                'body' => $m->body,
                'sent_at' => $m->sent_at?->toIso8601String() ?? $m->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function reply(int $conversationId, Request $request, SocialInboxService $inboxService): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $conversation = Conversation::with('socialProfile.connection')->findOrFail($conversationId);
        $message = $inboxService->sendReply($conversation, $request->user(), trim($validated['message']));

        return response()->json([
            'message' => 'Reply dispatched.',
            'item' => [
                'id' => $message->id,
                'direction' => 'outbound',
                'sender_name' => $request->user()->name,
                'body' => $message->body,
                'sent_at' => $message->sent_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function toggleStatus(int $conversationId): JsonResponse
    {
        $conversation = Conversation::findOrFail($conversationId);
        $next = $conversation->status === ConversationStatus::RESOLVED
            ? ConversationStatus::OPEN
            : ConversationStatus::RESOLVED;
        $conversation->update(['status' => $next]);

        return response()->json([
            'status' => $next->value,
            'message' => 'Conversation marked as ' . $next->value . '.',
        ]);
    }

    public function sync(SocialInboxService $inboxService): JsonResponse
    {
        $workspace = app('current_workspace');
        $count = $inboxService->syncIncomingComments($workspace);

        return response()->json([
            'message' => $count > 0 ? "Synced {$count} new social comment(s)." : 'No new comments or messages yet.',
            'ingested' => $count,
        ]);
    }
}

