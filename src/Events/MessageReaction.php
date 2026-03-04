<?php

namespace TalksyPulse\Chat\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageReaction implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $messageId;
    public int $conversationId;
    public int $userId;
    public string $emoji;
    public string $action;

    public function __construct(int $messageId, int $conversationId, int $userId, string $emoji, string $action = 'added')
    {
        $this->messageId = $messageId;
        $this->conversationId = $conversationId;
        $this->userId = $userId;
        $this->emoji = $emoji;
        $this->action = $action;
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('messenger.conversation.' . $this->conversationId)];
    }

    public function broadcastWith(): array
    {
        return [
            'message_id' => $this->messageId,
            'conversation_id' => $this->conversationId,
            'user_id' => $this->userId,
            'emoji' => $this->emoji,
            'action' => $this->action,
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.reaction';
    }
}
