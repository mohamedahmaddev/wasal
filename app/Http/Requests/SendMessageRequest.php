<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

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
            'body' => ['nullable', 'string', 'max:2000', 'required_without_all:image,audio,kind,forward_of'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120', 'required_without_all:body,audio,kind,forward_of'],
            // Phones disagree about the container: Android Chrome sends webm,
            // iOS Safari sends mp4/m4a, Firefox sends ogg. Accept any audio and
            // the two containers that carry audio, instead of a fixed list that
            // silently rejected real recordings.
            'audio' => [
                'nullable', 'file', 'max:10240',
                'required_without_all:body,image,kind,forward_of', 'required_if:kind,voice',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $mime = (string) $value->getMimeType();

                    if (str_starts_with($mime, 'audio/')) {
                        return;
                    }

                    if (in_array($mime, ['video/webm', 'video/mp4', 'application/ogg', 'application/octet-stream'], true)) {
                        return;
                    }

                    $fail(__('صيغة الصوت دي مش مدعومة. جرّب تسجل تاني.'));
                },
            ],
            'client_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'reply_to_id' => ['nullable', 'integer'],
            // Passing a message on: the text comes from the original.
            'forward_of' => ['nullable', 'integer'],
            'kind' => ['nullable', 'in:text,like,voice'],
        ];
    }
}
