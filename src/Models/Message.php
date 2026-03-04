<?php

namespace TalksyPulse\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_edited' => 'boolean',
        'deleted_for_everyone' => 'boolean',
        'deleted_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function getTable()
    {
        return config('messenger.table_prefix', 'messenger_') . 'messages';
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(config('messenger.user_model', \App\Models\User::class), 'sender_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class , 'reply_to_id');
    }

    public function forwardedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class , 'forwarded_from_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function statuses(): HasMany
    {
        return $this->hasMany(MessageStatus::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class);
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    public function isMedia(): bool
    {
        return in_array($this->type, ['image', 'video', 'audio', 'file']);
    }

    public function getStatusFor($userId): string
    {
        $status = $this->statuses()->where('user_id', $userId)->first();
        return $status ? $status->status : 'sent';
    }

    public function getOverallStatus(): string
    {
        $statuses = $this->statuses;
        if ($statuses->isEmpty())
            return 'sent';
        if ($statuses->every(fn($s) => $s->status === 'read'))
            return 'read';
        if ($statuses->every(fn($s) => in_array($s->status, ['delivered', 'read'])))
            return 'delivered';
        return 'sent';
    }
}
