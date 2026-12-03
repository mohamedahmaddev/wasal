<?php

namespace App\Services;

use App\Data\UpdateProfileData;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class ProfileService
{
    public function __construct(private MediaService $media) {}

    public function update(User $user, UpdateProfileData $data): User
    {
        $attributes = $data->attributes;

        if ($data->avatar) {
            $this->media->delete($user->avatar);
            $attributes['avatar'] = $this->media->store($data->avatar, 'avatars');
        } else {
            unset($attributes['avatar']);
        }

        if (empty($attributes['password'])) {
            unset($attributes['password']);
        } else {
            $attributes['password'] = Hash::make($attributes['password']);
        }

        $user->update($attributes);

        return $user;
    }
}
