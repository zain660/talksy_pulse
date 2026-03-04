<?php

namespace TalksyPulse\Chat\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use TalksyPulse\Chat\Models\Message;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $message;
    public $sender;

    public function __construct(Message $message)
    {
        $this->message = $message->load(['sender', 'attachments', 'replyTo.sender', 'reactions']);
        $this->sender = $message->sender;
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('messenger.conversation.' . $this->message->conversation_id),
        ];
    }

    public function broadcastWith(): array
    {
        return [
            'message' => [
                'id' => $this->message->id,
                'conversation_id' => $this->message->conversation_id,
                'sender_id' => $this->message->sender_id,
                'body' => $this->message->body,
                'type' => $this->message->type,
                'is_edited' => $this->message->is_edited,
                'reply_to' => $this->message->replyTo ? [
                    'id' => $this->message->replyTo->id,
                    'body' => $this->message->replyTo->body,
                    'sender' => ['id' => $this->message->replyTo->sender->id, 'name' => $this->message->replyTo->sender->name],
                ] : null,
                'attachments' => $this->message->attachments->map(fn($a) => [
        'id' => $a->id,
        'file_name' => $a->file_name,
        'file_path' => $a->url,
        'file_type' => $a->file_type,
        'file_size' => $a->file_size,
        'mime_type' => $a->mime_type,
        'thumbnail_path' => $a->thumbnail_url,
        ]),
                'reactions' => $this->message->reactions->groupBy('emoji')->map(fn($group) => [
        'emoji' => $group->first()->emoji,
        'count' => $group->count(),
        'users' => $group->pluck('user_id'),
        ])->values(),
                'sender' => [
                    'id' => $this->sender->id,
                    'name' => $this->sender->name,
                    'avatar' => $this->sender->avatar_url ?? null,
                ],
                'created_at' => $this->message->created_at->toISOString(),
            ],
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }
}
