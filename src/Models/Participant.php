<?php

namespace TalksyPulse\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Participant extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'last_read_at' => 'datetime',
        'joined_at' => 'datetime',
        'is_muted' => 'boolean',
        'is_pinned' => 'boolean',
    ];

    public function getTable()
    {
        return config('messenger.table_prefix', 'messenger_') . 'participants';
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('messenger.user_model', \App\Models\User::class));
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'owner']);
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }
}
