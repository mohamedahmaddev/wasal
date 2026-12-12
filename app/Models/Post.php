<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['user_id', 'group_id', 'page_id', 'body', 'image', 'repost_of_id', 'edited_at', 'pinned_at', 'archived_at'])]
class Post extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'pinned_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    /**
     * An archived post is off the profile and out of every list, for everyone,
     * until its owner brings it back. The archive screen asks for it by name.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('archived', fn (Builder $query) => $query->whereNull('posts.archived_at'));
    }

    /** Archived posts too: for the archive itself, the data copy and deletion. */
    /**
     * A private account's posts reach only the people it approved: its
     * followers, and the author themselves.
     */
    public function scopeVisibleTo(Builder $query, ?User $viewer): Builder
    {
        $mine = $viewer === null
            ? []
            : array_merge($viewer->following()->pluck('users.id')->all(), [$viewer->id]);

        return $query->where(function (Builder $q) use ($mine) {
            $q->whereHas('user', fn (Builder $u) => $u->where('is_private', false));

            if ($mine !== []) {
                $q->orWhereIn('posts.user_id', $mine);
            }
        });
    }

    /**
     * One post, not a query: a private author's post opens for the people they
     * approved and for them, and for nobody else. A guest counts as nobody.
     */
    public function visibleToViewer(?User $viewer): bool
    {
        $author = $this->user;

        if ($author === null) {
            return true;
        }

        return $viewer === null ? ! $author->is_private : $author->visibleTo($viewer);
    }

    /**
     * A post written inside a group or on a page is only as open as the place
     * it was written in: its own link must not hand out what the group keeps
     * for its members.
     */
    public function containerAllows(?User $viewer): bool
    {
        if ($this->group_id !== null) {
            return $this->group !== null && $this->group->canSee($viewer);
        }

        if ($this->page_id !== null) {
            return $viewer !== null || ($this->page !== null && $this->page->isOpenToGuests());
        }

        return true;
    }

    public function scopeWithArchived(Builder $query): Builder
    {
        return $query->withoutGlobalScope('archived');
    }

    /** @return HasMany<PostRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(PostRevision::class)->latest('id');
    }

    /** Keep the old text before an edit replaces it. */
    public function recordRevision(): void
    {
        PostRevision::create([
            'post_id' => $this->id,
            'body' => (string) $this->body,
            'created_at' => now(),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Does this person run the place the post was written in?
     *
     * The website already lets a group's owner and admins remove members; a
     * post that breaks the rules should be theirs to take down too, from the
     * website or the phone. A page has one owner, so the same question answers
     * for both.
     */
    public function moderatedBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->group_id !== null) {
            return $this->group !== null && $this->group->isAdmin($user);
        }

        if ($this->page_id !== null) {
            return $this->page !== null && $this->page->isOwner($user);
        }

        return false;
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** A post can carry one question with a few answers. */
    public function poll(): HasOne
    {
        return $this->hasOne(PostPoll::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)->latest();
    }

    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    /** The post this card actually shows: the original when this is a repost. */
    public function original(): self
    {
        return $this->repostOf ?? $this;
    }

    /** @return MorphMany<\App\Models\Reaction, $this> */
    public function reactions(): MorphMany
    {
        return $this->morphMany(Reaction::class, 'reactable');
    }

    public function isLikedBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        // The feed already loads every like for the page, so answer from that
        // collection instead of one EXISTS query per post.
        if ($this->relationLoaded('likes')) {
            return $this->likes->contains('user_id', $user->id);
        }

        return $this->likes()->where('user_id', $user->id)->exists();
    }

    public function hashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class)->withTimestamps();
    }

    /** The original post when this post is a repost. */
    public function repostOf(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'repost_of_id');
    }

    /** Reposts of this post. */
    public function reposts(): HasMany
    {
        return $this->hasMany(Post::class, 'repost_of_id');
    }

    /** Extract #hashtags from a body (Arabic and Latin). */
    public static function extractHashtags(string $body): array
    {
        preg_match_all('/#([\p{L}\p{N}_]+)/u', $body, $matches);

        return array_unique(array_map(fn (string $tag) => mb_strtolower($tag), $matches[1]));
    }

    /** Body with clickable hashtags and @names, safe for {!! !!} output. */
    public function linkedBody(): string
    {
        $linked = preg_replace_callback('/#([\p{L}\p{N}_]+)/u', function (array $m) {
            // Tags are stored lower-cased, so a post written as #Flutter has to
            // link to /hashtags/flutter or the page 404s.
            $url = route('hashtags.show', ['hashtag' => mb_strtolower($m[1])]);

            return '<a href="'.e($url).'" class="text-teal-700 hover:underline">#'.e($m[1]).'</a>';
        }, \App\Support\Mentions::linkify($this->body));

        return nl2br($linked);
    }

    public function imageThumbUrl(): ?string
    {
        return \App\Services\MediaService::signedThumbUrlFor($this->image);
    }

    public function imageUrl(): ?string
    {
        return \App\Services\MediaService::signedUrlFor($this->image);
    }
}
