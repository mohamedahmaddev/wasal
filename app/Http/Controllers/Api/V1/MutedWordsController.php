<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MutedWord;
use App\Services\MutedWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The hidden words, for the phone. The same rows the website writes. */
class MutedWordsController extends Controller
{
    public function index(Request $request, MutedWords $muted): JsonResponse
    {
        $rows = MutedWord::where('user_id', $request->user()->id)->orderBy('word')->get();

        return response()->json([
            'data' => $rows->map(fn (MutedWord $word) => [
                'id' => $word->id,
                'word' => $word->word,
            ])->all(),
            'max' => MutedWord::MAX_WORDS,
        ]);
    }

    public function store(Request $request, MutedWords $muted): JsonResponse
    {
        $data = $request->validate(
            ['word' => MutedWord::rule()],
            ['word.regex' => __('الكلمة دي فيها رموز مش مسموحة. حروف وأرقام بس.')],
        );

        if ($muted->full($request->user())) {
            throw ValidationException::withMessages([
                'word' => __('وصلت للحد الأقصى :max كلمة. شيل واحدة الأول.', ['max' => MutedWord::MAX_WORDS]),
            ]);
        }

        $word = $muted->add($request->user(), $data['word']);

        return response()->json(['data' => ['id' => $word->id, 'word' => $word->word]], 201);
    }

    public function destroy(Request $request, MutedWord $word, MutedWords $muted): JsonResponse
    {
        abort_unless($word->user_id === $request->user()->id, 403);
        $muted->remove($request->user(), $word->id);

        return response()->json(['ok' => true]);
    }
}
