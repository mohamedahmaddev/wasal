<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm,mov,m4v', 'max:20480'],
            'body' => ['nullable', 'string', 'max:500', 'required_without_all:image,video'],
            'audience' => ['nullable', Rule::in(['everyone', 'followers', 'close'])],
        ];
    }
}
