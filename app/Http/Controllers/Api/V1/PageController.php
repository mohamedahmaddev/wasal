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

        return response()->json([
            'data' => $pages->getCollection()->map(fn (Page $page) => self::page($page, $me))->values(),
            'mine' => $me->followedPages()->withCount('followers')->orderByDesc('page_followers.created_at')->get()
                ->map(fn (Page $page) => self::page($page, $me))->values(),
            'owned' => Page::where('owner_id', $me->id)->withCount('followers')->get()
                ->map(fn (Page $page) => self::page($page, $me))->values(),
            'categories' => Page::CATEGORIES,
            'page' => $pages->currentPage(),
            'has_more' => $pages->hasMorePages(),
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $page = Page::where('slug', $slug)->with('owner')->withCount('followers')->firstOrFail();
        $posts = $page->posts()->with('user')->withCount(['likes', 'comments'])->paginate(12);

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

    /** Follow and unfollow in one call: the app has a single button. */
    public function follow(Request $request, string $slug): JsonResponse
    {
        $me = $request->user();
        $page = Page::where('slug', $slug)->firstOrFail();

        $on = $page->followers()->whereKey($me->id)->exists();
        $on ? $page->followers()->detach($me->id) : $page->followers()->attach($me->id);

        return response()->json([
            'following' => ! $on,
            'followers_count' => $page->followers()->count(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function page(Page $page, ?User $me): array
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
            'following' => $page->isFollowedBy($me),
            'mine' => $page->isOwner($me),
        ];
    }
}
