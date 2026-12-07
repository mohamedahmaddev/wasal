<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A conversation the person tucked away instead of deleting. It stays archived
 * until they bring it back or the other person sends something new.
 */
#[Fillable(['user_id', 'archived_user_id', 'archived_at'])]
class ChatArchive extends Model
{
    protected $casts = ['archived_at' => 'datetime'];

    public static function at(User $owner, User $other): ?Carbon
    {
        return static::where('user_id', $owner->id)->where('archived_user_id', $other->id)->first()?->archived_at;
    }

    public static function archive(User $owner, User $other): void
    {
        static::updateOrCreate(
            ['user_id' => $owner->id, 'archived_user_id' => $other->id],
            ['archived_at' => now()],
        );
    }

    public static function unarchive(User $owner, User $other): void
    {
        static::where('user_id', $owner->id)->where('archived_user_id', $other->id)->delete();
    }

    /** @return array<int, Carbon> archived person id => when it was archived */
    public static function mapFor(User $owner): array
    {
        return static::where('user_id', $owner->id)->get()
            ->mapWithKeys(fn (self $row) => [$row->archived_user_id => $row->archived_at])
            ->all();
    }
}
