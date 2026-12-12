<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventComment;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    /** What is coming up on وصال, with the ones I answered first. */
    public function index(Request $request): View
    {
        $me = $request->user();

        // Events I said yes or maybe to, soonest first.
        $mine = $me
            ? Event::query()
                ->where(fn ($query) => $query
                    ->whereHas('attendees', fn ($inner) => $inner->where('user_id', $me->id))
                    // A private event I was invited to belongs on my list: the
                    // notification is easy to lose, the list is where I look.
                    ->orWhereHas('invites', fn ($inner) => $inner->where('invited_id', $me->id)))
                ->upcoming()
                ->with('host')
                ->withCount(['going as going_count', 'interested as interested_count', 'comments as comments_count'])
                ->orderBy('starts_at')
                ->limit(6)
                ->get()
            : collect();

        $events = Event::query()
            ->where('privacy', 'public')
            ->upcoming()
            ->when($mine->isNotEmpty(), fn ($query) => $query->whereNotIn('id', $mine->pluck('id')))
            ->with('host')
            ->withCount(['going as going_count', 'interested as interested_count', 'comments as comments_count'])
            ->paginate(12);

        // What already happened stays visible: people look back at who came.
        $past = Event::query()
            ->where('privacy', 'public')
            ->past()
            ->with('host')
            ->withCount(['going as going_count', 'interested as interested_count', 'comments as comments_count'])
            ->limit(6)
            ->get();

        return view('events.index', ['events' => $events, 'mine' => $mine, 'past' => $past]);
    }

    /**
     * The month, one box per day. The list answers "what is next"; this answers
     * "what is on the 24th", which is the question people actually ask.
     */
    public function month(Request $request): View
    {
        $me = $request->user();

        $raw = (string) $request->query('month', '');
        $start = preg_match('/^\d{4}-\d{2}$/', $raw)
            ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $raw.'-01')->startOfMonth()
            : now()->startOfMonth();

        $events = Event::query()
            ->whereBetween('starts_at', [$start->copy()->startOfMonth(), $start->copy()->endOfMonth()])
            ->where(fn ($query) => $query->where('privacy', 'public')->when($me, fn ($q) => $q->orWhere('user_id', $me->id)))
            ->with('host')
            ->withCount(['going as going_count', 'comments as comments_count'])
            ->orderBy('starts_at')
            ->get();

        // The grid starts on a Saturday: that is the first day of the week here.
        $gridStart = $start->copy()->startOfWeek(\Illuminate\Support\Carbon::SATURDAY);
        $gridEnd = $start->copy()->endOfMonth()->endOfWeek(\Illuminate\Support\Carbon::FRIDAY);

        return view('events.month', [
            'start' => $start,
            'gridStart' => $gridStart,
            'gridEnd' => $gridEnd,
            'events' => $events,
            'byDay' => $events->groupBy(fn (Event $event) => $event->starts_at->toDateString()),
            'day' => (string) $request->query('day', ''),
        ]);
    }

    public function create(Request $request): View
    {
        // A day picked in the month grid carries into the form, so nobody retypes it.
        $date = (string) $request->query('date', '');
        $startsAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date.'T20:00' : '';

        return view('events.create', ['date' => $startsAt]);
    }

    public function store(Request $request, MediaService $media): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'place' => ['nullable', 'string', 'max:120'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'privacy' => ['nullable', 'in:public,private'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $event = Event::create([
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'place' => $data['place'] ?? null,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'] ?? null,
            'privacy' => $data['privacy'] ?? 'public',
            'cover' => $media->store($request->file('cover'), 'events'),
        ]);

        // Whoever made the event is coming to it.
        $event->attendees()->create(['user_id' => $request->user()->id, 'status' => 'going']);

        return redirect()->route('events.show', $event)->with('status', __('المناسبة اتعملت ✅'));
    }

    public function edit(Request $request, Event $event): View
    {
        abort_unless($event->isHostedBy($request->user()), 403);

        return view('events.edit', ['event' => $event]);
    }

    /** The host fixes a typo, a time or the place. */
    public function update(Request $request, Event $event, MediaService $media): RedirectResponse
    {
        abort_unless($event->isHostedBy($request->user()), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'place' => ['nullable', 'string', 'max:120'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'privacy' => ['nullable', 'in:public,private'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $event->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'place' => $data['place'] ?? null,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'] ?? null,
            'privacy' => $data['privacy'] ?? 'public',
            'cover' => $request->hasFile('cover') ? $media->store($request->file('cover'), 'events') : $event->cover,
        ]);

        return redirect()->route('events.show', $event)->with('status', __('المناسبة اتعدلت ✅'));
    }

    public function show(Request $request, Event $event): View
    {
        // A private event opens for the host and the people they invited, and
        // for nobody else: the invite notification is the only door.
        abort_unless($event->canSee($request->user()), 404);

        $event->load('host')->loadCount(['going as going_count', 'interested as interested_count']);

        $me = $request->user();
        $canInvite = $me !== null && ($event->isHostedBy($me) || $event->statusFor($me) !== null);

        // Friends who have not answered yet, so an invitation is one tap.
        $invitable = $canInvite
            ? $me->followers()
                ->whereNotIn('users.id', $event->attendees()->select('user_id'))
                ->whereNotIn('users.id', $event->invites()->select('invited_id'))
                // Someone I blocked is not an invitation I can send: the invite
                // itself refuses, so offering the name is only a dead end.
                ->whereNotIn('users.id', $me->blockedUserIds())
                ->where('users.id', '!=', $me->id)
                ->limit(12)
                ->get()
            : collect();

        $hidden = $me ? $me->blockedUserIds() : collect();

        return view('events.show', [
            'event' => $event,
            'going' => $event->going()->whereNotIn('user_id', $hidden)->with('user')->latest()->limit(24)->get(),
            'myStatus' => $event->statusFor($me),
            'invitable' => $invitable,
            'comments' => $event->comments()->whereNotIn('user_id', $hidden)->with('user')->oldest()->limit(100)->get(),
        ]);
    }

    /** The event as a calendar file, for the phone's own reminders. */
    public function calendar(Request $request, Event $event): Response
    {
        abort_unless($event->canSee($request->user()), 404);

        $name = 'wasal-event-'.$event->id.'.ics';

        return response(\App\Support\EventCalendar::for($event, route('events.show', $event)))
            ->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="'.$name.'"')
            ->header('Cache-Control', 'no-store, max-age=0');
    }

    /** Say something on the event page: a question, a plan, a meeting point. */
    public function comment(Request $request, Event $event): RedirectResponse
    {
        $me = $request->user();
        abort_unless($event->canSee($me), 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        $event->comments()->create(['user_id' => $me->id, 'body' => $data['body']]);

        // The host hears about it, unless they are the one writing.
        if (! $event->isHostedBy($me)) {
            $event->host?->notify(new \App\Notifications\SocialActivity(
                message: __(':name كتب على مناسبتك :title 💬', ['name' => $me->name, 'title' => $event->title]),
                url: route('events.show', $event, false),
                kind: 'event',
                actorId: $me->id,
            ));
        }

        return back()->with('status', __('التعليق اتضاف ✅'));
    }

    /** Whoever wrote it, or the host, can take it off. */
    public function uncomment(Request $request, Event $event, EventComment $comment): RedirectResponse
    {
        abort_unless($comment->event_id === $event->id, 404);

        $me = $request->user();
        abort_unless($comment->user_id === $me->id || $event->isHostedBy($me), 403);

        $comment->delete();

        return back()->with('status', __('التعليق اتشال.'));
    }

    /** Ask a friend to come along; they hear about it in the bell. */
    public function invite(Request $request, Event $event): RedirectResponse
    {
        $me = $request->user();
        abort_unless($event->isHostedBy($me) || $event->statusFor($me) !== null, 403);

        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $invited = User::findOrFail($data['user_id']);

        abort_if($invited->id === $me->id, 422);
        abort_if($invited->hasBlocked($me) || $me->hasBlocked($invited), 404);
        abort_if($event->statusFor($invited) !== null, 422, __('الشخص ده سجل خلاص.'));

        $invite = $event->invites()->firstOrCreate(
            ['invited_id' => $invited->id],
            ['inviter_id' => $me->id],
        );

        if ($invite->wasRecentlyCreated) {
            $invited->notify(new \App\Notifications\SocialActivity(
                message: __(':name داعيك لمناسبة :title 🎉', ['name' => $me->name, 'title' => $event->title]),
                url: route('events.show', $event, false),
                kind: 'event',
                actorId: $me->id,
            ));
        }

        return back()->with('status', __('الدعوة اتبعتت ✅'));
    }

    public function join(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->canSee($request->user()), 404);

        $data = $request->validate(['status' => ['nullable', 'in:going,interested']]);

        $before = $event->statusFor($request->user());

        $event->attendees()->updateOrCreate(
            ['user_id' => $request->user()->id],
            ['status' => $data['status'] ?? 'going'],
        );

        // The host hears about a new yes, not about someone changing their mind twice.
        if ($before === null && ! $event->isHostedBy($request->user())) {
            $event->host?->notify(new \App\Notifications\SocialActivity(
                message: __(':name جاي لمناسبتك :title 🎉', ['name' => $request->user()->name, 'title' => $event->title]),
                url: route('events.show', $event, false),
                kind: 'event',
                actorId: $request->user()->id,
            ));
        }

        return back()->with('status', __('تمام، سجلناك في المناسبة ✅'));
    }

    public function leave(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->canSee($request->user()), 404);

        $event->attendees()->where('user_id', $request->user()->id)->delete();

        return back()->with('status', __('شيلناك من المناسبة.'));
    }

    public function destroy(Request $request, Event $event, MediaService $media): RedirectResponse
    {
        abort_unless($event->isHostedBy($request->user()), 403);

        $media->delete($event->cover);
        $event->delete();

        return redirect()->route('events.index')->with('status', __('المناسبة اتشالت.'));
    }
}
