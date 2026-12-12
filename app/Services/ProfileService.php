<?php

namespace App\Services;

use App\Data\UpdateProfileData;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileService
{
    /** Days between two changes of the display name or the handle. */
    public const RENAME_COOLDOWN_DAYS = 30;

    public function __construct(private MediaService $media) {}

    /**
     * The display name and the handle are the things people know you by, so
     * they change once a month at most. Admins are exempt.
     */
    public function renameCooldown(User $user, array $attributes): void
    {
        if ($user->is_admin || ! $user->name_changed_at) {
            return;
        }

        $nameChanged = array_key_exists('name', $attributes) && $attributes['name'] !== $user->name;
        $handleChanged = array_key_exists('username', $attributes) && $attributes['username'] !== $user->username;

        if (! $nameChanged && ! $handleChanged) {
            return;
        }

        $nextAllowed = $user->name_changed_at->copy()->addDays(self::RENAME_COOLDOWN_DAYS);

        if ($nextAllowed->isFuture()) {
            $days = (int) ceil(now()->diffInDays($nextAllowed, false));

            throw ValidationException::withMessages([
                'name' => $days <= 1
                    ? __('تقدر تغيّر اسمك تاني بكرة. الاسم بيتغير مرة كل :days يوم.', ['days' => self::RENAME_COOLDOWN_DAYS])
                    : __('تقدر تغيّر اسمك تاني بعد :days يوم. الاسم بيتغير مرة كل :days_total يوم.', ['days' => $days, 'days_total' => self::RENAME_COOLDOWN_DAYS]),
            ]);
        }
    }

    /** Replace the avatar in one step (the edit page calls this on file pick). */
    public function updateAvatar(User $user, \Illuminate\Http\UploadedFile $file): User
    {
        $old = $user->avatar;
        $user->forceFill(['avatar' => $this->media->store($file, 'avatars')])->save();
        $this->media->delete($old);

        return $user;
    }

    /** Replace the cover photo in one step. */
    public function updateCover(User $user, \Illuminate\Http\UploadedFile $file): User
    {
        $old = $user->cover;
        $user->forceFill(['cover' => $this->media->store($file, 'covers', MediaService::COVER_RATIO)])->save();
        $this->media->delete($old);

        return $user;
    }

    public function removeAvatar(User $user): User
    {
        // Only the pointer goes: the picture itself stays in storage, so taking
        // it off the profile is a change somebody can walk back, not a deletion.
        // Nothing points at it, and nothing serves it, until it is put back.
        $user->forceFill(['avatar' => null])->save();

        return $user;
    }

    public function removeCover(User $user): User
    {
        $old = $user->cover;
        $user->forceFill(['cover' => null])->save();
        $this->media->delete($old);

        return $user;
    }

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

        $nameChanged = array_key_exists('name', $attributes) && $attributes['name'] !== $user->name;
        $handleChanged = array_key_exists('username', $attributes) && $attributes['username'] !== $user->username;

        $user->update($attributes);

        if ($nameChanged || $handleChanged) {
            // Not mass-assignable on purpose: only this service sets it.
            $user->forceFill(['name_changed_at' => now()])->save();
        }

        return $user;
    }
}
