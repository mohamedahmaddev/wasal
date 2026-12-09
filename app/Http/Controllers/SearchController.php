<?php

namespace App\Http\Controllers;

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

        $blockedIds = $request->user()->blockedUserIds();

        $users = collect();
        $posts = collect();
        $hashtags = collect();
        $groups = collect();
        $pages = collect();

        if ($q !== '') {
            // «احمد» و«أحمد»، و«مصطفى» و«مصطفي»: نفس الاسم في البحث.
            $like = ArabicSearch::like($q);

            $users = User::where(fn ($query) => $query
                ->whereRaw(ArabicSearch::column('name').' like ?', [$like])
                ->orWhereRaw(ArabicSearch::column('username').' like ?', [$like]))
                ->whereNotIn('id', $blockedIds)
                ->paginate(20);

            // Search used to look at people only: a post or a hashtag he typed
            // came back empty even though the site had it.
            // A word the person muted stays out of search too, not just the feed.
            $posts = app(MutedWords::class)->hideFrom(Post::query()
                ->whereRaw(ArabicSearch::column('body').' like ?', [$like])
                ->whereNotIn('user_id', $blockedIds), $request->user())
                ->with(['user', 'likes', 'comments.user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts'])
                ->latest()
                ->limit(10)
                ->get();

            $hashtags = Hashtag::query()
                ->where('name', 'like', "%{$q}%")
                ->withCount('posts')
                ->orderByDesc('posts_count')
                ->limit(10)
                ->get();

            // Groups and pages were the two things you could make but never
            // find again. Private groups show up too: their name is already
            // visible on their page, only the wall is hidden.
            $groups = Group::query()
                ->where(fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%"))
                ->withCount('members')
                ->orderByDesc('members_count')
                ->limit(10)
                ->get();

            $pages = Page::query()
                ->where(fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('about', 'like', "%{$q}%"))
                ->withCount('followers')
                ->orderByDesc('followers_count')
                ->limit(10)
                ->get();
        }

        return view('feed.search', [
            'users' => $users,
            'posts' => $posts,
            'hashtags' => $hashtags,
            'groups' => $groups,
            'pages' => $pages,
            'q' => $q,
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
        // Names and posts compare in one shape; a hashtag is a name people
        // typed exactly, so it keeps its own letters.
        $rawLike = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
        $like = ArabicSearch::like(str_replace(['%', '_'], ['\\%', '\\_'], $q));

        $users = User::where(fn ($w) => $w
            ->whereRaw(ArabicSearch::column('name').' like ?', [$like])
            ->orWhereRaw(ArabicSearch::column('username').' like ?', [$like]))
            ->whereNotIn('id', $blocked)->orderByRaw('CASE WHEN username LIKE ? THEN 0 ELSE 1 END', [$q.'%'])->limit(5)->get()
            ->map(fn (User $u) => ['name' => $u->name, 'username' => $u->username, 'avatar' => $u->avatarUrl(), 'url' => route('profile.show', $u)]);

        $tags = Hashtag::where('name', 'like', $rawLike)->withCount('posts')->orderByDesc('posts_count')->limit(5)->get()
            ->map(fn (Hashtag $h) => ['name' => $h->name, 'count' => $h->posts_count, 'url' => route('hashtags.show', $h)]);

        $posts = app(MutedWords::class)->hideFrom(Post::whereRaw(ArabicSearch::column('body').' like ?', [$like])->whereNotIn('user_id', $blocked), $request->user())->with('user')->latest()->limit(4)->get()
            ->map(fn (Post $p) => ['text' => \Illuminate\Support\Str::limit(preg_replace('/\\s+/u', ' ', (string) $p->body), 70), 'by' => $p->user?->name, 'url' => route('posts.show', $p)]);

        return response()->json(['users' => $users, 'hashtags' => $tags, 'posts' => $posts]);
    }
}
