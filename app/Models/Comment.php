<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'post_id', 'parent_id', 'body', 'audio', 'edited_at', 'pinned_at'])]
class Comment extends Model
{
    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'pinned_at' => 'datetime'];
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

    /** Comments left out: what people the reader blocked wrote. */
    public function scopeNotBlockedBy($query, ?User $viewer)
    {
        if ($viewer === null) {
            return $query;
        }

        return $query->whereNotIn('user_id', $viewer->blockedUserIds());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return MorphMany<\App\Models\Reaction, $this> */
    public function reactions(): MorphMany
    {
        return $this->morphMany(Reaction::class, 'reactable');
    }

    /** @return HasMany<\App\Models\Comment, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
