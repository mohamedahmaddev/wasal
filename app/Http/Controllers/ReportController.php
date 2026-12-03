<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReportRequest;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function store(StoreReportRequest $request, User $user): RedirectResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        $validated = $request->validated();

        Report::create([
            'reporter_id' => $me->id,
            'reported_id' => $user->id,
            'reason' => $validated['reason'] ?? null,
        ]);

        return back()->with('status', __('وصل البلاغ، هنراجعه. ✅'));
    }
}
