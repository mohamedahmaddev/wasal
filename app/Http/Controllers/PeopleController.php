<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Everyone on the platform, in one place. Search only helps when you know a
 * name; this is how you find people you have never heard of yet.
 */
class PeopleController extends Controller
{
    public function __invoke(Request $request): View
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));
        $blocked = $me->blockedUserIds();

        $people = User::query()
            ->realAccounts()
            ->where('id', '!=', $me->id)
            ->whereNotIn('id', $blocked)
            ->when($q !== '', fn ($query) => $query->where(function ($inner) use ($q) {
                $like = \App\Support\ArabicSearch::like($q);
                $inner->whereRaw(\App\Support\ArabicSearch::column('name').' like ?', [$like])
                    ->orWhereRaw(\App\Support\ArabicSearch::column('username').' like ?', [$like])
                    ->orWhereRaw(\App\Support\ArabicSearch::column('bio').' like ?', [$like]);
            }))
            ->withCount('followers')
            ->orderByDesc('followers_count')
            ->orderByDesc('id')
            ->paginate(24)
            ->withQueryString();

        return view('people.index', [
            'people' => $people,
            'q' => $q,
            'followingIds' => $me->following()->pluck('users.id')->all(),
        ]);
    }
}
