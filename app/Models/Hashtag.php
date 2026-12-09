<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name'])]
class Hashtag extends Model
{
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class)->withTimestamps();
    }

    /** The people following this topic, so its posts reach their feed. */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'hashtag_follows')->withTimestamps();
    }

    public function isFollowedBy(?User $user): bool
    {
        return $user !== null && $this->followers()->where('users.id', $user->id)->exists();
    }
}
