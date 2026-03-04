<?php

namespace TalksyPulse\Chat\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use TalksyPulse\Chat\Events\UserTyping;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar_url ?? null,
                'about' => $user->about ?? 'Hey there! I am using Messenger',
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'nullable|string|max:255',
            'about' => 'nullable|string|max:500',
        ]);

        $user = $request->user();
        $user->update($request->only(['name', 'about']));

        return response()->json(['success' => true]);
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => 'required|image|max:2048',
        ]);

        $user = $request->user();
        $path = $request->file('avatar')->store('messenger/avatars', 'public');
        $user->update(['avatar' => $path]);

        return response()->json([
            'avatar_url' => asset('storage/' . $path),
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $user = $request->user();
        if (method_exists($user, 'setOnline')) {
            $user->setOnline();
        }

        return response()->json(['success' => true]);
    }

    public function typing(Request $request): JsonResponse
    {
        $request->validate([
            'conversation_id' => 'required|integer',
            'is_typing' => 'required|boolean',
        ]);

        $user = $request->user();

        broadcast(new UserTyping(
            $request->input('conversation_id'),
            $user->id,
            $user->name,
            $request->input('is_typing')
            ))->toOthers();

        return response()->json(['success' => true]);
    }
}
