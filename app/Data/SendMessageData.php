<?php

namespace App\Data;

use App\Http\Requests\SendMessageRequest;
use Illuminate\Http\UploadedFile;

final readonly class SendMessageData
{
    public function __construct(
        public ?string $body = null,
        public ?UploadedFile $image = null,
    ) {}

    public static function fromRequest(SendMessageRequest $request): self
    {
        return new self($request->validated()['body'] ?? null, $request->file('image'));
    }
}
