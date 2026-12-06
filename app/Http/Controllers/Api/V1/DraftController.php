<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PostDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The unsent post, shared by the website and the app. Used by both through the same rules. */
class DraftController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $draft = PostDraft::where('user_id', $request->user()->id)->first();

        return response()->json(['draft' => $draft ? [
            'body' => $draft->body,
            'updated_at' => $draft->updated_at?->toIso8601String(),
        ] : null]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:'.PostDraft::MAX_LENGTH]]);
        $body = trim((string) ($data['body'] ?? ''));

        // An emptied box means no draft, so a blank one is never kept around.
        if ($body === '') {
            PostDraft::where('user_id', $request->user()->id)->delete();

            return response()->json(['draft' => null]);
        }

        $draft = PostDraft::updateOrCreate(['user_id' => $request->user()->id], ['body' => $body]);

        return response()->json(['draft' => [
            'body' => $draft->body,
            'updated_at' => $draft->updated_at?->toIso8601String(),
        ]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        PostDraft::where('user_id', $request->user()->id)->delete();

        return response()->json(['ok' => true]);
    }
}
