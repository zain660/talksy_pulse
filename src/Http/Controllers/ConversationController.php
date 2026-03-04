<?php

namespace TalksyPulse\Chat\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use TalksyPulse\Chat\Models\Conversation;
use TalksyPulse\Chat\Models\Participant;
use TalksyPulse\Chat\Models\Message;
use TalksyPulse\Chat\Events\MessageRead;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $search = $request->input('search');

        $conversations = $user->conversations()
            ->with(['participants.user', 'messages' => function ($q) {
            $q->latest()->limit(1);
        }, 'messages.sender', 'messages.attachments'])
            ->when($search, function ($q) use ($search) {
            $q->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhereHas('participants.user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%");
                }
                );
            }
            );
        })
            ->latest('updated_at')
            ->paginate(config('messenger.conversations_per_page', 25));

        $result = $conversations->map(function ($conv) use ($user) {
            $lastMessage = $conv->messages->first();
            $otherParticipant = $conv->isGroup() ? null : $conv->getOtherParticipant($user->id);
            $otherUser = $otherParticipant ? $otherParticipant->user : null;

            return [
            'id' => $conv->id,
            'type' => $conv->type,
            'title' => $conv->isGroup() ? $conv->title : ($otherUser ? $otherUser->name : 'Unknown'),
            'avatar' => $conv->isGroup() ? $conv->avatar : ($otherUser ? ($otherUser->avatar_url ?? null) : null),
            'description' => $conv->description,
            'is_muted' => (bool)$conv->pivot->is_muted,
            'is_pinned' => (bool)$conv->pivot->is_pinned,
            'unread_count' => $conv->unreadCountFor($user->id),
            'other_user_id' => $otherUser ? $otherUser->id : null,
            'is_online' => $otherUser && method_exists($otherUser, 'isOnline') ? $otherUser->isOnline() : false,
            'last_seen' => $otherUser && method_exists($otherUser, 'lastSeen') ? $otherUser->lastSeen() : null,
            'last_message' => $lastMessage ? [
            'id' => $lastMessage->id,
            'body' => $lastMessage->deleted_for_everyone ? 'This message was deleted' : $lastMessage->body,
            'type' => $lastMessage->type,
            'sender_id' => $lastMessage->sender_id,
            'sender_name' => $lastMessage->sender ? $lastMessage->sender->name : 'Unknown',
            'created_at' => $lastMessage->created_at->toISOString(),
            'has_attachment' => $lastMessage->attachments->isNotEmpty(),
            ] : null,
            'participants_count' => $conv->participants->count(),
            'updated_at' => $conv->updated_at->toISOString(),
            ];
        });

        return response()->json([
            'conversations' => $result,
            'has_more' => $conversations->hasMorePages(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $user = $request->user();
        $otherUserId = $request->input('user_id');

        // Check if private conversation already exists
        $existing = Conversation::where('type', 'private')
            ->whereHas('participants', fn($q) => $q->where('user_id', $user->id))
            ->whereHas('participants', fn($q) => $q->where('user_id', $otherUserId))
            ->first();

        if ($existing) {
            return response()->json(['conversation' => ['id' => $existing->id]], 200);
        }

        $conversation = Conversation::create([
            'type' => 'private',
            'created_by' => $user->id,
        ]);

        Participant::create([
            'conversation_id' => $conversation->id,
            'user_id' => $user->id,
            'role' => 'member',
        ]);

        Participant::create([
            'conversation_id' => $conversation->id,
            'user_id' => $otherUserId,
            'role' => 'member',
        ]);

        return response()->json(['conversation' => ['id' => $conversation->id]], 201);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        if (!$conversation->participants()->where('user_id', $user->id)->exists()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $conversation->load('participants.user');
        $otherParticipant = $conversation->isGroup() ? null : $conversation->getOtherParticipant($user->id);
        $otherUser = $otherParticipant ? $otherParticipant->user : null;

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'type' => $conversation->type,
                'title' => $conversation->isGroup() ? $conversation->title : ($otherUser ? $otherUser->name : 'Unknown'),
                'avatar' => $conversation->isGroup() ? $conversation->avatar : ($otherUser ? ($otherUser->avatar_url ?? null) : null),
                'description' => $conversation->description,
                'is_online' => $otherUser && method_exists($otherUser, 'isOnline') ? $otherUser->isOnline() : false,
                'last_seen' => $otherUser && method_exists($otherUser, 'lastSeen') ? $otherUser->lastSeen() : null,
                'other_user_id' => $otherUser ? $otherUser->id : null,
                'participants' => $conversation->participants->map(fn($p) => [
        'id' => $p->user_id,
        'name' => $p->user->name,
        'avatar' => $p->user->avatar_url ?? null,
        'role' => $p->role,
        'is_online' => method_exists($p->user, 'isOnline') ? $p->user->isOnline() : false,
        ]),
            ],
        ]);
    }

    public function update(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participants()->where('user_id', $user->id)->first();

        if (!$participant) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if ($conversation->isGroup() && !$participant->isAdmin()) {
            return response()->json(['error' => 'Only admins can update group settings'], 403);
        }

        $conversation->update($request->only(['title', 'description']));

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participants()->where('user_id', $user->id)->first();

        if (!$participant) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // For private chats, remove participant. For groups, only owner can delete.
        if ($conversation->isGroup()) {
            if (!$participant->isOwner()) {
                return response()->json(['error' => 'Only the owner can delete a group'], 403);
            }
            $conversation->delete();
        }
        else {
            $participant->delete();
        }

        return response()->json(['success' => true]);
    }

    public function toggleMute(Request $request, Conversation $conversation): JsonResponse
    {
        $participant = $conversation->participants()->where('user_id', $request->user()->id)->first();
        if (!$participant)
            return response()->json(['error' => 'Unauthorized'], 403);

        $participant->update(['is_muted' => !$participant->is_muted]);

        return response()->json(['is_muted' => $participant->fresh()->is_muted]);
    }

    public function togglePin(Request $request, Conversation $conversation): JsonResponse
    {
        $participant = $conversation->participants()->where('user_id', $request->user()->id)->first();
        if (!$participant)
            return response()->json(['error' => 'Unauthorized'], 403);

        $participant->update(['is_pinned' => !$participant->is_pinned]);

        return response()->json(['is_pinned' => $participant->fresh()->is_pinned]);
    }

    public function markAsRead(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participants()->where('user_id', $user->id)->first();
        if (!$participant)
            return response()->json(['error' => 'Unauthorized'], 403);

        $participant->update(['last_read_at' => now()]);

        // Update message statuses
        $conversation->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereHas('statuses', function ($q) use ($user) {
            $q->where('user_id', $user->id)->where('status', '!=', 'read');
        })
            ->each(function ($message) use ($user) {
            $message->statuses()->where('user_id', $user->id)->update([
                'status' => 'read',
                'read_at' => now(),
            ]);
        });

        broadcast(new MessageRead($conversation->id, $user->id))->toOthers();

        return response()->json(['success' => true]);
    }
}
