<?php

namespace App\Observers;

use App\Models\Comment;
use App\Models\Group;
use App\Models\Message;
use App\Models\Page;
use App\Models\Post;
use App\Models\Story;
use App\Services\MediaService;
use Illuminate\Database\Eloquent\Model;

/**
 * A photo belongs to the thing it was uploaded for. When that thing goes, the
 * photo goes with it, instead of sitting in the database forever with nothing
 * pointing at it.
 *
 * Deleting through a service that already removes the media is fine: the second
 * delete finds nothing and does nothing.
 */
class MediaCleanupObserver
{
    /** Which attribute of each model holds its media reference. */
    private const ATTRIBUTES = [
        Post::class => ['image'],
        Message::class => ['image', 'audio'],
        Story::class => ['image'],
        Comment::class => ['audio'],
        Group::class => ['cover'],
        Page::class => ['cover'],
    ];

    public function __construct(private MediaService $media) {}

    public function deleting(Model $model): void
    {
        foreach (self::ATTRIBUTES[$model::class] ?? [] as $attribute) {
            $this->media->delete($model->getAttribute($attribute));
        }
    }
}
