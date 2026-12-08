<?php

namespace App\Data;

use App\Http\Requests\SendMessageRequest;
use App\Models\Message;
use Illuminate\Http\UploadedFile;

final readonly class SendMessageData
{
    public function __construct(
        public ?string $body = null,
        public ?UploadedFile $image = null,
        public ?UploadedFile $audio = null,
        public ?UploadedFile $video = null,
        public string $kind = 'text',
        public ?string $clientId = null,
        public ?int $replyToId = null,
        public ?int $forwardedFromId = null,
    ) {}

    public static function fromRequest(SendMessageRequest $request, ?Message $forwardedFrom = null): self
    {
        $validated = $request->validated();
        $audio = $request->file('audio');

        // The recording decides the kind: a voice note never carries text.
        $kind = $audio ? 'voice' : ((($validated['kind'] ?? 'text') === 'like') ? 'like' : 'text');

        return new self(
            $kind === 'text' ? ($validated['body'] ?? $forwardedFrom?->body) : null,
            $request->file('image'),
            $audio,
            $request->file('video'),
            $kind,
            $validated['client_id'] ?? null,
            isset($validated['reply_to_id']) ? (int) $validated['reply_to_id'] : null,
            $forwardedFrom?->id,
        );
    }
}
