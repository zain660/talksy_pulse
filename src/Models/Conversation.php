<?php

namespace TalksyPulse\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Conversation extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function getTable()
    {
        return config('messenger.table_prefix', 'messenger_') . 'conversations';
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function users(): BelongsToMany
    {
        $userModel = config('messenger.user_model', \App\Models\User::class);
        return $this->belongsToMany($userModel, config('messenger.table_prefix') . 'participants', 'conversation_id', 'user_id')
            ->withPivot('role', 'last_read_at', 'is_muted', 'is_pinned')
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(config('messenger.user_model'), 'created_by');
    }

    public function latestMessage(): HasMany
    {
        return $this->hasMany(Message::class)->latest()->limit(1);
    }

    public function unreadCountFor($userId): int
    {
        $participant = $this->participants()->where('user_id', $userId)->first();
        if (!$participant || !$participant->last_read_at) {
            return $this->messages()->where('sender_id', '!=', $userId)->count();
        }
        return $this->messages()
            ->where('sender_id', '!=', $userId)
            ->where('created_at', '>', $participant->last_read_at)
            ->count();
    }

    public function isGroup(): bool
    {
        return $this->type === 'group';
    }

    public function getOtherParticipant($userId)
    {
        return $this->participants()->where('user_id', '!=', $userId)->first();
    }
}
