<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Post */
class PostResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'image' => \App\Services\MediaService::signedUrlFor($this->image),
            'author' => new UserResource($this->whenLoaded('user')),
            'hashtags' => $this->whenLoaded('hashtags', fn () => $this->hashtags->pluck('name')),
            'counts' => [
                'likes' => $this->whenCounted('likes'),
                'comments' => $this->whenCounted('comments'),
            ],
            'liked_by_me' => $this->isLikedBy($request->user()),
            'repost_of' => new PostResource($this->whenLoaded('repostOf')),
            'comments' => CommentResource::collection($this->whenLoaded('comments')),
            'poll' => \App\Http\Controllers\Api\V1\ContentController::pollFor($this->resource, $request->user()),
            'pinned' => (bool) $this->pinned_at,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
