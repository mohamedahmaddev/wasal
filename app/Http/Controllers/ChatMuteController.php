<?php

namespace App\Http\Controllers;

use App\Models\ChatMute;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Mute or unmute one conversation. The website and the app both call this. */
class ChatMuteController extends Controller
{
    public function state(Request $request, User $user): JsonResponse
    {
        return response()->json(['muted' => ChatMute::has($request->user(), $user)]);
    }

    public function mute(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        ChatMute::firstOrCreate(['user_id' => $me->id, 'muted_user_id' => $user->id]);

        return response()->json(['muted' => true]);
    }

    public function unmute(Request $request, User $user): JsonResponse
    {
        ChatMute::where('user_id', $request->user()->id)->where('muted_user_id', $user->id)->delete();

        return response()->json(['muted' => false]);
    }
}
