<?php

namespace App\Http\Controllers;

use App\Models\ChatPin;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pin or unpin one conversation. The website and the app both call this. */
class ChatPinController extends Controller
{
    public function state(Request $request, User $user): JsonResponse
    {
        return response()->json(['pinned' => ChatPin::has($request->user(), $user)]);
    }

    public function pin(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        ChatPin::firstOrCreate(['user_id' => $me->id, 'pinned_user_id' => $user->id]);

        return response()->json(['pinned' => true]);
    }

    public function unpin(Request $request, User $user): JsonResponse
    {
        ChatPin::where('user_id', $request->user()->id)->where('pinned_user_id', $user->id)->delete();

        return response()->json(['pinned' => false]);
    }
}
