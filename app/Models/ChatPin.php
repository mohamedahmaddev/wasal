<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** "Keep this conversation at the top of my list." Owned by the person who pinned it. */
#[Fillable(['user_id', 'pinned_user_id'])]
class ChatPin extends Model
{
    public static function has(User $owner, User $other): bool
    {
        return static::where('user_id', $owner->id)->where('pinned_user_id', $other->id)->exists();
    }

    /** @return list<int> */
    public static function idsFor(User $owner): array
    {
        return static::where('user_id', $owner->id)->pluck('pinned_user_id')->all();
    }
}
