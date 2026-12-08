<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\MediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    /** What is coming up on وصال. */
    public function index(): View
    {
        $events = Event::query()
            ->where('privacy', 'public')
            ->upcoming()
            ->with('host')
            ->withCount(['going as going_count', 'interested as interested_count'])
            ->paginate(12);

        return view('events.index', ['events' => $events]);
    }

    public function create(): View
    {
        return view('events.create');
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

    public function show(Request $request, Event $event): View
    {
        abort_if($event->privacy !== 'public' && $request->user()?->id !== $event->user_id, 404);

        $event->load('host')->loadCount(['going as going_count', 'interested as interested_count']);

        return view('events.show', [
            'event' => $event,
            'going' => $event->going()->with('user')->latest()->limit(24)->get(),
            'myStatus' => $event->statusFor($request->user()),
        ]);
    }

    public function join(Request $request, Event $event): RedirectResponse
    {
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
