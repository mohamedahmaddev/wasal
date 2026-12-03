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
            'body' => $data->body,
        ]);
    }

    public function delete(Story $story): void
    {
        $this->media->delete($story->image);
        $this->stories->delete($story);
    }
}
