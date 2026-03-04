<?php

namespace TalksyPulse\Chat\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $messageId;
    public int $conversationId;
    public bool $forEveryone;

    public function __construct(int $messageId, int $conversationId, bool $forEveryone = false)
    {
        $this->messageId = $messageId;
        $this->conversationId = $conversationId;
        $this->forEveryone = $forEveryone;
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
            'for_everyone' => $this->forEveryone,
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.deleted';
    }
}
