<?php

use Illuminate\Support\Facades\Broadcast;
use TalksyPulse\Chat\Models\Participant;

Broadcast::channel('messenger.conversation.{conversationId}', function ($user, $conversationId) {
    return Participant::where('conversation_id', $conversationId)
    ->where('user_id', $user->id)
    ->exists();
});

Broadcast::channel('messenger.user.{userId}', function ($user, $userId) {
    return (int)$user->id === (int)$userId;
});

Broadcast::channel('messenger.online', function ($user) {
    return [
    'id' => $user->id,
    'name' => $user->name,
    ];
});
