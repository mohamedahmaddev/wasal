<?php

namespace App\Data;

use App\Http\Requests\StoreStoryRequest;
use Illuminate\Http\UploadedFile;

final readonly class PostStoryData
{
    public function __construct(
        public ?string $body = null,
        public ?UploadedFile $image = null,
    ) {}

    public static function fromRequest(StoreStoryRequest $request): self
    {
        return new self($request->validated()['body'] ?? null, $request->file('image'));
    }
}
