<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PostPollController extends Controller
{
    /** Pick an option, or move my vote to another one while the poll is open. */
    public function vote(Request $request, Post $post): RedirectResponse
    {
        $poll = $post->original()->poll()->with('options')->firstOrFail();
        abort_if($poll->isClosed(), 403, __('الاستطلاع قفل.'));

        $data = $request->validate(['option' => ['required', 'integer']]);
        $option = $poll->options->firstWhere('id', (int) $data['option']);
        abort_if($option === null, 404);

        $poll->votes()->updateOrCreate(
            ['user_id' => $request->user()->id],
            ['post_poll_option_id' => $option->id],
        );

        return back()->with('status', __('صوتك اتسجل ✅'));
    }
}
