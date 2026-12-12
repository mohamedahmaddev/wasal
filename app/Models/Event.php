<?php

namespace App\Models;

use App\Services\MediaService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'title', 'description', 'place', 'starts_at', 'ends_at', 'cover', 'privacy'])]
class Event extends Model
{
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(EventAttendee::class);
    }

    public function invites(): HasMany
    {
        return $this->hasMany(EventInvite::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(EventComment::class);
    }

    public function going(): HasMany
    {
        return $this->attendees()->where('status', 'going');
    }

    public function interested(): HasMany
    {
        return $this->attendees()->where('status', 'interested');
    }

    /** The ones still ahead, soonest first. */
    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>=', now())->orderBy('starts_at');
    }

    /** The ones already behind us, most recent first. */
    public function scopePast(Builder $query): Builder
    {
        return $query->where('starts_at', '<', now())->orderByDesc('starts_at');
    }

    public function isPast(): bool
    {
        return $this->starts_at?->isPast() ?? false;
    }

    public function isHostedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }

    /**
     * A public event is for everyone with an account. A private one is for the
     * host and the people they invited: the invite is the only way in, so an
     * invited person can open it and answer, and nobody else can.
     */
    public function canSee(?User $user): bool
    {
        if ($this->privacy === 'public') {
            return true;
        }

        return $this->isHostedBy($user) || $this->isInvited($user);
    }

    public function isInvited(?User $user): bool
    {
        return $user !== null && $this->invites()->where('invited_id', $user->getKey())->exists();
    }

    /** going, interested, or null when this person has not answered. */
    public function statusFor(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return $this->attendees()->where('user_id', $user->id)->value('status');
    }

    /** How long until it starts, in words ("بعد 6 ساعات"), or null once it has. */
    public function startsIn(): ?string
    {
        if ($this->starts_at === null || $this->starts_at->isPast()) {
            return null;
        }

        // "بعد 5 ساعات" reads better than Carbon's own "5 ساعات من الآن", and
        // the prefix is the only part that needs translating.
        $amount = $this->starts_at->locale(app()->getLocale())->diffForHumans([
            'parts' => 1,
            'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE,
        ]);

        return __('بعد :when', ['when' => $amount]);
    }

    public function coverUrl(): ?string
    {
        return MediaService::signedUrlFor($this->cover);
    }
}
