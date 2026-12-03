<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        Report::create([
            'reporter_id' => $me->id,
            'reported_id' => $user->id,
            'reason' => $validated['reason'] ?? null,
        ]);

        return back()->with('status', __('وصل البلاغ، هنراجعه. ✅'));
    }
}
