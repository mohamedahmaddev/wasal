<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'cover', 'privacy', 'owner_id', 'guest_view'])]
class Group extends Model
{
    use HasFactory;

    /** Open to anyone, or only to people with an account. */
    public function isOpenToGuests(): bool
    {
        return (bool) $this->guest_view;
    }

    /**
     * Who decides whether this group opens to anyone: the site admin always,
     * and the people who run the group while he leaves that choice to them.
     */
    public function maySetVisibility(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        return $this->isAdmin($user) && \App\Support\SiteSettings::membersCanOpenGroups();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members')->withPivot('role')->withTimestamps();
    }

    public function joinRequests(): HasMany
    {
        return $this->hasMany(GroupJoinRequest::class);
    }

    /** A pending request from this person, if any. */
    public function requestFrom(?User $user): ?GroupJoinRequest
    {
        if ($user === null) {
            return null;
        }

        return $this->joinRequests()->where('user_id', $user->getKey())->where('status', 'pending')->first();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)->latest();
    }

    /** A slug nobody else has: the name when it can be spelled, a random one otherwise. */
    public static function uniqueSlug(string $name): string
    {
        $base = \Illuminate\Support\Str::slug($name);

        if ($base === '') {
            $base = 'group-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
        }

        $slug = $base;
        $i = 2;
        while (self::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function coverUrl(): ?string
    {
        return $this->cover ? \App\Services\MediaService::signedUrlFor($this->cover) : null;
    }

    /** The owner or one of the admins: the people who run the group. */
    public function isAdmin(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $role = $this->members()->whereKey($user->getKey())->first()?->pivot?->role;

        return in_array($role, ['owner', 'admin'], true);
    }

    /** The role this person has in the group, or null when they are not in it. */
    public function roleOf(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return $this->members()->whereKey($user->getKey())->first()?->pivot?->role;
    }

    public function isMember(?User $user): bool
    {
        return $user !== null && $this->members()->whereKey($user->getKey())->exists();
    }

    /** A private group is only readable by its members. */
    public function canSee(?User $user): bool
    {
        if ($this->isMember($user)) {
            return true;
        }

        // "مقفول" means members only, whatever the other switch says: a group
        // cannot be closed and open at the same time.
        if ($this->privacy === 'private') {
            return false;
        }

        // A public group is readable by everyone with an account, and by a
        // guest only when the owner opened it to anyone.
        return $this->isOpenToGuests() || $user !== null;
    }

    public function isOwner(?User $user): bool
    {
        return $user !== null && $this->owner_id === $user->getKey();
    }
}
