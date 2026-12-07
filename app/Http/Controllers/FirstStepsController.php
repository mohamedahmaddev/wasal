<?php

namespace App\Http\Controllers;

use App\Services\FirstStepsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Hide or bring back the first-steps card on the home page. */
class FirstStepsController extends Controller
{
    public function __construct(private FirstStepsService $steps) {}

    public function hide(Request $request): RedirectResponse
    {
        $this->steps->hide($request->user());

        return back()->with('status', __('خفينا خطواتك الأولى.'));
    }

    public function restore(Request $request): RedirectResponse
    {
        $this->steps->restore($request->user());

        return back()->with('status', __('رجّعنا خطواتك الأولى.'));
    }
}
