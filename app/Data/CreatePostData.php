<?php

namespace App\Data;

use App\Http\Requests\StorePostRequest;
use Illuminate\Http\UploadedFile;

final readonly class CreatePostData
{
    /**
     * @param  array<int, string>  $pollOptions
     */
    public function __construct(
        public string $body,
        public ?UploadedFile $image = null,
        public array $pollOptions = [],
        public ?string $pollEndsAt = null,
    ) {}

    public static function fromRequest(StorePostRequest $request): self
    {
        $validated = $request->validated();

        $options = collect($validated['poll_options'] ?? [])
            ->map(fn ($label) => trim((string) $label))
            ->filter(fn (string $label) => $label !== '')
            ->take(4)
            ->values()
            ->all();

        return new self(
            $validated['body'],
            $request->file('image'),
            $options,
            $validated['poll_ends_at'] ?? null,
        );
    }
}
