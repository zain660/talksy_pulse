<?php

namespace TalksyPulse\Chat\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use TalksyPulse\Chat\Models\Conversation;
use TalksyPulse\Chat\Models\Participant;
use TalksyPulse\Chat\Models\Message;

class GroupController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'title' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'members' => 'required|array|min:1',
            'members.*' => 'integer|exists:users,id',
        ]);

        $user = $request->user();

        $conversation = Conversation::create([
            'type' => 'group',
            'title' => $request->input('title'),
            'description' => $request->input('description'),
            'created_by' => $user->id,
        ]);

        // Add creator as owner
        Participant::create([
            'conversation_id' => $conversation->id,
            'user_id' => $user->id,
            'role' => 'owner',
        ]);

        // Add members
        foreach ($request->input('members') as $memberId) {
            if ($memberId == $user->id)
                continue;
            Participant::create([
                'conversation_id' => $conversation->id,
                'user_id' => $memberId,
                'role' => 'member',
            ]);
        }

        // System message
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'body' => $user->name . ' created group "' . $conversation->title . '"',
            'type' => 'system',
        ]);

        return response()->json(['conversation' => ['id' => $conversation->id]], 201);
    }

    public function update(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participants()->where('user_id', $user->id)->first();

        if (!$participant || !$participant->isAdmin()) {
            return response()->json(['error' => 'Only admins can update the group'], 403);
        }

        $request->validate([
            'title' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:500',
        ]);

        $conversation->update($request->only(['title', 'description']));

        return response()->json(['success' => true]);
    }

    public function addMembers(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participants()->where('user_id', $user->id)->first();

        if (!$participant || !$participant->isAdmin()) {
            return response()->json(['error' => 'Only admins can add members'], 403);
        }

        $request->validate([
            'members' => 'required|array|min:1',
            'members.*' => 'integer|exists:users,id',
        ]);

        $added = [];
        foreach ($request->input('members') as $memberId) {
            if (!$conversation->participants()->where('user_id', $memberId)->exists()) {
                Participant::create([
                    'conversation_id' => $conversation->id,
                    'user_id' => $memberId,
                    'role' => 'member',
                ]);
                $added[] = $memberId;
            }
        }

        if (!empty($added)) {
            $userModel = config('messenger.user_model');
            $names = $userModel::whereIn('id', $added)->pluck('name')->join(', ');
            Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $user->id,
                'body' => $user->name . ' added ' . $names,
                'type' => 'system',
            ]);
        }

        return response()->json(['success' => true, 'added' => $added]);
    }

    public function removeMember(Request $request, Conversation $conversation, $userId): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participants()->where('user_id', $user->id)->first();

        if (!$participant || !$participant->isAdmin()) {
            return response()->json(['error' => 'Only admins can remove members'], 403);
        }

        $target = $conversation->participants()->where('user_id', $userId)->first();
        if (!$target) {
            return response()->json(['error' => 'User not in group'], 404);
        }

        if ($target->isOwner()) {
            return response()->json(['error' => 'Cannot remove the owner'], 403);
        }

        $target->delete();

        $userModel = config('messenger.user_model');
        $removedUser = $userModel::find($userId);
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'body' => $user->name . ' removed ' . ($removedUser ? $removedUser->name : 'a member'),
            'type' => 'system',
        ]);

        return response()->json(['success' => true]);
    }

    public function updateRole(Request $request, Conversation $conversation, $userId): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participants()->where('user_id', $user->id)->first();

        if (!$participant || !$participant->isOwner()) {
            return response()->json(['error' => 'Only the owner can change roles'], 403);
        }

        $request->validate(['role' => 'required|in:member,admin']);

        $conversation->participants()
            ->where('user_id', $userId)
            ->update(['role' => $request->input('role')]);

        return response()->json(['success' => true]);
    }

    public function leave(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participants()->where('user_id', $user->id)->first();

        if (!$participant) {
            return response()->json(['error' => 'Not a member'], 404);
        }

        if ($participant->isOwner()) {
            // Transfer ownership to the next admin or oldest member
            $next = $conversation->participants()
                ->where('user_id', '!=', $user->id)
                ->orderByRaw("FIELD(role, 'admin', 'member')")
                ->oldest()
                ->first();

            if ($next) {
                $next->update(['role' => 'owner']);
            }
            else {
                $conversation->delete();
                return response()->json(['success' => true, 'deleted' => true]);
            }
        }

        $participant->delete();

        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'body' => $user->name . ' left the group',
            'type' => 'system',
        ]);

        return response()->json(['success' => true]);
    }
}
