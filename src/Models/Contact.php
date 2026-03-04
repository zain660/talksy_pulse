<?php

namespace TalksyPulse\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contact extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_blocked' => 'boolean',
        'is_favorite' => 'boolean',
    ];

    public function getTable()
    {
        return config('messenger.table_prefix', 'messenger_') . 'contacts';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('messenger.user_model', \App\Models\User::class));
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(config('messenger.user_model', \App\Models\User::class), 'contact_id');
    }
}
