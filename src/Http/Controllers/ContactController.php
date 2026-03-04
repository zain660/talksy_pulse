<?php

namespace TalksyPulse\Chat\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use TalksyPulse\Chat\Models\Contact;

class ContactController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $search = $request->input('search');

        $contacts = Contact::where('user_id', $user->id)
            ->where('is_blocked', false)
            ->with('contact')
            ->when($search, fn($q) => $q->whereHas('contact', fn($uq) => $uq->where('name', 'like', "%{$search}%")))
            ->orderBy('is_favorite', 'desc')
            ->get()
            ->map(fn($c) => [
        'id' => $c->id,
        'user_id' => $c->contact_id,
        'name' => $c->contact->name,
        'avatar' => $c->contact->avatar_url ?? null,
        'nickname' => $c->nickname,
        'is_favorite' => $c->is_favorite,
        'is_online' => method_exists($c->contact, 'isOnline') ? $c->contact->isOnline() : false,
        'last_seen' => method_exists($c->contact, 'lastSeen') ? $c->contact->lastSeen() : null,
        ]);

        return response()->json(['contacts' => $contacts]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['user_id' => 'required|exists:users,id']);

        $user = $request->user();

        if ($user->id == $request->input('user_id')) {
            return response()->json(['error' => 'Cannot add yourself'], 422);
        }

        $contact = Contact::firstOrCreate([
            'user_id' => $user->id,
            'contact_id' => $request->input('user_id'),
        ]);

        return response()->json(['contact' => $contact], 201);
    }

    public function destroy(Request $request, Contact $contact): JsonResponse
    {
        if ($contact->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $contact->delete();
        return response()->json(['success' => true]);
    }

    public function toggleBlock(Request $request, Contact $contact): JsonResponse
    {
        if ($contact->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $contact->update(['is_blocked' => !$contact->is_blocked]);
        return response()->json(['is_blocked' => $contact->fresh()->is_blocked]);
    }

    public function toggleFavorite(Request $request, Contact $contact): JsonResponse
    {
        if ($contact->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $contact->update(['is_favorite' => !$contact->is_favorite]);
        return response()->json(['is_favorite' => $contact->fresh()->is_favorite]);
    }

    public function searchUsers(Request $request): JsonResponse
    {
        $query = $request->input('q', '');
        $user = $request->user();

        if (strlen($query) < 2) {
            return response()->json(['users' => []]);
        }

        $userModel = config('messenger.user_model', \App\Models\User::class);

        $users = $userModel::where('id', '!=', $user->id)
            ->where(function ($q) use ($query) {
            $q->where('name', 'like', "%{$query}%")
                ->orWhere('email', 'like', "%{$query}%");
        })
            ->limit(20)
            ->get()
            ->map(fn($u) => [
        'id' => $u->id,
        'name' => $u->name,
        'email' => $u->email,
        'avatar' => $u->avatar_url ?? null,
        'is_online' => method_exists($u, 'isOnline') ? $u->isOnline() : false,
        ]);

        return response()->json(['users' => $users]);
    }
}
