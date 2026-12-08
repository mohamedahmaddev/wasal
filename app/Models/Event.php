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

    public function isPast(): bool
    {
        return $this->starts_at?->isPast() ?? false;
    }

    public function isHostedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }

    /** going, interested, or null when this person has not answered. */
    public function statusFor(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return $this->attendees()->where('user_id', $user->id)->value('status');
    }

    public function coverUrl(): ?string
    {
        return MediaService::signedUrlFor($this->cover);
    }
}
