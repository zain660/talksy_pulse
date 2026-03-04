<?php

namespace TalksyPulse\Chat\Traits;

use TalksyPulse\Chat\Models\Conversation;
use TalksyPulse\Chat\Models\Contact;
use TalksyPulse\Chat\Models\Participant;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

trait Messageable
{
    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(
            Conversation::class ,
            config('messenger.table_prefix') . 'participants',
            'user_id',
            'conversation_id'
        )->withPivot('role', 'last_read_at', 'is_muted', 'is_pinned')
            ->withTimestamps();
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class , 'user_id');
    }

    public function messengerContacts(): HasMany
    {
        return $this->hasMany(Contact::class , 'user_id');
    }

    public function setOnline(): void
    {
        Cache::put('messenger_online_' . $this->id, true, now()->addSeconds(config('messenger.online_timeout', 120)));
        Cache::put('messenger_last_seen_' . $this->id, now()->toISOString(), now()->addDays(30));
    }

    public function setOffline(): void
    {
        Cache::forget('messenger_online_' . $this->id);
        Cache::put('messenger_last_seen_' . $this->id, now()->toISOString(), now()->addDays(30));
    }

    public function isOnline(): bool
    {
        return Cache::has('messenger_online_' . $this->id);
    }

    public function lastSeen(): ?string
    {
        return Cache::get('messenger_last_seen_' . $this->id);
    }

    public function getAvatarUrlAttribute(): string
    {
        if (isset($this->attributes['avatar']) && $this->attributes['avatar']) {
            return asset('storage/' . $this->attributes['avatar']);
        }
        return 'https://ui-avatars.com/api/?name=' . urlencode($this->name) . '&background=0D9488&color=fff&size=128';
    }

    public function findConversationWith($userId): ?Conversation
    {
        return $this->conversations()
            ->where('type', 'private')
            ->whereHas('participants', function ($q) use ($userId) {
            $q->where('user_id', $userId);
        })
            ->first();
    }
}
