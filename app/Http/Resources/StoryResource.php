<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Story */
class StoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'image' => \App\Services\MediaService::signedUrlFor($this->image),
            'video' => \App\Services\MediaService::signedUrlFor($this->video),
            'body' => $this->body,
            'audience' => $this->audience,
            'author' => new UserResource($this->whenLoaded('user')),
            'views' => $this->whenCounted('views'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
