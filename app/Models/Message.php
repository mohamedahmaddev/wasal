<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sender_id', 'receiver_id', 'body', 'image', 'audio', 'kind', 'client_id', 'read_at'])]
class Message extends Model
{
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function imageThumbUrl(): ?string
    {
        return \App\Services\MediaService::thumbUrlFor($this->image);
    }

    public function imageUrl(): ?string
    {
        return \App\Services\MediaService::urlFor($this->image);
    }

    public function audioUrl(): ?string
    {
        return \App\Services\MediaService::urlFor($this->audio);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}
