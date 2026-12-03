<?php

namespace App\Data;

use App\Http\Requests\StorePostRequest;
use Illuminate\Http\UploadedFile;

final readonly class CreatePostData
{
    public function __construct(
        public string $body,
        public ?UploadedFile $image = null,
    ) {}

    public static function fromRequest(StorePostRequest $request): self
    {
        return new self($request->validated()['body'], $request->file('image'));
    }
}
