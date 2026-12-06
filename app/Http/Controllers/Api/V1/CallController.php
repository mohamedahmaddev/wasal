<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\User;
use App\Services\CallService;
use App\Support\IceServers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Same calls, for the phone: a bearer token instead of a session cookie. */
class CallController extends Controller
{
    public function __construct(private readonly CallService $calls) {}

    /** Call history for the phone: who rang whom, how it ended, how long it lasted. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $filter = $request->query('filter') === 'missed' ? 'missed' : 'all';

        $rows = Call::with(['caller', 'callee'])
            ->where(fn ($q) => $q->where('caller_id', $user->id)->orWhere('callee_id', $user->id))
            ->when($filter === 'missed', fn ($q) => $q->where('callee_id', $user->id)->where('status', Call::STATUS_MISSED))
            ->latest('id')
            ->limit(60)
            ->get()
            ->map(function (Call $call) use ($user) {
                $other = $call->caller_id === $user->id ? $call->callee : $call->caller;
                $seconds = ($call->answered_at && $call->ended_at)
                    ? max(0, (int) $call->answered_at->diffInSeconds($call->ended_at))
                    : null;

                return [
                    'id' => $call->id,
                    'kind' => $call->kind,
                    'status' => $call->status,
                    'outgoing' => $call->caller_id === $user->id,
                    'seconds' => $seconds,
                    'created_at' => $call->created_at?->toIso8601String(),
                    'other' => [
                        'id' => $other?->id,
                        'name' => $other?->name,
                        'username' => $other?->username,
                        'avatar' => $other?->avatarUrl(),
                    ],
                ];
            })
            ->values();

        return response()->json(['calls' => $rows]);
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'max:255'],
            'kind' => ['required', 'in:audio,video'],
            'offer' => ['required', 'array'],
        ]);

        $callee = User::where('username', ltrim($data['to'], '@'))->firstOrFail();
        $call = $this->calls->start($request->user(), $callee, $data['kind'], $data['offer']);

        return response()->json(['call' => $call->toPayload()], 201);
    }

    public function answer(Request $request, Call $call): JsonResponse
    {
        $this->authorizeCall($call, $request);
        $data = $request->validate(['answer' => ['required', 'array']]);

        return response()->json(['call' => $this->calls->answer($call, $request->user(), $data['answer'])->toPayload()]);
    }

    public function decline(Request $request, Call $call): JsonResponse
    {
        $this->authorizeCall($call, $request);

        return response()->json(['call' => $this->calls->decline($call, $request->user())->toPayload()]);
    }

    public function ice(Request $request, Call $call): JsonResponse
    {
        $this->authorizeCall($call, $request);
        $data = $request->validate(['candidate' => ['required', 'array']]);
        $this->calls->candidate($call, $request->user(), $data['candidate']);

        return response()->json(['ok' => true]);
    }

    public function end(Request $request, Call $call): JsonResponse
    {
        $this->authorizeCall($call, $request);

        return response()->json(['call' => $this->calls->end($call, $request->user())->toPayload()]);
    }

    public function show(Request $request, Call $call): JsonResponse
    {
        $this->authorizeCall($call, $request);

        return response()->json(['call' => $call->load(['caller', 'callee'])->toPayload()]);
    }

    /** The app's calls tab was opened: clear the missed-call badge. */
    public function seen(Request $request): JsonResponse
    {
        $this->calls->markSeen($request->user());

        return response()->json(['ok' => true]);
    }

    public function pending(Request $request): JsonResponse
    {
        return response()->json(['calls' => $this->calls->pendingFor($request->user())]);
    }

    /** ICE servers for the browser: TURN credentials stay on the server. */
    public function iceServers(): JsonResponse
    {
        return response()->json(['ice_servers' => IceServers::all()]);
    }

    /** The other side's ICE candidates since `after`: the polling fallback. */
    public function candidates(Request $request, Call $call): JsonResponse
    {
        $this->authorizeCall($call, $request);
        $after = (int) $request->query('after', 0);

        return response()->json(['candidates' => $this->calls->candidatesFor($call, $request->user(), $after)]);
    }

    /** Only the two people on the call may see it or move it along. */
    private function authorizeCall(Call $call, Request $request): void
    {
        abort_unless($call->involves($request->user()->id), 403, __('المكالمة دي مش ليك.'));
    }
}
