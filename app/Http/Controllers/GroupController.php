<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupJoinRequest;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialActivity;
use App\Services\MediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

use Illuminate\View\View;

class GroupController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user();

        $q = trim((string) $request->query('q', ''));
        $sort = $request->query('sort') === 'members' ? 'members' : 'new';

        // Discovery lists open groups only: a closed group is findable by name in
        // search, but it is not advertised to people the owner never let in.
        $groups = Group::with('owner')->withCount('members')
            ->where('privacy', 'public')
            ->when($q !== '', fn ($query) => $query->where(function ($inner) use ($q) {
                $like = \App\Support\ArabicSearch::like($q);
                $inner->whereRaw(\App\Support\ArabicSearch::column('name').' like ?', [$like])
                    ->orWhereRaw(\App\Support\ArabicSearch::column('description').' like ?', [$like])
                    ->orWhereHas('owner', fn ($owner) => $owner->whereRaw(\App\Support\ArabicSearch::column('name').' like ?', [$like])
                        ->orWhereRaw(\App\Support\ArabicSearch::column('username').' like ?', [$like]));
            }))
            ->when($sort === 'members', fn ($query) => $query->orderByDesc('members_count'), fn ($query) => $query->latest())
            ->paginate(12)
            ->withQueryString();

        return view('groups.index', [
            'mine' => $me->groups()->withCount('members')->orderByDesc('group_members.created_at')->get(),
            'groups' => $groups,
            'q' => $q,
            'sort' => $sort,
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
            'slug' => Group::uniqueSlug($data['name']),
            'description' => $data['description'] ?? null,
            'privacy' => $data['privacy'],
            'owner_id' => $request->user()->id,
        ]);

        $group->members()->attach($request->user()->id, ['role' => 'owner']);

        return redirect()->route('groups.show', $group)->with('status', __('الجروب اتعمل ✅'));
    }

    public function show(Request $request, Group $group): View|RedirectResponse
    {
        $me = $request->user();
        $group->load('owner');

        // A group the owner has not opened to anyone is for people with an
        // account, and a closed group shows nothing at all to a stranger.
        if ($me === null && ! $group->canSee($me)) {
            return redirect()->guest(route('login'));
        }

        $isMember = $group->isMember($me);
        // Open to anyone means anyone, signed in or not; otherwise the wall is
        // for members, and for everyone signed in while the group is public.
        $canSee = $group->canSee($me);
        $hidden = $me !== null ? $me->blockedUserIds() : collect();
        $q = trim((string) $request->query('q', ''));

        return view('groups.show', [
            'group' => $group,
            'isMember' => $isMember,
            'isOwner' => $group->isOwner($me),
            // A private group still shows its name and who runs it, but not the wall.
            'posts' => $canSee
                ? $group->posts()
                    ->whereNotIn('posts.user_id', $hidden)
                    ->with(['user', 'likes', 'comments' => fn ($q) => $q->notBlockedBy($me)->with('user'), 'reposts', 'repostOf'])
                    ->when($q !== '', fn ($query) => $query->whereRaw('lower(body) like ?', ['%'.mb_strtolower($q).'%']))
                    ->paginate(15)
                : null,
            'q' => $q,
            'members' => $canSee
                ? $group->members()->whereNotIn('users.id', $me?->blockedUserIds() ?? [])->orderByDesc('group_members.role')->limit(12)->get()
                : collect(),
            'membersCount' => $group->members()->count(),
            'myRequest' => $group->requestFrom($me),
            'requests' => $group->isAdmin($me)
                ? $group->joinRequests()->with('user')->where('status', 'pending')->latest()->get()
                : collect(),
        ]);
    }

    public function join(Request $request, Group $group): RedirectResponse
    {
        $me = $request->user();

        if ($group->isMember($me)) {
            return back();
        }

        // A public group takes you in; a private one asks the owner first.
        if ($group->privacy === 'private') {
            abort_if($group->owner && ($group->owner->hasBlocked($me) || $me->hasBlocked($group->owner)), 403);

            $joinRequest = GroupJoinRequest::updateOrCreate(
                ['group_id' => $group->id, 'user_id' => $me->id],
                ['status' => 'pending'],
            );

            // The owner is the only one who can answer, so tell them once per
            // new request. Re-requesting after a cancel counts as new.
            if ($joinRequest->wasRecentlyCreated) {
                $group->owner->notify(new SocialActivity(
                    message: __(':name طلب ينضم لجروب :group', ['name' => $me->name, 'group' => $group->name]),
                    url: route('groups.show', $group, false),
                ));
            }

            return back()->with('status', __('طلبك اتبعت. مستني موافقة صاحب الجروب.'));
        }

        $group->members()->syncWithoutDetaching([$me->id => ['role' => 'member']]);

        return back()->with('status', __('بقيت عضو في :name', ['name' => $group->name]));
    }

    /** The owner says yes to someone who asked to join a private group. */
    public function approve(Request $request, Group $group, GroupJoinRequest $joinRequest): RedirectResponse
    {
        abort_unless($group->isAdmin($request->user()), 403);
        abort_unless($joinRequest->group_id === $group->id, 404);

        $group->members()->syncWithoutDetaching([$joinRequest->user_id => ['role' => 'member']]);
        $joinRequest->update(['status' => 'approved']);

        // The person who asked should not have to keep opening the group to
        // find out whether they got in.
        $joinRequest->user->notify(new SocialActivity(
            message: __('تمت موافقتك على جروب :group 🎉', ['group' => $group->name]),
            url: route('groups.show', $group, false),
        ));

        return back()->with('status', __(':name بقى عضو في الجروب.', ['name' => $joinRequest->user->name]));
    }

    /** The owner says no. The request stays on record but stops showing. */
    public function reject(Request $request, Group $group, GroupJoinRequest $joinRequest): RedirectResponse
    {
        abort_unless($group->isAdmin($request->user()), 403);
        abort_unless($joinRequest->group_id === $group->id, 404);

        $joinRequest->update(['status' => 'rejected']);

        return back()->with('status', __('رفضت طلب :name.', ['name' => $joinRequest->user->name]));
    }

    /** Take back a request that has not been answered yet. */
    public function cancelRequest(Request $request, Group $group): RedirectResponse
    {
        $group->joinRequests()->where('user_id', $request->user()->id)->where('status', 'pending')->delete();

        return back()->with('status', __('شلت طلب الانضمام.'));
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
            'poll_options' => ['nullable', 'array', 'max:4'],
            'poll_options.*' => ['nullable', 'string', 'max:80'],
            'poll_ends_at' => ['nullable', 'date', 'after:now'],
        ]);

        $post = Post::create([
            'user_id' => $request->user()->id,
            'group_id' => $group->id,
            'body' => $data['body'],
            'image' => $media->store($request->file('image'), 'posts'),
        ]);

        \App\Models\PostPoll::attach($post, $data['poll_options'] ?? [], $data['poll_ends_at'] ?? null);

        return back()->with('status', __('البوست اتنشر في الجروب ✅'));
    }


    public function edit(Request $request, Group $group): View
    {
        // An admin of the group runs it as well as the owner does, and the site
        // admin can step in, because the visibility switch is his call.
        abort_unless($group->isAdmin($request->user()) || $request->user()?->is_admin, 403);

        return view('groups.edit', [
            'group' => $group,
            'canChooseVisibility' => $group->maySetVisibility($request->user()),
        ]);
    }

    public function update(Request $request, Group $group, MediaService $media): RedirectResponse
    {
        abort_unless($group->isAdmin($request->user()) || $request->user()?->is_admin, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'privacy' => ['required', 'in:public,private'],
            'guest_view' => ['nullable', 'boolean'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288'],
        ], [], ['cover' => __('صورة الغلاف')]);

        unset($data['cover'], $data['guest_view']);

        // Who may open the group is the admin's switch, unless he left it to
        // the people who run their own groups.
        if ($group->maySetVisibility($request->user())) {
            $data['guest_view'] = $request->boolean('guest_view');
        }

        $group->update($data);

        // The cover is stored as the 16:9 band the group page shows.
        if ($request->hasFile('cover')) {
            $old = $group->cover;
            $group->forceFill(['cover' => $media->store($request->file('cover'), 'covers', MediaService::COVER_RATIO)])->save();
            $media->delete($old);
        }

        return redirect()->route('groups.show', $group)->with('status', __('اتحفظت تعديلات الجروب ✅'));
    }

    public function destroy(Request $request, Group $group, MediaService $media): RedirectResponse
    {
        abort_unless($group->isOwner($request->user()), 403);

        foreach ($group->posts()->get() as $post) {
            $media->delete($post->image);
            $post->delete();
        }

        $group->members()->detach();
        $group->delete();

        return redirect()->route('groups.index')->with('status', __('الجروب اتمسح.'));
    }

    public function members(Request $request, Group $group): View
    {
        $me = $request->user();
        abort_unless($group->isMember($me), 403);

        $q = trim((string) $request->query('q', ''));
        $role = (string) $request->query('role', '');

        $members = $group->members()
            ->when($q !== '', fn ($query) => $query->where(function ($inner) use ($q) {
                $like = \App\Support\ArabicSearch::like($q);
                $inner->whereRaw(\App\Support\ArabicSearch::column('users.name').' like ?', [$like])
                    ->orWhereRaw(\App\Support\ArabicSearch::column('users.username').' like ?', [$like]);
            }))
            ->when(in_array($role, ['admin', 'member'], true), fn ($query) => $query->where('group_members.role', $role))
            ->orderByRaw("case group_members.role when 'owner' then 0 when 'admin' then 1 else 2 end")
            ->orderBy('users.name')
            ->paginate(30)
            ->withQueryString();

        return view('groups.members', [
            'group' => $group,
            'members' => $members,
            'canManage' => $group->isAdmin($me),
            'isOwner' => $group->isOwner($me),
            'q' => $q,
            'role' => $role,
        ]);
    }

    /**
     * A member adds someone they already know by username. No request cycle:
     * the person is in the group and gets one bell notification about it.
     */
    public function invite(Request $request, Group $group): RedirectResponse
    {
        abort_unless($group->isMember($request->user()), 403);

        $data = $request->validate([
            'username' => ['required', 'string', 'max:30'],
        ], [], ['username' => __('اسم المستخدم')]);

        $handle = ltrim(trim($data['username']), '@');
        $invitee = User::where('username', $handle)->first();

        if (! $invitee || $invitee->hasBlocked($request->user()) || $invitee->isBlockedBy($request->user())) {
            return back()->withErrors(['username' => __('مفيش حساب بالاسم ده.')]);
        }

        if ($group->isMember($invitee)) {
            return back()->with('status', __(':name عضو في الجروب خلاص.', ['name' => $invitee->name]));
        }

        $group->members()->attach($invitee->id, ['role' => 'member']);

        // An invitation answers an open request, so nothing is left waiting.
        $group->joinRequests()->where('user_id', $invitee->id)->where('status', 'pending')->delete();

        $invitee->notify(new SocialActivity(
            message: __(':name ضافك لجروب :group', ['name' => $request->user()->name, 'group' => $group->name]),
            url: route('groups.show', $group, false),
        ));

        return back()->with('status', __('ضفت :name للجروب.', ['name' => $invitee->name]));
    }

    /** The owner or an admin can make a member an admin, or take that back. */
    public function setRole(Request $request, Group $group, User $user): RedirectResponse
    {
        abort_unless($group->isAdmin($request->user()), 403);
        abort_if($group->isOwner($user), 403);

        // Only the owner decides who is an admin: an admin can hand the badge
        // back, but cannot promote people or demote other admins.
        if (! $group->isOwner($request->user())) {
            abort_unless($group->roleOf($user) === 'admin' && $request->input('role') === 'member', 403);
        }

        $data = $request->validate(['role' => ['required', 'in:admin,member']]);

        $group->members()->updateExistingPivot($user->id, ['role' => $data['role']]);

        return back()->with('status', $data['role'] === 'admin'
            ? __(':name بقى أدمن.', ['name' => $user->name])
            : __(':name بقى عضو عادي.', ['name' => $user->name]));
    }

    /** The owner removes anyone but themselves; an admin removes plain members. */
    public function removeMember(Request $request, Group $group, User $user): RedirectResponse
    {
        abort_unless($group->isAdmin($request->user()), 403);
        abort_if($group->isOwner($user), 403);
        abort_if($user->is($request->user()), 403);

        if (! $group->isOwner($request->user())) {
            abort_unless($group->roleOf($user) === 'member', 403);
        }

        $group->members()->detach($user->id);

        return back()->with('status', __(':name اتشال من الجروب.', ['name' => $user->name]));
    }

}
