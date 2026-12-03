<?php

namespace App\Services;

use App\Models\Story;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class StoryService
{
    public function __construct(private MediaService $media) {}

    /** @param array{body?: string|null} $data */
    public function create(User $author, array $data, ?UploadedFile $image = null): Story
    {
        return $author->stories()->create([
            'image' => $this->media->store($image, 'stories'),
            'body' => $data['body'] ?? null,
        ]);
    }

    public function delete(Story $story): void
    {
        $this->media->delete($story->image);
        $story->delete();
    }
}
