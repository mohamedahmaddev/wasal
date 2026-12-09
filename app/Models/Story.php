<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['user_id', 'image', 'video', 'body', 'audience'])]
class Story extends Model
{
    public const LIFETIME_HOURS = 24;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\MorphMany<Reaction, $this> */
    public function reactions(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(Reaction::class, 'reactable');
    }

    /** @return HasMany<StoryView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(StoryView::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('created_at', '>=', now()->subHours(self::LIFETIME_HOURS));
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where('created_at', '<', now()->subHours(self::LIFETIME_HOURS));
    }

    public function imageThumbUrl(): ?string
    {
        return \App\Services\MediaService::thumbUrlFor($this->image);
    }

    public function imageUrl(): ?string
    {
        return \App\Services\MediaService::urlFor($this->image);
    }

    public function videoUrl(): ?string
    {
        return \App\Services\MediaService::urlFor($this->video);
    }
}
