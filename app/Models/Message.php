<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sender_id', 'receiver_id', 'body', 'image', 'video', 'audio', 'kind', 'client_id', 'reply_to_id', 'forwarded_from_id', 'read_at', 'edited_at'])]
class Message extends Model
{
    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'deleted_at' => 'datetime', 'edited_at' => 'datetime'];
    }

    public function reactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }

    /** The message this one was passed on from, when it was forwarded. */
    /**
     * The message a forward copies from: it has to be mine to see, and it has
     * to be something that still means the same thing somewhere else, so text
     * or a photo. A voice note or a video stays where it was recorded.
     */
    public static function forwardableFor(User $me, int $id): self
    {
        $source = static::query()->find($id);

        abort_if(
            $source === null || ($source->sender_id !== $me->id && $source->receiver_id !== $me->id),
            404,
        );

        $isText = $source->kind === 'text' && filled($source->body);
        $isPhoto = filled($source->image);

        abort_if(! $isText && ! $isPhoto, 422, __('الرسالة دي مش نص ولا صورة تنفع تتحوّل.'));

        return $source;
    }

    public function forwardedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'forwarded_from_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    /** A short text for the quote above a reply and for the chat list. */
    public function snippet(): string
    {
        if ($this->deleted_at) {
            return __('رسالة اتمسحت');
        }
        if ($this->kind === 'like') {
            return '👍';
        }
        if ($this->kind === 'voice') {
            return '🎤 '.__('رسالة صوتية');
        }
        if ($this->kind === 'video') {
            return '🎬 '.__('فيديو');
        }
        if ($this->body) {
            return \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $this->body), 80);
        }

        return '📷 '.__('صورة');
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

    public function videoUrl(): ?string
    {
        return \App\Services\MediaService::urlFor($this->video);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}
