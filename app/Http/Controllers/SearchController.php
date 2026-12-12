<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Group;
use App\Models\Hashtag;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Services\MutedWords;
use App\Support\ArabicSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        // The page used to drop five kinds of result on you at once. The tabs
        // ask for one at a time; an unknown tab falls back to all of them.
        $type = (string) $request->query('type', 'all');
        $type = in_array($type, ['all', 'people', 'posts', 'hashtags', 'groups', 'pages', 'events'], true) ? $type : 'all';

        $blockedIds = $request->user()->blockedUserIds();

        $users = collect();
        $posts = collect();
        $hashtags = collect();
        $groups = collect();
        $pages = collect();
        $events = collect();

        if ($q !== '') {
            // «احمد» و«أحمد»، و«مصطفى» و«مصطفي»: نفس الاسم في البحث.
            $like = ArabicSearch::like($q);

            $users = User::query()
                ->realAccounts()
                ->where(fn ($query) => $query
                    ->whereRaw(ArabicSearch::column('name').' like ?', [$like])
                    ->orWhereRaw(ArabicSearch::column('username').' like ?', [$like]))
                ->whereNotIn('id', $blockedIds)
                ->paginate(20);

            // Search used to look at people only: a post or a hashtag he typed
            // came back empty even though the site had it.
            // A word the person muted stays out of search too, not just the feed.
            $posts = app(MutedWords::class)->hideFrom(Post::query()
                ->whereRaw(ArabicSearch::column('body').' like ?', [$like])
                ->whereNotIn('user_id', $request->user()->hiddenAuthorIds())
                // Group and page posts stay in their group or page.
                ->whereNull('group_id')
                ->whereNull('page_id')
                // A post the person said they are not interested in stays out of
                // search as well; a "not interested" that comes back is noise.
                ->whereNotIn('id', $request->user()->hiddenPostIds())
                // A private account's posts are not searchable: the text of a
                // post is exactly what the account asked to keep to its followers.
                ->visibleTo($request->user()), $request->user())
                ->with(['user', 'likes', 'comments' => fn ($q) => $q->notBlockedBy(auth()->user())->with('user'), 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments' => fn ($q) => $q->notBlockedBy(auth()->user())->with('user'), 'repostOf.reposts'])
                ->latest()
                ->limit(10)
                ->get();

            $hashtags = Hashtag::query()
                ->whereRaw(ArabicSearch::column('name').' like ?', [$like])
                ->withCount('posts')
                ->orderByDesc('posts_count')
                ->limit(10)
                ->get();

            // Groups and pages were the two things you could make but never
            // find again. Private groups show up too: their name is already
            // visible on their page, only the wall is hidden.
            $groups = Group::query()
                ->where(fn ($query) => $query->whereRaw(ArabicSearch::column('name').' like ?', [ArabicSearch::like($q)])
                    ->orWhereRaw(ArabicSearch::column('description').' like ?', [ArabicSearch::like($q)]))
                ->withCount('members')
                ->orderByDesc('members_count')
                ->limit(10)
                ->get();

            $pages = Page::query()
                ->where(fn ($query) => $query->whereRaw(ArabicSearch::column('name').' like ?', [ArabicSearch::like($q)])
                    ->orWhereRaw(ArabicSearch::column('about').' like ?', [ArabicSearch::like($q)]))
                ->withCount('followers')
                ->orderByDesc('followers_count')
                ->limit(10)
                ->get();

            // Events people can still go to: a past one is history, not a
            // result someone is looking for.
            $events = Event::query()
                ->where('privacy', 'public')
                ->where('starts_at', '>=', now())
                ->where(fn ($query) => $query->whereRaw(ArabicSearch::column('title').' like ?', [ArabicSearch::like($q)])
                    ->orWhereRaw(ArabicSearch::column('description').' like ?', [ArabicSearch::like($q)]))
                ->with('host')
                ->withCount(['going', 'interested'])
                ->orderBy('starts_at')
                ->limit(10)
                ->get();

            // One tab shows one kind of result, so the others go away.
            if ($type !== 'all') {
                if ($type !== 'people') {
                    $users = collect();
                }
                if ($type !== 'posts') {
                    $posts = collect();
                }
                if ($type !== 'hashtags') {
                    $hashtags = collect();
                }
                if ($type !== 'groups') {
                    $groups = collect();
                }
                if ($type !== 'pages') {
                    $pages = collect();
                }
                if ($type !== 'events') {
                    $events = collect();
                }
            }
        }

        return view('feed.search', [
            'users' => $users,
            'posts' => $posts,
            'hashtags' => $hashtags,
            'groups' => $groups,
            'pages' => $pages,
            'events' => $events,
            'q' => $q,
            'type' => $type,
        ]);
    }

    /** Fast suggestions for the search box in the nav bar. */
    public function suggest(Request $request): \Illuminate\Http\JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $q = ltrim($q, '#@');
        if (mb_strlen($q) < 1) {
            return response()->json(['users' => [], 'hashtags' => [], 'posts' => []]);
        }

        $blocked = $request->user()->blockedUserIds();
        // Names and posts compare in one shape; so does a hashtag: typing
        // «ساره» finds the tag «سارة».
        $like = ArabicSearch::like(str_replace(['%', '_'], ['\\%', '\\_'], $q));

        $users = User::query()
            ->realAccounts()
            ->where(fn ($w) => $w
                ->whereRaw(ArabicSearch::column('name').' like ?', [$like])
                ->orWhereRaw(ArabicSearch::column('username').' like ?', [$like]))
            ->whereNotIn('id', $blocked)->orderByRaw('CASE WHEN username LIKE ? THEN 0 ELSE 1 END', [$q.'%'])->limit(5)->get()
            ->map(fn (User $u) => ['name' => $u->name, 'username' => $u->username, 'avatar' => $u->avatarUrl(), 'url' => route('profile.show', $u)]);

        $tags = Hashtag::whereRaw(ArabicSearch::column('name').' like ?', [$like])->withCount('posts')->orderByDesc('posts_count')->limit(5)->get()
            ->map(fn (Hashtag $h) => ['name' => $h->name, 'count' => $h->posts_count, 'url' => route('hashtags.show', $h)]);

        $posts = app(MutedWords::class)->hideFrom(Post::whereRaw(ArabicSearch::column('body').' like ?', [$like])->whereNotIn('user_id', $blocked)->whereNotIn('id', $request->user()->hiddenPostIds())->visibleTo($request->user()), $request->user())->with('user')->latest()->limit(4)->get()
            ->map(fn (Post $p) => ['text' => \Illuminate\Support\Str::limit(preg_replace('/\\s+/u', ' ', (string) $p->body), 70), 'by' => $p->user?->name, 'url' => route('posts.show', $p)]);

        return response()->json(['users' => $users, 'hashtags' => $tags, 'posts' => $posts]);
    }
}
