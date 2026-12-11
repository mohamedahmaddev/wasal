<?php

namespace App\Http\Controllers;

use App\Models\Hashtag;
use App\Support\ArabicSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HashtagController extends Controller
{
    /**
     * Every tag anyone has used, most used first. The sidebar only had room for
     * a handful, so a tag you used yesterday was impossible to find again.
     */
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        // Counted and listed only over the posts this viewer is allowed to read,
        // so a private account's post neither shows up here nor inflates a count.
        $visible = fn ($query) => $query->visibleTo($request->user());

        $hashtags = Hashtag::query()
            ->whereHas('posts', $visible)
            ->when($q !== '', fn ($query) => $query->whereRaw(ArabicSearch::column('name').' like ?', [ArabicSearch::like($q)]))
            ->withCount(['posts as posts_count' => $visible])
            ->orderByDesc('posts_count')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('hashtags.index', [
            'hashtags' => $hashtags,
            'q' => $q,
            // A topic you follow had no home of its own: you could follow it and
            // then never find it again to unfollow.
            'following' => $request->user()->followedHashtags()
                ->withCount(['posts as posts_count' => $visible])
                ->orderByDesc('posts_count')
                ->limit(30)
                ->get(),
        ]);
    }

    public function show(Request $request, Hashtag $hashtag): View
    {
        $blockedIds = $request->user()->hiddenAuthorIds();

        // Newest first, or the ones people liked most: the same two tabs the
        // hashtag has in the app.
        $sort = $request->query('sort') === 'top' ? 'top' : 'latest';

        $query = app(\App\Services\MutedWords::class)->hideFrom($hashtag->posts()
            ->with(['user', 'likes', 'comments' => fn ($q) => $q->notBlockedBy(auth()->user())->with('user'), 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments' => fn ($q) => $q->notBlockedBy(auth()->user())->with('user'), 'repostOf.reposts'])
            ->whereNotIn('user_id', $blockedIds)
            // A post written in a group or on a page stays there, so a closed
            // group's words cannot be read off a hashtag.
            ->whereNull('group_id')
            ->whereNull('page_id')
            // "Not interested" holds here too, not only in the feed.
            ->whereNotIn('posts.id', $request->user()->hiddenPostIds())
            ->visibleTo($request->user()), $request->user());

        $posts = ($sort === 'top'
                ? $query->withCount('likes')->orderByDesc('likes_count')->orderByDesc('id')
                : $query->latest())
            ->paginate(10)
            ->withQueryString();

        return view('hashtags.show', [
            'hashtag' => $hashtag,
            'posts' => $posts,
            'sort' => $sort,
            'following' => $hashtag->isFollowedBy($request->user()),
            'followers' => $hashtag->followers()->count(),
        ]);
    }

    /** Follow a topic so its posts reach the latest feed, or stop following it. */
    public function toggleFollow(Request $request, Hashtag $hashtag): RedirectResponse
    {
        $me = $request->user();
        $on = $hashtag->isFollowedBy($me);

        $on ? $hashtag->followers()->detach($me->id) : $hashtag->followers()->attach($me->id);

        return back()->with('status', $on
            ? __('مش بتتابع #:tag خلاص.', ['tag' => $hashtag->name])
            : __('بتتابع #:tag. بوستاته هتيجي في الفيد بتاع «الأحدث».', ['tag' => $hashtag->name]));
    }
}
