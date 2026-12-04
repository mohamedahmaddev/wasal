<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Post;
use App\Services\MediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class GroupController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user();

        return view('groups.index', [
            'mine' => $me->groups()->withCount('members')->orderByDesc('group_members.created_at')->get(),
            'groups' => Group::with('owner')->withCount('members')
                ->where('privacy', 'public')
                ->latest()
                ->paginate(12),
        ]);
    }

    public function create(): View
    {
        return view('groups.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'privacy' => ['required', 'in:public,private'],
        ], [], ['name' => __('اسم الجروب')]);

        $group = Group::create([
            'name' => $data['name'],
            'slug' => $this->slugFor($data['name']),
            'description' => $data['description'] ?? null,
            'privacy' => $data['privacy'],
            'owner_id' => $request->user()->id,
        ]);

        $group->members()->attach($request->user()->id, ['role' => 'owner']);

        return redirect()->route('groups.show', $group)->with('status', __('الجروب اتعمل ✅'));
    }

    public function show(Request $request, Group $group): View
    {
        abort_unless($group->canSee($request->user()), 403);

        $group->load('owner');
        $isMember = $group->isMember($request->user());

        return view('groups.show', [
            'group' => $group,
            'isMember' => $isMember,
            'members' => $group->members()->orderByDesc('group_members.role')->limit(12)->get(),
            'membersCount' => $group->members()->count(),
            // A private group shows nothing to someone who is not in it.
            'posts' => ($group->privacy === 'public' || $isMember)
                ? $group->posts()->with(['user', 'likes', 'comments.user', 'reposts', 'repostOf'])->paginate(15)
                : null,
        ]);
    }

    public function join(Request $request, Group $group): RedirectResponse
    {
        $group->members()->syncWithoutDetaching([$request->user()->id => ['role' => 'member']]);

        return back()->with('status', __('بقيت عضو في :name', ['name' => $group->name]));
    }

    public function leave(Request $request, Group $group): RedirectResponse
    {
        if ($group->isOwner($request->user())) {
            return back()->withErrors(['group' => __('صاحب الجروب مينفعش يسيب جروبه.')]);
        }

        $group->members()->detach($request->user()->id);

        return back()->with('status', __('خرجت من الجروب.'));
    }

    public function post(Request $request, Group $group, MediaService $media): RedirectResponse
    {
        abort_unless($group->isMember($request->user()), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        Post::create([
            'user_id' => $request->user()->id,
            'group_id' => $group->id,
            'body' => $data['body'],
            'image' => $media->store($request->file('image'), 'posts'),
        ]);

        return back()->with('status', __('البوست اتنشر في الجروب ✅'));
    }

    private function slugFor(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'group-'.Str::lower(Str::random(6));
        }

        $slug = $base;
        $i = 2;
        while (Group::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
