<?php

namespace App\Http\Controllers;

use App\Models\ChatArchive;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Archive or restore one conversation. The website and the app both call this. */
class ChatArchiveController extends Controller
{
    public function state(Request $request, User $user): JsonResponse
    {
        return response()->json(['archived' => ChatArchive::at($request->user(), $user) !== null]);
    }

    public function archive(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        ChatArchive::archive($me, $user);

        return $this->done($request, true);
    }

    public function unarchive(Request $request, User $user): JsonResponse|RedirectResponse
    {
        ChatArchive::unarchive($request->user(), $user);

        return $this->done($request, false);
    }

    private function done(Request $request, bool $archived): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['archived' => $archived]);
        }

        return back()->with('status', $archived ? __('اتأرشفت المحادثة.') : __('رجعت المحادثة.'));
    }
}
