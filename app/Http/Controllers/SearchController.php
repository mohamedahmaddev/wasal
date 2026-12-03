<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $blockedIds = $request->user()->blockedUserIds();

        $users = $q === ''
            ? collect()
            : User::where(fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%"))
                ->whereNotIn('id', $blockedIds)
                ->paginate(20);

        return view('feed.search', ['users' => $users, 'q' => $q]);
    }
}
