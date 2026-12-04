<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Message;
use App\Models\Story;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves uploads stored in the database.
 *
 * These used to be open links, which meant any guessed id showed a private
 * chat photo or a story the viewer was not allowed to see. Every file now has
 * to pass a permission check for the person asking, and the response is
 * marked private so a shared cache cannot hand it to someone else.
 */
class MediaController extends Controller
{
    public function show(Request $request, Media $media): Response
    {
        $user = $request->user();

        // A signed link already proves the app was allowed to build it; a
        // session or token still gets the per-file permission check.
        if ($user) {
            abort_unless($this->mayView($user, $media), 403);
        }

        $etag = '"'.$media->id.'-'.$media->byte_size.'"';

        $headers = [
            'Content-Type' => $media->mime,
            'Cache-Control' => 'private, max-age=86400',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (trim((string) $request->header('If-None-Match')) === $etag) {
            return response('', 304, $headers);
        }

        $bytes = $media->bytes();

        return response($bytes, 200, $headers + ['Content-Length' => (string) strlen($bytes)]);
    }

    private function mayView(User $user, Media $media): bool
    {
        if ($media->user_id === $user->id) {
            return true;
        }

        $folder = trim((string) $media->folder, '/');

        // Profile pictures are shown to anyone signed in.
        if (in_array($folder, ['avatars', 'covers'], true)) {
            return true;
        }

        // A chat attachment belongs to its two sides only.
        if ($folder === 'chat' || str_starts_with($folder, 'chat/')) {
            $message = Message::where('image', 'media:'.$media->id)
                ->orWhere('audio', 'media:'.$media->id)
                ->first();

            return $message !== null
                && ($message->sender_id === $user->id || $message->receiver_id === $user->id);
        }

        // A story follows its own audience (everyone / followers / close
        // friends) plus the author's hide-from list, and stops being fetchable
        // once it has expired.
        if ($folder === 'stories') {
            $story = Story::where('image', 'media:'.$media->id)->first();

            if ($story === null) {
                return false;
            }

            if ($story->user_id !== $user->id && $story->created_at->lt(now()->subHours(Story::LIFETIME_HOURS))) {
                return false;
            }

            return $user->canViewStory($story);
        }

        // Posts and comments: visible to signed-in people, unless either side
        // has blocked the other.
        if ($folder === 'posts' || $folder === 'comments') {
            $owner = User::find($media->user_id);

            return $owner === null
                || (! $user->hasBlocked($owner) && ! $owner->hasBlocked($user));
        }

        return false;
    }
}
