<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Post;
use App\Services\MediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PageController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user();

        return view('pages_/index', [
            'mine' => $me->followedPages()->withCount('followers')->orderByDesc('page_followers.created_at')->get(),
            'owned' => Page::where('owner_id', $me->id)->withCount('followers')->get(),
            'pages' => Page::with('owner')->withCount('followers')->latest()->paginate(12),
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
            'slug' => $this->slugFor($data['name']),
            'category' => $data['category'],
            'about' => $data['about'] ?? null,
            'owner_id' => $request->user()->id,
        ]);

        $page->followers()->attach($request->user()->id);

        return redirect()->route('pages.show', $page)->with('status', __('الصفحة اتعملت ✅'));
    }

    public function show(Request $request, Page $page): View
    {
        $page->load('owner');
        $me = $request->user();

        return view('pages_/show', [
            'page' => $page,
            'isFollowing' => $page->isFollowedBy($me),
            'followersCount' => $page->followers()->count(),
            'posts' => $page->posts()->with(['user', 'likes', 'comments.user', 'reposts', 'repostOf'])->paginate(15),
        ]);
    }

    public function follow(Request $request, Page $page): RedirectResponse
    {
        $page->followers()->syncWithoutDetaching([$request->user()->id]);

        return back()->with('status', __('بقيت متابع :name', ['name' => $page->name]));
    }

    public function unfollow(Request $request, Page $page): RedirectResponse
    {
        $page->followers()->detach($request->user()->id);

        return back()->with('status', __('لغيت متابعة :name', ['name' => $page->name]));
    }

    public function post(Request $request, Page $page, MediaService $media): RedirectResponse
    {
        abort_unless($page->isOwner($request->user()), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        Post::create([
            'user_id' => $request->user()->id,
            'page_id' => $page->id,
            'body' => $data['body'],
            'image' => $media->store($request->file('image'), 'posts'),
        ]);

        return back()->with('status', __('البوست اتنشر على الصفحة ✅'));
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
