<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'cover', 'privacy', 'owner_id'])]
class Group extends Model
{
    use HasFactory;

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members')->withPivot('role')->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)->latest();
    }

    public function isMember(?User $user): bool
    {
        return $user !== null && $this->members()->whereKey($user->getKey())->exists();
    }

    /** A private group is only readable by its members. */
    public function canSee(?User $user): bool
    {
        return $this->privacy === 'public' || $this->isMember($user);
    }

    public function isOwner(?User $user): bool
    {
        return $user !== null && $this->owner_id === $user->getKey();
    }
}
