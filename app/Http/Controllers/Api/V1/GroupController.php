<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupJoinRequest;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Groups for the app: the groups a person is in, discovery, one group's wall,
 * and joining or leaving. The website's rules decide everything; this only
 * shapes them into JSON.
 */
class GroupController extends Controller
{
    public static function group(Group $g, ?User $me, array $rel = []): array
    {
        // A list hands in one person's place in every group at once, so a
        // screenful of groups does not cost three queries each.
        $loaded = $rel !== [];

        return [
            'id' => $g->id,
            'name' => $g->name,
            'slug' => $g->slug,
            'description' => $g->description,
            'privacy' => $g->privacy,
            'guest_view' => (bool) $g->guest_view,
            // The admin always decides; the people who run the group while he
            // leaves it to them. Read from the roles already in hand, so this
            // does not ask the members table once per group.
            'can_set_visibility' => $loaded
                ? $me !== null && ($me->is_admin
                    || (in_array($rel['role'][$g->id] ?? null, ['owner', 'admin'], true) && \App\Support\SiteSettings::membersCanOpenGroups()))
                : $g->maySetVisibility($me),
            'cover' => $g->coverUrl(),
            'owner' => $g->owner ? ContentController::user($g->owner) : null,
            'members' => $g->members_count ?? $g->members()->count(),
            'is_member' => $me ? ($loaded ? isset($rel['member'][$g->id]) : $g->isMember($me)) : false,
            'my_role' => $me ? ($loaded ? ($rel['role'][$g->id] ?? null) : $g->roleOf($me)) : null,
            'requested' => $me ? ($loaded ? isset($rel['requested'][$g->id]) : $g->requestFrom($me) !== null) : false,
            'created_at' => $g->created_at?->toIso8601String(),
        ];
    }

    /**
     * One person's membership, role and pending request across a whole list of
     * groups, in three queries instead of three per group.
     *
     * @param  iterable<Group>  $groups
     * @return array{member: array<int, true>, role: array<int, string|null>, requested: array<int, true>}
     */
    public static function relationships(?User $me, iterable $groups): array
    {
        $ids = collect($groups)->pluck('id')->all();
        $rel = ['member' => [], 'role' => [], 'requested' => []];

        if ($me === null || $ids === []) {
            return $rel;
        }

        foreach ($me->groups()->whereIn('groups.id', $ids)->get() as $group) {
            $rel['member'][$group->id] = true;
            $rel['role'][$group->id] = $group->pivot?->role;
        }

        $pending = \App\Models\GroupJoinRequest::query()
            ->where('user_id', $me->getKey())
            ->whereIn('group_id', $ids)
            ->where('status', 'pending')
            ->pluck('group_id')
            ->all();

        foreach ($pending as $id) {
            $rel['requested'][$id] = true;
        }

        return $rel;
    }

    /** My groups first, then open groups to discover. */
    public function index(Request $request): JsonResponse
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));
        $sort = $request->query('sort') === 'members' ? 'members' : 'new';

        $mine = $me->groups()->with('owner')->withCount('members')
            ->orderByDesc('group_members.created_at')->get();

        $groups = Group::with('owner')->withCount('members')
            ->where('privacy', 'public')
            ->when($q !== '', fn ($query) => $query->where(function ($inner) use ($q) {
                $like = '%'.$q.'%';
                $inner->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('owner', fn ($owner) => $owner->where('name', 'like', $like)->orWhere('username', 'like', $like));
            }))
            ->when($sort === 'members', fn ($query) => $query->orderByDesc('members_count'), fn ($query) => $query->latest())
            ->limit(30)
            ->get();

        $rel = self::relationships($me, $mine->concat($groups));

        return response()->json([
            'mine' => $mine->map(fn (Group $g) => self::group($g, $me, $rel))->values(),
            'groups' => $groups->map(fn (Group $g) => self::group($g, $me, $rel))->values(),
            'q' => $q,
            'sort' => $sort,
        ]);
    }

    /** One group: its wall when the person may see it, plus who runs it. */
    public function show(Request $request, Group $group): JsonResponse
    {
        $me = $request->user();
        $group->load('owner');
        $isMember = $group->isMember($me);
        // One rule for the door, shared with the website and the post link.
        $canSee = $group->canSee($me);

        $q = trim((string) $request->query('q', ''));

        $posts = $canSee
            ? $group->posts()
                ->whereNotIn('posts.user_id', $me->blockedUserIds())
                ->with('user')
                ->withCount(['likes', 'comments'])
                ->when($q !== '', fn ($query) => $query->whereRaw('lower(body) like ?', ['%'.mb_strtolower($q).'%']))
                ->limit(20)->get()
                ->map(fn (Post $p) => ContentController::post($p, $me))->values()
            : collect();

        $members = $canSee
            ? $group->members()->limit(12)->get()->map(fn (User $u) => ContentController::user($u))->values()
            : collect();

        $requests = $group->isAdmin($me)
            ? $group->joinRequests()->with('user')->where('status', 'pending')->latest()->get()
                ->map(fn ($r) => [
                    'id' => $r->id,
                    'user' => $r->user ? ContentController::user($r->user) : null,
                    'created_at' => $r->created_at?->toIso8601String(),
                ])->values()
            : collect();

        return response()->json([
            'group' => self::group($group, $me),
            'can_see' => $canSee,
            'posts' => $posts,
            'members' => $members,
            'requests' => $requests,
        ]);
    }

    /** Anyone can start a group from the phone, the same as on the website. */
    public function store(Request $request): JsonResponse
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

        return response()->json(['group' => self::group($group->fresh('owner'), $request->user())], 201);
    }

    /** The owner renames or re-scopes the group. The slug stays put so old links keep working. */
    public function update(Request $request, Group $group): JsonResponse
    {
        abort_unless($group->isAdmin($request->user()), 403, __('الجروب ده مش بتاعك.'));

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'privacy' => ['required', 'in:public,private'],
            'guest_view' => ['nullable', 'boolean'],
        ], [], ['name' => __('اسم الجروب')]);

        unset($data['guest_view']);

        if ($group->maySetVisibility($request->user())) {
            $data['guest_view'] = $request->boolean('guest_view');
        }

        $group->update($data);

        return response()->json(['group' => self::group($group->fresh('owner'), $request->user())]);
    }

    /** Deleting a group takes its posts and its member list with it, exactly like the website. */
    public function destroy(Request $request, Group $group): JsonResponse
    {
        abort_unless($group->isOwner($request->user()), 403, __('الجروب ده مش بتاعك.'));

        $media = app(\App\Services\MediaService::class);
        foreach ($group->posts()->get() as $post) {
            $media->delete($post->image);
            $post->delete();
        }

        $group->members()->detach();
        $group->joinRequests()->delete();
        $group->delete();

        return response()->json(['deleted' => true]);
    }

    /** The owner swaps the group's 16:9 cover band, the same crop the website stores. */
    public function cover(Request $request, Group $group): JsonResponse
    {
        abort_unless($group->isOwner($request->user()), 403, __('الجروب ده مش بتاعك.'));

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288'],
        ], [], ['image' => __('صورة الغلاف')]);

        $media = app(\App\Services\MediaService::class);
        $old = $group->cover;
        $group->forceFill(['cover' => $media->store($request->file('image'), 'covers', \App\Services\MediaService::COVER_RATIO)])->save();
        $media->delete($old);

        return response()->json(['group' => self::group($group->fresh('owner'), $request->user())]);
    }

    /** Everyone in the group, owners first, with the role each one holds. */
    public function members(Request $request, Group $group): JsonResponse
    {
        $me = $request->user();
        abort_unless($group->isMember($me), 403, __('الجروب ده مش بتاعك.'));

        $rows = $group->members()
            // A person I blocked is not shown back to me in the member list.
            ->whereNotIn('users.id', $me->blockedUserIds())
            ->orderByRaw("case group_members.role when 'owner' then 0 when 'admin' then 1 else 2 end")
            ->orderBy('users.name')
            ->get()
            ->map(fn (User $user) => [
                'user' => ContentController::user($user),
                'role' => $user->pivot?->role ?? 'member',
                'me' => $user->id === $me->id,
            ])->values();

        return response()->json([
            'members' => $rows,
            'can_manage' => $group->isAdmin($me),
            'is_owner' => $group->isOwner($me),
        ]);
    }

    /** A member adds somebody by username, and they hear about it once. */
    public function invite(Request $request, Group $group): JsonResponse
    {
        $me = $request->user();
        abort_unless($group->isMember($me), 403, __('الجروب ده مش بتاعك.'));

        $data = $request->validate(['username' => ['required', 'string', 'max:30']], [], ['username' => __('اسم المستخدم')]);
        $handle = ltrim(trim($data['username']), '@');
        $invitee = User::where('username', $handle)->first();

        if (! $invitee || $invitee->hasBlocked($request->user()) || $invitee->isBlockedBy($request->user())) {
            return response()->json(['message' => __('مفيش حساب بالاسم ده.')], 404);
        }

        if ($group->isMember($invitee)) {
            return response()->json(['message' => __(':name عضو في الجروب خلاص.', ['name' => $invitee->name])], 409);
        }

        $group->members()->attach($invitee->id, ['role' => 'member']);
        $group->joinRequests()->where('user_id', $invitee->id)->where('status', 'pending')->delete();

        $invitee->notify(new \App\Notifications\SocialActivity(
            message: __(':name ضافك لجروب :group', ['name' => $me->name, 'group' => $group->name]),
            url: route('groups.show', $group, false),
        ));

        return response()->json([
            'message' => __(':name بقى عضو في الجروب ✅', ['name' => $invitee->name]),
            'members' => $group->members()->count(),
        ], 201);
    }

    /** Owner promotes and demotes; an admin can only hand their own badge back. */
    public function setRole(Request $request, Group $group, string $username): JsonResponse
    {
        $me = $request->user();
        $user = User::where('username', ltrim($username, '@'))->firstOrFail();

        abort_unless($group->isAdmin($me), 403, __('الجروب ده مش بتاعك.'));
        abort_if($group->isOwner($user), 403, __('مالك الجروب مبيتغيرش.'));

        $data = $request->validate(['role' => ['required', 'in:admin,member']]);

        if (! $group->isOwner($me)) {
            abort_unless($group->roleOf($user) === 'admin' && $data['role'] === 'member', 403, __('الأدمن مبيقدرش يغير أدوار.'));
        }

        $group->members()->updateExistingPivot($user->id, ['role' => $data['role']]);

        return response()->json([
            'role' => $data['role'],
            'message' => $data['role'] === 'admin'
                ? __(':name بقى أدمن.', ['name' => $user->name])
                : __(':name بقى عضو عادي.', ['name' => $user->name]),
        ]);
    }

    /** The owner removes anyone but themselves; an admin removes plain members. */
    public function removeMember(Request $request, Group $group, string $username): JsonResponse
    {
        $me = $request->user();
        $user = User::where('username', ltrim($username, '@'))->firstOrFail();

        abort_unless($group->isAdmin($me), 403, __('الجروب ده مش بتاعك.'));
        abort_if($group->isOwner($user), 403, __('مالك الجروب مبيتشالش.'));
        abort_if($user->is($me), 403, __('مش ممكن تشيل نفسك.'));

        if (! $group->isOwner($me)) {
            abort_unless($group->roleOf($user) === 'member', 403, __('الأدمن مبيقدرش يشيل أدمن.'));
        }

        $group->members()->detach($user->id);

        return response()->json([
            'removed' => true,
            'message' => __(':name اتشال من الجروب.', ['name' => $user->name]),
        ]);
    }

    /** The owner's queue of people waiting to get into a private group. */
    public function requests(Request $request, Group $group): JsonResponse
    {
        abort_unless($group->isAdmin($request->user()), 403, __('الجروب ده مش بتاعك.'));

        $rows = $group->joinRequests()->with('user')->where('status', 'pending')->latest()->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'user' => $r->user ? ContentController::user($r->user) : null,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values();

        return response()->json(['requests' => $rows]);
    }

    /** Yes: they are in, and they hear about it once. */
    public function approve(Request $request, Group $group, int $joinRequest): JsonResponse
    {
        abort_unless($group->isAdmin($request->user()), 403, __('الجروب ده مش بتاعك.'));

        $row = $group->joinRequests()->where('status', 'pending')->findOrFail($joinRequest);

        $group->members()->syncWithoutDetaching([$row->user_id => ['role' => 'member']]);
        $row->update(['status' => 'approved']);

        $row->user?->notify(new SocialActivity(
            message: __('تمت موافقتك على جروب :group 🎉', ['group' => $group->name]),
            url: route('groups.show', $group, false),
        ));

        return response()->json([
            'message' => __(':name بقى عضو في الجروب.', ['name' => $row->user?->name ?? '']),
            'group' => self::group($group->fresh('owner'), $request->user()),
        ]);
    }

    /** No. The request stays on record but stops showing. */
    public function reject(Request $request, Group $group, int $joinRequest): JsonResponse
    {
        abort_unless($group->isAdmin($request->user()), 403, __('الجروب ده مش بتاعك.'));

        $row = $group->joinRequests()->where('status', 'pending')->findOrFail($joinRequest);
        $row->update(['status' => 'rejected']);

        return response()->json(['message' => __('رفضت طلب :name.', ['name' => $row->user?->name ?? ''])]);
    }

    /** A public group takes you in; a private one asks the owner first. */
    public function join(Request $request, Group $group): JsonResponse
    {
        $me = $request->user();

        if ($group->isMember($me)) {
            return response()->json(['group' => self::group($group, $me), 'message' => __('انت عضو بالفعل.')]);
        }

        if ($group->privacy === 'private') {
            abort_if($group->owner && ($group->owner->hasBlocked($me) || $me->hasBlocked($group->owner)), 403);

            $joinRequest = GroupJoinRequest::updateOrCreate(
                ['group_id' => $group->id, 'user_id' => $me->id],
                ['status' => 'pending'],
            );

            if ($joinRequest->wasRecentlyCreated) {
                $group->owner->notify(new SocialActivity(
                    message: __(':name طلب ينضم لجروب :group', ['name' => $me->name, 'group' => $group->name]),
                    url: route('groups.show', $group, false),
                ));
            }

            return response()->json([
                'group' => self::group($group->fresh('owner'), $me),
                'message' => __('طلبك اتبعت. مستني موافقة صاحب الجروب.'),
            ]);
        }

        $group->members()->syncWithoutDetaching([$me->id => ['role' => 'member']]);

        return response()->json([
            'group' => self::group($group->fresh('owner'), $me),
            'message' => __('بقيت عضو في :name', ['name' => $group->name]),
        ]);
    }

    public function leave(Request $request, Group $group): JsonResponse
    {
        $me = $request->user();

        if ($group->isOwner($me)) {
            return response()->json(['message' => __('صاحب الجروب مينفعش يسيب جروبه.')], 422);
        }

        $group->members()->detach($me->id);

        return response()->json([
            'group' => self::group($group->fresh('owner'), $me),
            'message' => __('خرجت من الجروب.'),
        ]);
    }

    /** Posting on the wall: members only, same rule as the website. */
    public function post(Request $request, Group $group): JsonResponse
    {
        abort_unless($group->isMember($request->user()), 403, __('لازم تكون عضو في الجروب عشان تنشر.'));

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $post = Post::create([
            'user_id' => $request->user()->id,
            'group_id' => $group->id,
            'body' => $data['body'],
        ]);

        return response()->json(['post' => ContentController::post($post->load('user'), $request->user())], 201);
    }
}
