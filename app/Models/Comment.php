<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'post_id', 'parent_id', 'body', 'audio', 'edited_at'])]
class Comment extends Model
{
    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }

    /** Body with clickable @names, safe for {!! !!} output. */
    public function linkedBody(): string
    {
        return nl2br(\App\Support\Mentions::linkify($this->body));
    }

    public function audioUrl(): ?string
    {
        return \App\Services\MediaService::urlFor($this->audio);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
