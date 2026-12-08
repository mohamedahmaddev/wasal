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

        static::updateOrCreate([
            'viewer_id' => $viewer->id,
            'viewed_id' => $viewed->id,
            'viewed_on' => now()->toDateString(),
        ]);
    }

    /** The people who came by, each once, the most recent visit first. */
    public static function recentFor(User $user, int $limit = 60): Collection
    {
        return static::where('viewed_id', $user->id)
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
        return (int) static::where('viewed_id', $user->id)->distinct()->count('viewer_id');
    }
}
