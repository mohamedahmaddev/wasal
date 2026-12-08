<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What is coming up, and answering it, for the app. */
class EventController extends Controller
{
    public function index(): JsonResponse
    {
        $events = Event::query()
            ->where('privacy', 'public')
            ->upcoming()
            ->with('host')
            ->withCount(['going as going_count', 'interested as interested_count'])
            ->limit(30)
            ->get();

        return response()->json([
            'data' => $events->map(fn (Event $event) => self::event($event, auth()->user()))->values(),
        ]);
    }

    public function show(Request $request, Event $event): JsonResponse
    {
        abort_if($event->privacy !== 'public' && $request->user()?->id !== $event->user_id, 404);

        return response()->json(['data' => self::event(self::loaded($event), $request->user())]);
    }

    public function join(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', 'in:going,interested']]);

        $event->attendees()->updateOrCreate(
            ['user_id' => $request->user()->id],
            ['status' => $data['status'] ?? 'going'],
        );

        return response()->json(['data' => self::event(self::loaded($event), $request->user())]);
    }

    public function leave(Request $request, Event $event): JsonResponse
    {
        $event->attendees()->where('user_id', $request->user()->id)->delete();

        return response()->json(['data' => self::event(self::loaded($event), $request->user())]);
    }

    private static function loaded(Event $event): Event
    {
        return $event->fresh()->load('host')->loadCount([
            'going as going_count',
            'interested as interested_count',
        ]);
    }

    /** @return array<string, mixed> */
    public static function event(Event $event, ?User $me): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'place' => $event->place,
            'starts_at' => $event->starts_at?->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'cover' => $event->coverUrl(),
            'host' => $event->host ? new UserResource($event->host) : null,
            'going' => $event->going_count ?? $event->going()->count(),
            'interested' => $event->interested_count ?? $event->interested()->count(),
            'my_status' => $event->statusFor($me),
        ];
    }
}
