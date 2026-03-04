<?php

namespace TalksyPulse\Chat\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use TalksyPulse\Chat\Models\Conversation;
use TalksyPulse\Chat\Models\Message;
use TalksyPulse\Chat\Models\MessageStatus;
use TalksyPulse\Chat\Models\Reaction;
use TalksyPulse\Chat\Events\MessageSent;
use TalksyPulse\Chat\Events\MessageDeleted;
use TalksyPulse\Chat\Events\MessageReaction;

class MessageController extends Controller
{
    public function index(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        if (!$conversation->participants()->where('user_id', $user->id)->exists()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $messages = $conversation->messages()
            ->with(['sender', 'attachments', 'replyTo.sender', 'reactions.user'])
            ->when($request->input('before'), fn($q, $before) => $q->where('id', '<', $before))
            ->latest()
            ->paginate(config('messenger.messages_per_page', 50));

        $result = $messages->map(function ($msg) use ($user) {
            return $this->formatMessage($msg, $user);
        });

        return response()->json([
            'messages' => $result,
            'has_more' => $messages->hasMorePages(),
        ]);
    }

    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $request->validate([
            'body' => 'required_without:attachments|nullable|string|max:' . config('messenger.max_message_length', 5000),
            'type' => 'nullable|in:text,image,video,audio,file',
            'attachments' => 'nullable|array',
            'attachments.*' => 'integer|exists:' . config('messenger.table_prefix') . 'attachments,id',
        ]);

        $user = $request->user();
        if (!$conversation->participants()->where('user_id', $user->id)->exists()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'body' => $request->input('body', ''),
            'type' => $request->input('type', 'text'),
        ]);

        // Link uploaded attachments
        if ($request->has('attachments')) {
            \TalksyPulse\Chat\Models\Attachment::whereIn('id', $request->input('attachments'))
                ->update(['message_id' => $message->id]);
        }

        // Create message status for each participant
        $conversation->participants()
            ->where('user_id', '!=', $user->id)
            ->each(function ($participant) use ($message) {
            MessageStatus::create([
                'message_id' => $message->id,
                'user_id' => $participant->user_id,
                'status' => 'sent',
            ]);
        });

        // Touch conversation to update the ordering
        $conversation->touch();

        // Broadcast
        broadcast(new MessageSent($message))->toOthers();

        return response()->json([
            'message' => $this->formatMessage($message->fresh(['sender', 'attachments', 'replyTo.sender', 'reactions']), $user),
        ], 201);
    }

    public function update(Request $request, Message $message): JsonResponse
    {
        $user = $request->user();
        if ($message->sender_id !== $user->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate([
            'body' => 'required|string|max:' . config('messenger.max_message_length', 5000),
        ]);

        $message->update([
            'body' => $request->input('body'),
            'is_edited' => true,
        ]);

        broadcast(new MessageSent($message->fresh(['sender', 'attachments', 'replyTo.sender', 'reactions'])))->toOthers();

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, Message $message): JsonResponse
    {
        $user = $request->user();
        $forEveryone = $request->input('for_everyone', false);

        if ($forEveryone) {
            if ($message->sender_id !== $user->id) {
                return response()->json(['error' => 'Can only delete own messages for everyone'], 403);
            }
            $message->update([
                'deleted_at' => now(),
                'deleted_for_everyone' => true,
                'body' => null,
            ]);
            $message->attachments()->delete();

            broadcast(new MessageDeleted($message->id, $message->conversation_id, true))->toOthers();
        }
        else {
            // Soft delete for current user only (via status)
            $message->statuses()->where('user_id', $user->id)->delete();
        }

        return response()->json(['success' => true]);
    }

    public function reply(Request $request, Message $message): JsonResponse
    {
        $request->validate([
            'body' => 'required|string|max:' . config('messenger.max_message_length', 5000),
            'type' => 'nullable|in:text,image,video,audio,file',
        ]);

        $user = $request->user();
        $conversation = $message->conversation;

        if (!$conversation->participants()->where('user_id', $user->id)->exists()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $reply = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'body' => $request->input('body'),
            'type' => $request->input('type', 'text'),
            'reply_to_id' => $message->id,
        ]);

        $conversation->participants()
            ->where('user_id', '!=', $user->id)
            ->each(function ($participant) use ($reply) {
            MessageStatus::create([
                'message_id' => $reply->id,
                'user_id' => $participant->user_id,
                'status' => 'sent',
            ]);
        });

        $conversation->touch();
        broadcast(new MessageSent($reply))->toOthers();

        return response()->json([
            'message' => $this->formatMessage($reply->fresh(['sender', 'attachments', 'replyTo.sender', 'reactions']), $user),
        ], 201);
    }

    public function forward(Request $request, Message $message): JsonResponse
    {
        $request->validate([
            'conversation_ids' => 'required|array|min:1',
            'conversation_ids.*' => 'integer',
        ]);

        $user = $request->user();

        foreach ($request->input('conversation_ids') as $convId) {
            $conversation = Conversation::find($convId);
            if (!$conversation || !$conversation->participants()->where('user_id', $user->id)->exists()) {
                continue;
            }

            $forwarded = Message::create([
                'conversation_id' => $convId,
                'sender_id' => $user->id,
                'body' => $message->body,
                'type' => $message->type,
                'forwarded_from_id' => $message->id,
            ]);

            $conversation->participants()
                ->where('user_id', '!=', $user->id)
                ->each(function ($participant) use ($forwarded) {
                MessageStatus::create([
                    'message_id' => $forwarded->id,
                    'user_id' => $participant->user_id,
                    'status' => 'sent',
                ]);
            });

            $conversation->touch();
            broadcast(new MessageSent($forwarded))->toOthers();
        }

        return response()->json(['success' => true]);
    }

    public function react(Request $request, Message $message): JsonResponse
    {
        $request->validate(['emoji' => 'required|string|max:10']);

        $user = $request->user();
        $emoji = $request->input('emoji');

        $existing = Reaction::where('message_id', $message->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            if ($existing->emoji === $emoji) {
                $existing->delete();
                broadcast(new MessageReaction($message->id, $message->conversation_id, $user->id, $emoji, 'removed'))->toOthers();
                return response()->json(['action' => 'removed']);
            }
            $existing->update(['emoji' => $emoji]);
            broadcast(new MessageReaction($message->id, $message->conversation_id, $user->id, $emoji, 'updated'))->toOthers();
            return response()->json(['action' => 'updated']);
        }

        Reaction::create([
            'message_id' => $message->id,
            'user_id' => $user->id,
            'emoji' => $emoji,
        ]);

        broadcast(new MessageReaction($message->id, $message->conversation_id, $user->id, $emoji, 'added'))->toOthers();
        return response()->json(['action' => 'added']);
    }

    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = $request->input('q', '');

        if (strlen($query) < 2) {
            return response()->json(['messages' => []]);
        }

        $messages = Message::whereHas('conversation.participants', fn($q) => $q->where('user_id', $user->id))
            ->where('body', 'like', "%{$query}%")
            ->where('deleted_for_everyone', false)
            ->with(['sender', 'conversation'])
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn($msg) => [
        'id' => $msg->id,
        'body' => $msg->body,
        'sender_name' => $msg->sender->name,
        'conversation_id' => $msg->conversation_id,
        'conversation_title' => $msg->conversation->title,
        'created_at' => $msg->created_at->toISOString(),
        ]);

        return response()->json(['messages' => $messages]);
    }

    private function formatMessage(Message $msg, $user): array
    {
        return [
            'id' => $msg->id,
            'conversation_id' => $msg->conversation_id,
            'sender_id' => $msg->sender_id,
            'body' => $msg->deleted_for_everyone ? null : $msg->body,
            'type' => $msg->type,
            'is_edited' => $msg->is_edited,
            'is_deleted' => $msg->deleted_for_everyone,
            'is_own' => $msg->sender_id === $user->id,
            'is_forwarded' => $msg->forwarded_from_id !== null,
            'status' => $msg->sender_id === $user->id ? $msg->getOverallStatus() : null,
            'reply_to' => $msg->replyTo ? [
                'id' => $msg->replyTo->id,
                'body' => $msg->replyTo->body,
                'sender_name' => $msg->replyTo->sender ? $msg->replyTo->sender->name : 'Unknown',
                'sender_id' => $msg->replyTo->sender_id,
            ] : null,
            'attachments' => $msg->attachments ? $msg->attachments->map(fn($a) => [
        'id' => $a->id,
        'file_name' => $a->file_name,
        'url' => $a->url,
        'file_type' => $a->file_type,
        'file_size' => $a->file_size,
        'human_size' => $a->getHumanSize(),
        'mime_type' => $a->mime_type,
        'thumbnail_url' => $a->thumbnail_url,
        'is_image' => $a->isImage(),
        'is_video' => $a->isVideo(),
        'is_audio' => $a->isAudio(),
        ]) : [],
            'reactions' => $msg->reactions ? $msg->reactions->groupBy('emoji')->map(fn($group, $emoji) => [
        'emoji' => $emoji,
        'count' => $group->count(),
        'users' => $group->pluck('user_id'),
        'has_reacted' => $group->contains('user_id', $user->id),
        ])->values() : [],
            'sender' => $msg->sender ? [
                'id' => $msg->sender->id,
                'name' => $msg->sender->name,
                'avatar' => $msg->sender->avatar_url ?? null,
            ] : null,
            'created_at' => $msg->created_at->toISOString(),
            'time' => $msg->created_at->format('h:i A'),
            'date' => $msg->created_at->format('M d, Y'),
        ];
    }
}
