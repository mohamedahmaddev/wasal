<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PostPoll extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ends_at' => 'datetime'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(PostPollOption::class)->orderBy('position')->orderBy('id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PostPollVote::class);
    }

    /**
     * Put a poll on a fresh post: two answers or more, up to four, blanks dropped.
     *
     * @param  array<int, string>  $options
     */
    public static function attach(Post $post, array $options, ?string $endsAt = null): ?self
    {
        $answers = collect($options)
            ->map(fn ($label) => trim((string) $label))
            ->filter(fn (string $label) => $label !== '')
            ->take(4)
            ->values()
            ->all();

        if (count($answers) < 2) {
            return null;
        }

        $poll = $post->poll()->create(['ends_at' => $endsAt]);

        foreach ($answers as $position => $label) {
            $poll->options()->create(['label' => $label, 'position' => $position]);
        }

        return $poll;
    }

    public function isClosed(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    /** How many people picked this option, from the loaded votes when they are there. */
    public function votesFor(int $optionId): int
    {
        if ($this->relationLoaded('votes')) {
            return $this->votes->where('post_poll_option_id', $optionId)->count();
        }

        return $this->votes()->where('post_poll_option_id', $optionId)->count();
    }

    public function totalVotes(): int
    {
        return $this->relationLoaded('votes') ? $this->votes->count() : $this->votes()->count();
    }

    /** The option this person picked, or null when they have not voted. */
    public function optionOf(?User $user): ?int
    {
        if ($user === null) {
            return null;
        }

        if ($this->relationLoaded('votes')) {
            return $this->votes->firstWhere('user_id', $user->id)?->post_poll_option_id;
        }

        return $this->votes()->where('user_id', $user->id)->value('post_poll_option_id');
    }
}
