<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'category', 'about', 'cover', 'owner_id'])]
class Page extends Model
{
    use HasFactory;

    /** What a page can say it is. Kept short on purpose. */
    public const CATEGORIES = ['general', 'business', 'brand', 'public_figure', 'community', 'education'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'page_followers')->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)->latest();
    }

    public function coverUrl(): ?string
    {
        return $this->cover ? \App\Services\MediaService::urlFor($this->cover) : null;
    }

    public function isFollowedBy(?User $user): bool
    {
        return $user !== null && $this->followers()->whereKey($user->getKey())->exists();
    }

    public function isOwner(?User $user): bool
    {
        return $user !== null && $this->owner_id === $user->getKey();
    }
}
