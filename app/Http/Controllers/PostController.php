<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Data\CreatePostData;
use App\Services\PostService;
use App\Services\ChatService;
use App\Data\SendMessageData;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Models\Post;
use App\Http\Controllers\Concerns\GuardsPostInteraction;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PostController extends Controller
{
    use GuardsPostInteraction;

    public function store(StorePostRequest $request, PostService $posts): RedirectResponse
    {
        $posts->create($request->user(), CreatePostData::fromRequest($request));
        \App\Models\PostDraft::where('user_id', $request->user()->id)->delete();

        return back()->with('status', __('البوست اتنشر ✅'));
    }

    public function show(
        Post $post,
        MessageRepositoryInterface $messages,
        UserRepositoryInterface $users,
    ): \Illuminate\View\View {
        // A private account's post is not a public link: a guest or a stranger who
        // has the URL gets the same answer as the profile page gives them.
        $post->load('user');
        $viewer = auth()->user();
        \App\Services\PostViews::record($post, $viewer);
        abort_if($viewer && $post->user && ($viewer->hasBlocked($post->user) || $post->user->hasBlocked($viewer)), 404);
        abort_unless($post->visibleToViewer($viewer), 403, __('حساب خاص: البوستات دي للمتابعين اللي وافق عليهم بس.'));

        // A post written in a group or on a page is only as open as that place.
        abort_unless($post->containerAllows($viewer), 403, __('البوست ده جوه جروب أو صفحة مش مفتوحة.'));
        $hidden = $viewer ? $viewer->blockedUserIds() : collect();

        // The thread can be read oldest first, newest first, or by how much
        // people reacted; a pinned comment always leads, whatever the sort.
        $sort = (string) request()->query('sort', 'oldest');
        $sort = in_array($sort, ['oldest', 'newest', 'relevant'], true) ? $sort : 'oldest';

        $order = match ($sort) {
            'newest' => fn ($q) => $q->orderByDesc('id'),
            'relevant' => fn ($q) => $q->orderByDesc('reactions_count')->orderBy('id'),
            default => fn ($q) => $q->orderBy('id'),
        };

        $post->load([
            'user', 'likes', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments' => fn ($q) => $q->notBlockedBy(auth()->user())->with('user'), 'repostOf.reposts',
            'comments' => fn ($q) => $order($q->whereNotIn('comments.user_id', $hidden)->with(['user', 'reactions'])->withCount('reactions')->orderByRaw('case when pinned_at is null then 1 else 0 end')),
        ]);

        // A few faces under the post, newest first, so the page shows who liked it.
        $likers = $post->original()->likes()->whereNotIn('user_id', $hidden)->with('user')->latest()->limit(24)->get();

        // Who passed it on: the same line as the likes, one row below.
        $reposters = $post->original()->reposts()->whereNotIn('user_id', $hidden)->with('user')->latest()->limit(24)->get();

        // "Send this post to a chat": the people I already talk to, newest first.
        $me = auth()->user();
        $chats = $me
            ? $users->byIds($messages->partnerIds($me)->all())
                ->sortByDesc(fn (User $partner) => $messages->lastBetween($me, $partner)?->created_at)
                ->take(12)
                ->values()
            : collect();

        return view('posts.show', ['post' => $post, 'likers' => $likers, 'reposters' => $reposters, 'chats' => $chats, 'commentSort' => $sort]);
    }

    /** Everyone who liked the post: the full list, for the row that says "و n كمان". */
    public function likers(Request $request, Post $post): \Illuminate\View\View
    {
        $post->load('user');
        $viewer = $request->user();
        abort_if($viewer && $post->user && ($viewer->hasBlocked($post->user) || $post->user->hasBlocked($viewer)), 404);
        abort_unless($post->visibleToViewer($viewer), 403, __('حساب خاص: البوستات دي للمتابعين اللي وافق عليهم بس.'));

        // A post written in a group or on a page is only as open as that place.
        abort_unless($post->containerAllows($viewer), 403, __('البوست ده جوه جروب أو صفحة مش مفتوحة.'));

        $hidden = $viewer ? $viewer->blockedUserIds() : collect();

        return view('posts.likes', [
            'post' => $post,
            'likes' => $post->original()->likes()
                ->whereNotIn('user_id', $hidden)
                ->with('user')
                ->latest()
                ->paginate(40),
        ]);
    }

    /** Everyone who passed the post on: the full list behind the row. */
    public function reposters(Request $request, Post $post): \Illuminate\View\View
    {
        $post->load('user');
        $viewer = $request->user();
        abort_if($viewer && $post->user && ($viewer->hasBlocked($post->user) || $post->user->hasBlocked($viewer)), 404);
        abort_unless($post->visibleToViewer($viewer), 403, __('حساب خاص: البوستات دي للمتابعين اللي وافق عليهم بس.'));

        // A post written in a group or on a page is only as open as that place.
        abort_unless($post->containerAllows($viewer), 403, __('البوست ده جوه جروب أو صفحة مش مفتوحة.'));

        $hidden = $viewer ? $viewer->blockedUserIds() : collect();

        return view('posts.reposts', [
            'post' => $post,
            'shares' => $post->original()->reposts()
                ->whereNotIn('user_id', $hidden)
                ->with('user')
                ->latest()
                ->paginate(40),
        ]);
    }

    /** Send this post into one of my conversations as a link. */
    public function share(Request $request, Post $post, ChatService $chat): RedirectResponse
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:40']]);
        $me = $request->user();
        $to = User::where('username', $data['username'])->firstOrFail();

        abort_if($me->id === $to->id, 404);
        abort_unless($me->canMessage($to), 403);

        $chat->send($me, $to, new SendMessageData(body: route('posts.show', $post->original())));

        return redirect()->route('chat.show', $to)->with('status', __('البوست اتبعت في المحادثة ✅'));
    }

    public function edit(Request $request, Post $post): \Illuminate\View\View
    {
        Gate::authorize('update', $post);

        return view('posts.edit', compact('post'));
    }

    public function update(StorePostRequest $request, Post $post, PostService $posts): RedirectResponse
    {
        Gate::authorize('update', $post);

        $posts->update($post, (string) $request->validated('body'));

        return redirect()->route('posts.show', $post)->with('status', __('اتحفظ التعديل ✅'));
    }

    /** Pin to the top of the author's profile; one pin at a time, pressing again unpins. */
    public function pin(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('pin', $post);

        if ($post->pinned_at) {
            $post->forceFill(['pinned_at' => null])->save();
            $pinned = false;
        } else {
            Post::where('user_id', $post->user_id)->whereNotNull('pinned_at')->update(['pinned_at' => null]);
            $post->forceFill(['pinned_at' => now()])->save();
            $pinned = true;
        }

        return response()->json([
            'pinned' => $pinned,
            'message' => $pinned ? __('اتثبّت في أول بروفايلك 📌') : __('اتشال التثبيت.'),
        ]);
    }

    public function repost(Request $request, Post $post, PostService $posts): RedirectResponse|JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $validated = $request->validate(['body' => ['nullable', 'string', 'max:500']]);

        $result = $posts->toggleRepost($request->user(), $post, $validated['body'] ?? null);

        if ($request->wantsJson()) {
            $target = $post->repost_of_id ? $post->repostOf : $post;

            return response()->json([
                'reposted' => $result !== 'removed',
                'count' => $target->reposts()->count(),
                'message' => $result === 'removed' ? __('شيلت الريبوست.') : __('تمت إعادة النشر 🔁'),
            ]);
        }

        return back()->with('status', $result === 'removed' ? __('شيلت الريبوست.') : __('عملت ريبوست 🔁'));
    }

    /** Save or unsave a post for the person asking. */
    public function save(Request $request, Post $post): JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $me = $request->user();
        $target = $post->repost_of_id ? $post->repostOf : $post;

        $on = $me->savedPosts()->where('post_id', $target->id)->exists();

        if ($on) {
            $me->savedPosts()->detach($target->id);
            $me->forgetSavedPosts();
        } else {
            $me->savedPosts()->attach($target->id);
            $me->forgetSavedPosts();
        }


        return response()->json([
            'saved' => ! $on,
            'message' => $on ? __('شيلته من المحفوظات.') : __('اتحفظ في المحفوظات.'),
        ]);
    }

    /** Everything this person saved, newest save first. */
    public function saved(Request $request): \Illuminate\View\View
    {
        $q = trim((string) $request->query('q', ''));

        $posts = $request->user()->savedPosts()
            ->visibleTo($request->user())
            ->whereNotIn('posts.user_id', $request->user()->blockedUserIds())
            ->with(['user', 'likes', 'comments' => fn ($q) => $q->notBlockedBy($request->user())->with('user'), 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments' => fn ($q) => $q->notBlockedBy($request->user())->with('user'), 'repostOf.reposts'])
            // lower() on both sides so the search behaves the same on Postgres and SQLite.
            ->when($q !== '', fn ($query) => $query->whereRaw('lower(posts.body) like ?', ['%'.mb_strtolower($q).'%']))
            ->orderByDesc('saved_posts.created_at')
            ->paginate(15)
            ->appends(['q' => $q]);

        return view('posts.saved', ['posts' => $posts, 'q' => $q]);
    }

    public function destroy(Request $request, Post $post, PostService $posts): RedirectResponse
    {
        Gate::authorize('delete', $post);

        $posts->delete($post);

        return back()->with('status', __('البوست اتمسح.'));
    }

    /** "مش مهتم": take this post out of my feed, or put it back. */
    public function hide(Request $request, Post $post): RedirectResponse
    {
        $me = $request->user();
        $row = \App\Models\HiddenPost::where('user_id', $me->id)->where('post_id', $post->id)->first();

        if ($row !== null) {
            $row->delete();

            return back()->with('status', __('رجّعنا البوست للفيد'));
        }

        \App\Models\HiddenPost::create(['user_id' => $me->id, 'post_id' => $post->id]);

        return back()->with('status', __('مش هتشوف البوست ده في الفيد تاني'));
    }

    /** Takes my post off my profile, or puts it back. Nothing is deleted. */
    public function archive(Request $request, int $post): RedirectResponse
    {
        $row = Post::withArchived()->findOrFail($post);
        abort_unless($row->user_id === $request->user()->id && ! $row->repost_of_id && ! $row->group_id && ! $row->page_id, 403);

        $row->forceFill(['archived_at' => $row->archived_at ? null : now()])->save();

        return back()->with('status', $row->archived_at
            ? __('اتأرشف. البوست اتشال من بروفايلك، ولسه موجود عندك في الأرشيف.')
            : __('رجع لبروفايلك تاني.'));
    }

    /** Deleting from the archive: an archived post is out of reach of normal binding. */
    public function archiveDestroy(Request $request, int $post, PostService $posts): RedirectResponse
    {
        $row = Post::withArchived()->findOrFail($post);
        abort_unless($row->user_id === $request->user()->id, 403);

        $posts->delete($row);

        return back()->with('status', __('البوست اتمسح.'));
    }
}
