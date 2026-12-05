<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\User;
use App\Services\CallService;
use App\Support\IceServers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The website's half of calling. Everything returns JSON: the page keeps a
 * WebRTC connection open in the browser and talks to these routes in the
 * background, so a call never reloads the page.
 */
class CallController extends Controller
{
    public function __construct(private readonly CallService $calls) {}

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
