<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A pin on the profile: a title and a handful of stories the owner chose from
 * their archive. Unlike a story it never expires, so it is what people browse
 * after the ring has gone.
 */
#[Fillable(['user_id', 'title', 'cover_story_id'])]
class StoryHighlight extends Model
{
    /** A highlight is meant to be scanned in one tap, not scrolled. */
    public const MAX_ITEMS = 20;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Story, $this> */
    public function stories(): BelongsToMany
    {
        return $this->belongsToMany(Story::class, 'story_highlight_items')
            ->withTimestamps()
            ->orderBy('stories.created_at');
    }

    /**
     * The cover the profile ring shows: the story the owner picked, or the
     * newest one when they never picked (or their pick left the highlight).
     */
    public function cover(): ?Story
    {
        $stories = $this->relationLoaded('stories') ? $this->stories : $this->stories()->get();

        if ($this->cover_story_id) {
            $chosen = $stories->firstWhere('id', $this->cover_story_id);

            if ($chosen) {
                return $chosen;
            }
        }

        return $stories->last();
    }

    public function coverUrl(): ?string
    {
        return $this->cover()?->imageThumbUrl();
    }

    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'count' => $this->stories_count ?? $this->stories->count(),
            'cover' => $this->coverUrl(),
            'cover_story_id' => $this->cover()?->id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
