<?php

namespace App\Queries;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Message;
use App\Models\Post;
use App\Models\Report;
use App\Models\Story;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Read models for the admin dashboard, kept out of the controller. */
class AdminQueries
{
    /** @return array<string, int> */
    public function stats(): array
    {
        return [
            'users' => User::count(),
            'posts' => Post::count(),
            'comments' => Comment::count(),
            'likes' => Like::count(),
            'stories' => Story::count(),
            'messages' => Message::count(),
            'reports_pending' => Report::whereNull('reviewed_at')->count(),
            // Uploads live in the database, so their size is quota the admin watches.
            'media_count' => \App\Models\Media::count(),
            'media_bytes' => (int) \App\Models\Media::sum('byte_size'),
        ];
    }

    public function latestUsers(int $limit = 5): Collection
    {
        return User::latest()->take($limit)->get();
    }

    public function users(string $search = '', int $perPage = 20): LengthAwarePaginator
    {
        $search = trim($search);

        return User::query()
            ->when($search !== '', function ($query) use ($search) {
                // Case-insensitive: an admin typing a lowercase handle must find
                // the account whatever case it was stored in.
                $like = '%'.mb_strtolower($search).'%';

                $query->where(fn ($inner) => $inner
                    ->whereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(username) like ?', [$like])
                    ->orWhereRaw('lower(email) like ?', [$like]));
            })
            ->withCount(['posts', 'followers'])
            ->latest()
            ->paginate($perPage);
    }

    public function posts(int $perPage = 20): LengthAwarePaginator
    {
        return Post::with('user')->withCount(['likes', 'comments'])->latest()->paginate($perPage);
    }

    public function reports(int $perPage = 20): LengthAwarePaginator
    {
        // Reports still waiting for a decision come first, newest first.
        return Report::with(['reporter', 'reported', 'post', 'comment.post'])
            ->orderByRaw('reviewed_at is not null')
            ->latest()
            ->paginate($perPage);
    }
}
