<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Pages (brand and business pages) for the phone: browse, read, follow, create. */
class PageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');
        $sort = $request->query('sort') === 'followers' ? 'followers' : 'new';

        $pages = Page::with('owner')->withCount('followers')
            ->when($q !== '', fn ($query) => $query->where(function ($inner) use ($q) {
                $like = '%'.$q.'%';
                $inner->where('name', 'like', $like)->orWhere('about', 'like', $like);
            }))
            ->when(in_array($category, Page::CATEGORIES, true), fn ($query) => $query->where('category', $category))
            ->when($sort === 'followers', fn ($query) => $query->orderByDesc('followers_count'), fn ($query) => $query->latest())
            ->paginate(12);

        $followedIds = $me->followedPages()->pluck('pages.id')->all();

        return response()->json([
            'data' => $pages->getCollection()->map(fn (Page $page) => self::page($page, $me, $followedIds))->values(),
            'mine' => $me->followedPages()->with('owner')->withCount('followers')->orderByDesc('page_followers.created_at')->get()
                ->map(fn (Page $page) => self::page($page, $me, $followedIds))->values(),
            'owned' => Page::where('owner_id', $me->id)->with('owner')->withCount('followers')->get()
                ->map(fn (Page $page) => self::page($page, $me, $followedIds))->values(),
            'categories' => Page::CATEGORIES,
            'page' => $pages->currentPage(),
            'has_more' => $pages->hasMorePages(),
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $page = Page::where('slug', $slug)->with('owner')->withCount('followers')->firstOrFail();
        $posts = $page->posts()->whereNotIn('posts.user_id', $request->user()->blockedUserIds())->with('user')->withCount(['likes', 'comments'])->paginate(12);

        return response()->json([
            'page' => self::page($page, $request->user()),
            'posts' => $posts->getCollection()->map(fn ($post) => ContentController::post($post, $request->user()))->values(),
            'has_more' => $posts->hasMorePages(),
        ]);
    }

    public function store(Request $request): JsonResponse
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

        return response()->json(['page' => self::page($page->fresh()->loadCount('followers'), $request->user())], 201);
    }

    /** Editing a page from the phone. The slug stays put, like the website: links keep working. */
    public function update(Request $request, string $slug): JsonResponse
    {
        $me = $request->user();
        $page = Page::where('slug', $slug)->firstOrFail();

        abort_unless($page->isOwner($me), 403, __('الصفحة دي مش بتاعتك.'));

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'category' => ['required', 'in:'.implode(',', Page::CATEGORIES)],
            'about' => ['nullable', 'string', 'max:300'],
            'guest_view' => ['nullable', 'boolean'],
        ]);

        unset($data['guest_view']);

        if ($page->maySetVisibility($me)) {
            $data['guest_view'] = $request->boolean('guest_view');
        }

        $page->update($data);

        return response()->json(['page' => self::page($page->fresh()->loadCount('followers'), $me)]);
    }

    /** The owner swaps the page's 16:9 cover band, the same crop the website stores. */
    public function cover(Request $request, string $slug): JsonResponse
    {
        $me = $request->user();
        $page = Page::where('slug', $slug)->firstOrFail();

        abort_unless($page->isOwner($me), 403, __('الصفحة دي مش بتاعتك.'));

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288'],
        ], [], ['image' => __('صورة الغلاف')]);

        $media = app(\App\Services\MediaService::class);
        $old = $page->cover;
        $page->forceFill(['cover' => $media->store($request->file('image'), 'covers', \App\Services\MediaService::COVER_RATIO)])->save();
        $media->delete($old);

        return response()->json(['page' => self::page($page->fresh()->loadCount('followers'), $me)]);
    }

    /** Deleting a page takes its posts with it, exactly like the website. */
    public function destroy(Request $request, string $slug): JsonResponse
    {
        $me = $request->user();
        $page = Page::where('slug', $slug)->firstOrFail();

        abort_unless($page->isOwner($me), 403, __('الصفحة دي مش بتاعتك.'));

        $media = app(\App\Services\MediaService::class);
        foreach ($page->posts()->get() as $post) {
            $media->delete($post->image);
            $post->delete();
        }

        $page->followers()->detach();
        $page->delete();

        return response()->json(['deleted' => true]);
    }

    /** The owner writes on the page from the phone, and its followers hear about it. */
    public function storePost(Request $request, string $slug): JsonResponse
    {
        $me = $request->user();
        $page = Page::where('slug', $slug)->firstOrFail();

        abort_unless($page->isOwner($me), 403, __('البوستات دي بتاعة صاحب الصفحة بس.'));

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $post = \App\Models\Post::create([
            'user_id' => $me->id,
            'page_id' => $page->id,
            'body' => $data['body'],
        ]);

        // People follow a page to hear from it: one bell each, never the owner.
        foreach ($page->followers()->where('users.id', '!=', $me->getKey())->pluck('users.id') as $followerId) {
            \App\Models\User::find($followerId)?->notify(new \App\Notifications\SocialActivity(
                message: __('صفحة :page نزلت بوست جديد 📣', ['page' => $page->name]),
                url: route('posts.show', $post, false),
            ));
        }

        return response()->json([
            'post' => ContentController::post($post->fresh()->load('user')->loadCount(['likes', 'comments']), $me),
        ], 201);
    }

    /** Follow and unfollow in one call: the app has a single button. */
    public function follow(Request $request, string $slug, \App\Services\PageFollowService $follow): JsonResponse
    {
        $page = Page::where('slug', $slug)->firstOrFail();
        $result = $follow->toggle($page, $request->user());

        return response()->json([
            'following' => $result['following'],
            'followers_count' => $result['count'],
        ]);
    }

    /** @return array<string, mixed> */
    public static function page(Page $page, ?User $me, ?array $followedIds = null): array
    {
        return [
            'id' => $page->id,
            'name' => $page->name,
            'slug' => $page->slug,
            'category' => $page->category,
            'about' => $page->about,
            'cover' => $page->coverUrl(),
            'owner' => $page->owner ? [
                'id' => $page->owner->id,
                'name' => $page->owner->name,
                'username' => $page->owner->username,
                'avatar' => $page->owner->avatarUrl(),
            ] : null,
            'followers_count' => (int) ($page->followers_count ?? $page->followers()->count()),
            // A list hands in every page this person follows at once, so a
            // screenful of pages does not cost a query each.
            'following' => $me === null
                ? false
                : ($followedIds === null ? $page->isFollowedBy($me) : in_array($page->id, $followedIds, true)),
            'mine' => $page->isOwner($me),
            'guest_view' => (bool) $page->guest_view,
            'can_set_visibility' => $page->maySetVisibility($me),
        ];
    }
}
