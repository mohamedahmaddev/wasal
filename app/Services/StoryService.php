<?php

namespace App\Services;

use App\Data\PostStoryData;
use App\Models\Story;
use App\Models\StoryView;
use App\Models\User;
use App\Repositories\Contracts\StoryRepositoryInterface;

class StoryService
{
    public function __construct(
        private StoryRepositoryInterface $stories,
        private MediaService $media,
    ) {}

    public function create(User $author, PostStoryData $data): Story
    {
        return $this->stories->create($author, [
            'image' => $this->media->store($data->image, 'stories'),
            'video' => $this->media->store($data->video, 'stories/video'),
            'body' => $data->body,
            // A story follows the account setting unless one was picked.
            'audience' => $data->audience ?: ($author->story_privacy === 'followers' ? 'followers' : 'everyone'),
        ]);
    }

    /**
     * The owner opening their own story is not a viewer. insertOrIgnore keeps
     * a second open of the same story from writing the same row again.
     */
    public function recordView(Story $story, User $viewer): int
    {
        if ($story->user_id !== $viewer->id) {
            StoryView::query()->insertOrIgnore([
                'story_id' => $story->id,
                'user_id' => $viewer->id,
                'created_at' => now(),
            ]);
        }

        return StoryView::query()->where('story_id', $story->id)->count();
    }

    /** @return \Illuminate\Support\Collection<int, StoryView> */
    public function viewers(Story $story, int $limit = 200): \Illuminate\Support\Collection
    {
        return StoryView::query()
            ->where('story_id', $story->id)
            ->with('user')
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public function delete(Story $story): void
    {
        $this->media->delete($story->image);
        $this->media->delete($story->video);
        $this->stories->delete($story);
    }
}
