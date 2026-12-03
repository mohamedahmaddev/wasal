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

        $users = $q === ''
            ? collect()
            : User::where('name', 'like', "%{$q}%")
                ->orWhere('username', 'like', "%{$q}%")
                ->paginate(20);

        return view('feed.search', ['users' => $users, 'q' => $q]);
    }
}
