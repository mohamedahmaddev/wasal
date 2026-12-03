<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

class ProfileService
{
    public function __construct(private MediaService $media) {}

    /** @param array<string, mixed> $data */
    public function update(User $user, array $data, ?UploadedFile $avatar = null): User
    {
        if ($avatar) {
            $this->media->delete($user->avatar);
            $data['avatar'] = $this->media->store($avatar, 'avatars');
        } else {
            unset($data['avatar']);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $data['password'] = Hash::make($data['password']);
        }

        $user->update($data);

        return $user;
    }
}
