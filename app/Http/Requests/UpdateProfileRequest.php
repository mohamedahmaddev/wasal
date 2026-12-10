<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // The handle is stored lowercase; a mixed-case link still resolves.
        if ($this->has('username')) {
            $this->merge(['username' => \App\Models\User::normalizeUsername((string) $this->input('username'))]);
        }

        // The cooldown is checked in the service, but the message belongs on
        // the name field so the form shows it right where the user looked.
        app(\App\Services\ProfileService::class)->renameCooldown(
            $this->user(),
            ['name' => (string) $this->input('name'), 'username' => (string) $this->input('username')],
        );
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'alpha_dash', Rule::unique('users')->ignore($this->user()->id)],
            'bio' => ['nullable', 'string', 'max:500'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'story_privacy' => ['required', Rule::in(['everyone', 'followers'])],
            'message_privacy' => ['required', Rule::in(['everyone', 'followers', 'off'])],
            'presence_privacy' => ['sometimes', 'required', Rule::in(['everyone', 'followers', 'nobody'])],
        ];
    }
}
