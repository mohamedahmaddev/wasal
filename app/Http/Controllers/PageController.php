<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Post;
use App\Notifications\SocialActivity;
use App\Services\MediaService;
use App\Services\PageFollowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PageController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user();

        $q = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');
        $sort = $request->query('sort') === 'followers' ? 'followers' : 'new';

        $pages = Page::with('owner')->withCount('followers')
            ->when($q !== '', fn ($query) => $query->where(function ($inner) use ($q) {
                $like = '%'.$q.'%';
                $inner->where('name', 'like', $like)
                    ->orWhere('about', 'like', $like)
                    ->orWhereHas('owner', fn ($owner) => $owner->where('name', 'like', $like)->orWhere('username', 'like', $like));
            }))
            ->when(in_array($category, Page::CATEGORIES, true), fn ($query) => $query->where('category', $category))
            ->when($sort === 'followers', fn ($query) => $query->orderByDesc('followers_count'), fn ($query) => $query->latest())
            ->paginate(12)
            ->withQueryString();

        return view('pages_/index', [
            'mine' => $me->followedPages()->withCount('followers')->orderByDesc('page_followers.created_at')->get(),
            'owned' => Page::where('owner_id', $me->id)->withCount('followers')->get(),
            'pages' => $pages,
            'q' => $q,
            'category' => $category,
            'sort' => $sort,
            'categories' => Page::CATEGORIES,
        ]);
    }

    public function create(): View
    {
        return view('pages_/create', ['categories' => Page::CATEGORIES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'category' => ['required', 'in:'.implode(',', Page::CATEGORIES)],
            'about' => ['nullable', 'string', 'max:300'],
        ]);

        $page = Page::create([
            'name' => $data['name'],
            'slug' => Page::uniqueSlug($data['name']),
            'category' => $data['category'],
            'about' => $data['about'] ?? null,
            'owner_id' => $request->user()->id,
        ]);

        $page->followers()->attach($request->user()->id);

        return redirect()->route('pages.show', $page)->with('status', __('الصفحة اتعملت ✅'));
    }

    public function show(Request $request, Page $page): View|RedirectResponse
    {
        $page->load('owner');
        $me = $request->user();

        // A page the owner has not opened is for people with an account.
        if ($me === null && ! $page->isOpenToGuests()) {
            return redirect()->guest(route('login'));
        }

        return view('pages_/show', [
            'page' => $page,
            'isFollowing' => $page->isFollowedBy($me),
            'followersCount' => $page->followers()->count(),
            'posts' => $page->posts()->whereNotIn('posts.user_id', $me ? $me->blockedUserIds() : [])->with(['user', 'likes', 'comments' => fn ($q) => $q->notBlockedBy($me)->with('user'), 'reposts', 'repostOf'])->paginate(15),
        ]);
    }

    /** One button, two states: press to follow, press again to stop. */
    public function follow(Request $request, Page $page, PageFollowService $follow): RedirectResponse|JsonResponse
    {
        $result = $follow->toggle($page, $request->user());

        $message = $result['following']
            ? __('بقيت متابع :name', ['name' => $page->name])
            : __('لغيت متابعة :name', ['name' => $page->name]);

        if ($request->wantsJson()) {
            return response()->json([
                'following' => $result['following'],
                'count' => $result['count'],
                'message' => $message,
            ]);
        }

        return back()->with('status', $message);
    }

    public function post(Request $request, Page $page, MediaService $media): RedirectResponse
    {
        abort_unless($page->isOwner($request->user()), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'poll_options' => ['nullable', 'array', 'max:4'],
            'poll_options.*' => ['nullable', 'string', 'max:80'],
            'poll_ends_at' => ['nullable', 'date', 'after:now'],
        ]);

        $post = Post::create([
            'user_id' => $request->user()->id,
            'page_id' => $page->id,
            'body' => $data['body'],
            'image' => $media->store($request->file('image'), 'posts'),
        ]);

        \App\Models\PostPoll::attach($post, $data['poll_options'] ?? [], $data['poll_ends_at'] ?? null);

        // People follow a page to hear from it, so a new post rings their bell
        // once. The owner already knows: they wrote it.
        $followers = $page->followers()->where('users.id', '!=', $request->user()->getKey())->pluck('users.id');

        foreach ($followers as $followerId) {
            \App\Models\User::find($followerId)?->notify(new SocialActivity(
                message: __('صفحة :page نزلت بوست جديد 📣', ['page' => $page->name]),
                url: route('posts.show', $post, false),
            ));
        }

        return back()->with('status', __('البوست اتنشر على الصفحة ✅'));
    }


    public function edit(Request $request, Page $page): View
    {
        abort_unless($page->isOwner($request->user()) || $request->user()?->is_admin, 403);

        return view('pages_/edit', [
            'page' => $page,
            'categories' => Page::CATEGORIES,
            'canChooseVisibility' => $page->maySetVisibility($request->user()),
        ]);
    }

    public function update(Request $request, Page $page, MediaService $media): RedirectResponse
    {
        abort_unless($page->isOwner($request->user()) || $request->user()?->is_admin, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'category' => ['required', 'in:'.implode(',', Page::CATEGORIES)],
            'about' => ['nullable', 'string', 'max:300'],
            'guest_view' => ['nullable', 'boolean'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288'],
        ], [], ['cover' => __('صورة الغلاف')]);

        unset($data['cover'], $data['guest_view']);

        if ($page->maySetVisibility($request->user())) {
            $data['guest_view'] = $request->boolean('guest_view');
        }

        $page->update($data);

        if ($request->hasFile('cover')) {
            $old = $page->cover;
            $page->forceFill(['cover' => $media->store($request->file('cover'), 'covers', MediaService::COVER_RATIO)])->save();
            $media->delete($old);
        }

        return redirect()->route('pages.show', $page)->with('status', __('اتحفظت تعديلات الصفحة ✅'));
    }

    public function destroy(Request $request, Page $page, MediaService $media): RedirectResponse
    {
        abort_unless($page->isOwner($request->user()), 403);

        foreach ($page->posts()->get() as $post) {
            $media->delete($post->image);
            $post->delete();
        }

        $page->followers()->detach();
        $page->delete();

        return redirect()->route('pages.index')->with('status', __('الصفحة اتمسحت.'));
    }

    private function slugFor(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'page-'.Str::lower(Str::random(6));
        }

        $slug = $base;
        $i = 2;
        while (Page::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
