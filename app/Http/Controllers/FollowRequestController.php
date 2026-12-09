<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\InteractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** People asking to follow a private account, and the owner answering them. */
class FollowRequestController extends Controller
{
    public function index(Request $request): View
    {
        return view('profile.requests', [
            'requests' => $request->user()->followRequests()->orderByDesc('follow_requests.created_at')->paginate(20),
        ]);
    }

    public function accept(Request $request, User $user, InteractionService $interactions): RedirectResponse
    {
        $interactions->acceptFollowRequest($request->user(), $user);

        return back()->with('status', __('قبلت طلب :name.', ['name' => $user->name]));
    }

    public function reject(Request $request, User $user, InteractionService $interactions): RedirectResponse
    {
        $interactions->rejectFollowRequest($request->user(), $user);

        return back()->with('status', __('رفضت طلب :name.', ['name' => $user->name]));
    }
}
