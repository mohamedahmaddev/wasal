<?php

namespace App\Http\Controllers;

use App\Services\MentionInbox;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MentionController extends Controller
{
    /**
     * Everywhere someone wrote @my_name: posts and comments in one list.
     *
     * The bell rings once for a mention and then it is gone in a busy account,
     * so the names have a page of their own.
     */
    public function index(Request $request, MentionInbox $inbox): View
    {
        return view('mentions.index', [
            'mentions' => $inbox->for($request->user()),
        ]);
    }
}
