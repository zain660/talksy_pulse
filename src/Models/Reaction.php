<?php

namespace TalksyPulse\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reaction extends Model
{
    protected $guarded = ['id'];

    public function getTable()
    {
        return config('messenger.table_prefix', 'messenger_') . 'reactions';
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('messenger.user_model', \App\Models\User::class));
    }
}
