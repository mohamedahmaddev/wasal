<?php

namespace App\Data;

use App\Http\Requests\SendMessageRequest;
use Illuminate\Http\UploadedFile;

final readonly class SendMessageData
{
    public function __construct(
        public ?string $body = null,
        public ?UploadedFile $image = null,
        public string $kind = 'text',
    ) {}

    public static function fromRequest(SendMessageRequest $request): self
    {
        $validated = $request->validated();
        $kind = ($validated['kind'] ?? 'text') === 'like' ? 'like' : 'text';

        return new self(
            $kind === 'like' ? null : ($validated['body'] ?? null),
            $request->file('image'),
            $kind,
        );
    }
}
