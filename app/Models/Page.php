<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'category', 'about', 'cover', 'owner_id', 'guest_view'])]
class Page extends Model
{
    use HasFactory;

    /** What a page can say it is. Kept short on purpose. */
    public const CATEGORIES = ['general', 'business', 'brand', 'public_figure', 'community', 'education'];

    /** Open to anyone, or only to people with an account. */
    public function isOpenToGuests(): bool
    {
        return (bool) $this->guest_view;
    }

    /** The site admin always decides; the owner while he leaves it to them. */
    public function maySetVisibility(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        return $this->isOwner($user) && \App\Support\SiteSettings::membersCanOpenGroups();
    }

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

    /** A slug nobody else has: the website and the app both make pages this way. */
    public static function uniqueSlug(string $name): string
    {
        $base = \Illuminate\Support\Str::slug($name);
        $base = $base === '' ? 'page-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)) : $base;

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

    public function isFollowedBy(?User $user): bool
    {
        return $user !== null && $this->followers()->whereKey($user->getKey())->exists();
    }

    public function isOwner(?User $user): bool
    {
        return $user !== null && $this->owner_id === $user->getKey();
    }
}
