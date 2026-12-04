<?php

namespace App\Services;

use App\Data\PostStoryData;
use App\Models\Story;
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

    public function delete(Story $story): void
    {
        $this->media->delete($story->image);
        $this->media->delete($story->video);
        $this->stories->delete($story);
    }
}
