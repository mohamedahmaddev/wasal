<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'bio' => $this->bio,
            'avatar' => \App\Services\MediaService::signedUrlFor($this->avatar),
            'is_admin' => (bool) $this->is_admin,
            'counts' => [
                'posts' => $this->whenCounted('posts'),
                'followers' => $this->whenCounted('followers'),
            ],
            'joined_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
