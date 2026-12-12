<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone opened someone else's profile on a given day. */
class ProfileView extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['viewed_on' => 'date'];
    }

    public function viewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'viewer_id');
    }

    public function viewed(): BelongsTo
    {
        return $this->belongsTo(User::class, 'viewed_id');
    }

    /** Note a visit, once per person per day. Looking at yourself does not count. */
    public static function record(User $viewer, User $viewed): void
    {
        if ($viewer->id === $viewed->id) {
            return;
        }

        // startOfDay, not toDateString: the column is a date, so the stored
        // value is "2026-12-09 00:00:00". A plain "2026-12-09" never matched
        // it, so a second visit in the same day tried to insert a duplicate and
        // the page answered 500.
        static::updateOrCreate([
            'viewer_id' => $viewer->id,
            'viewed_id' => $viewed->id,
            'viewed_on' => now()->startOfDay(),
        ]);
    }

    /**
     * The people who came by, each once, the most recent visit first.
     *
     * Someone blocked on either side is left out: a person you blocked should
     * not sit in your visitors list, and the count should agree with the list.
     */
    public static function recentFor(User $user, int $limit = 60): Collection
    {
        return static::where('viewed_id', $user->id)
            ->whereNotIn('viewer_id', $user->blockedUserIds())
            ->with('viewer')
            ->orderByDesc('viewed_on')
            ->orderByDesc('id')
            ->get()
            ->unique('viewer_id')
            ->take($limit)
            ->values();
    }

    public static function countFor(User $user): int
    {
        return (int) static::where('viewed_id', $user->id)
            ->whereNotIn('viewer_id', $user->blockedUserIds())
            ->distinct()
            ->count('viewer_id');
    }
}
