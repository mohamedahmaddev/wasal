<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:2000', 'required_without_all:image,audio,kind'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120', 'required_without_all:body,audio,kind'],
            'audio' => ['nullable', 'file', 'mimetypes:audio/webm,audio/ogg,audio/mp4,audio/mpeg,audio/wav,audio/x-m4a,audio/aac,application/ogg,video/webm,video/mp4', 'max:10240', 'required_without_all:body,image,kind', 'required_if:kind,voice'],
            'client_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'reply_to_id' => ['nullable', 'integer'],
            'kind' => ['nullable', 'in:text,like,voice'],
        ];
    }
}
