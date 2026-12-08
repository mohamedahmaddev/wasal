<?php

namespace App\Http\Controllers;

use App\Models\MutedWord;
use App\Services\MutedWords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The hidden words, kept from the settings page. */
class MutedWordsController extends Controller
{
    public function store(Request $request, MutedWords $muted): RedirectResponse
    {
        $data = $request->validate(
            ['word' => MutedWord::rule()],
            ['word.regex' => __('الكلمة دي فيها رموز مش مسموحة. حروف وأرقام بس.')],
        );

        if ($muted->full($request->user())) {
            return back()->withErrors([
                'word' => __('وصلت للحد الأقصى :max كلمة. شيل واحدة الأول.', ['max' => MutedWord::MAX_WORDS]),
            ]);
        }

        $muted->add($request->user(), $data['word']);

        return back()->with('status', __('اتحفظت. البوستات اللي فيها الكلمة دي مش هتظهر لك في الفيد.'));
    }

    public function destroy(Request $request, MutedWord $word, MutedWords $muted): RedirectResponse
    {
        abort_unless($word->user_id === $request->user()->id, 403);

        $muted->remove($request->user(), $word->id);

        return back()->with('status', __('شيلناها. هترجع تشوف البوستات اللي فيها الكلمة دي.'));
    }
}
