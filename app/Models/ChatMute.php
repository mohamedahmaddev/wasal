<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** "I do not want to be pinged by this conversation." Owned by the person who muted. */
#[Fillable(['user_id', 'muted_user_id'])]
class ChatMute extends Model
{
    public static function has(User $owner, User $other): bool
    {
        return static::where('user_id', $owner->id)->where('muted_user_id', $other->id)->exists();
    }

    /** @return list<int> */
    public static function idsFor(User $owner): array
    {
        return static::where('user_id', $owner->id)->pluck('muted_user_id')->all();
    }
}
