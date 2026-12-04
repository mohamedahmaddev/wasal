<?php

namespace App\Data;

use App\Http\Requests\StoreStoryRequest;
use Illuminate\Http\UploadedFile;

final readonly class PostStoryData
{
    public function __construct(
        public ?string $body = null,
        public ?UploadedFile $image = null,
        public ?string $audience = null,
        public ?UploadedFile $video = null,
    ) {}

    public static function fromRequest(StoreStoryRequest $request): self
    {
        $validated = $request->validated();

        return new self(
            $validated['body'] ?? null,
            $request->file('image'),
            $validated['audience'] ?? null,
            $request->file('video'),
        );
    }
}
