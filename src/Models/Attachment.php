<?php

namespace TalksyPulse\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    protected $guarded = ['id'];

    public function getTable()
    {
        return config('messenger.table_prefix', 'messenger_') . 'attachments';
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function getUrlAttribute(): string
    {
        return asset('storage/' . $this->file_path);
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->thumbnail_path ? asset('storage/' . $this->thumbnail_path) : null;
    }

    public function isImage(): bool
    {
        return in_array($this->file_type, config('messenger.uploads.image_extensions', []));
    }

    public function isVideo(): bool
    {
        return in_array($this->file_type, config('messenger.uploads.video_extensions', []));
    }

    public function isAudio(): bool
    {
        return in_array($this->file_type, config('messenger.uploads.audio_extensions', []));
    }

    public function getHumanSize(): string
    {
        $bytes = $this->file_size;
        $units = ['B', 'KB', 'MB', 'GB'];
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        return round($bytes, 1) . ' ' . $units[$i];
    }
}
