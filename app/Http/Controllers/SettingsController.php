<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /** Settings: for now the blocked-accounts list, where blocking can be undone. */
    public function index(Request $request): View
    {
        $blocked = $request->user()->blockedUsers()->orderBy('name')->get();

        return view('settings.index', compact('blocked'));
    }
}
