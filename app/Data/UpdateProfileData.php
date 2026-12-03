<?php

namespace App\Data;

use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\UploadedFile;

final readonly class UpdateProfileData
{
    /** @param array<string, mixed> $attributes */
    public function __construct(
        public array $attributes,
        public ?UploadedFile $avatar = null,
    ) {}

    public static function fromRequest(UpdateProfileRequest $request): self
    {
        return new self($request->validated(), $request->file('avatar'));
    }
}
