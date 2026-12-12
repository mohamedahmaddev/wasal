<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Comment;
use App\Models\Message;
use App\Models\Post;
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
        } else {
            abort_unless($this->mayViewWithoutViewer($media), 403);
        }

        $etag = '"'.$media->id.'-'.$media->byte_size.'"';

        $mime = (string) $media->mime;
        // SVG is an image only by name: opened on its own it can carry script.
        // Uploads cannot produce one today, and this makes sure a row that got
        // in another way still comes back as a download, never as a page.
        $renderable = (str_starts_with($mime, 'image/')
            || str_starts_with($mime, 'audio/')
            || str_starts_with($mime, 'video/'))
            && ! in_array($mime, ['image/svg+xml', 'image/svg'], true);

        $headers = [
            // Anything else downloads as a plain file: a stored page or a
            // script must never run on this site's own address.
            'Content-Type' => $renderable ? $mime : 'application/octet-stream',
            'Content-Disposition' => $renderable ? 'inline' : 'attachment',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => $this->isAvatar($media) ? 'private, no-store' : 'private, max-age=86400',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (trim((string) $request->header('If-None-Match')) === $etag) {
            return response('', 304, $headers);
        }

        $bytes = $media->bytes();

        return response($bytes, 200, $headers + ['Content-Length' => (string) strlen($bytes)]);
    }

    /**
     * The rules that hold without knowing who is asking. A signed link is a
     * borrowed key: it must not keep a story alive after its day is over, or
     * hand back a picture whose post has been deleted.
     */
    /** A small copy of a picture is its own row; the owner is the original. */
    private function rootId(Media $media): int
    {
        $parent = Media::where('thumb_id', $media->id)->value('id');

        return (int) ($parent ?? $media->id);
    }

    private function isAvatar(Media $media): bool
    {
        return trim((string) $media->folder, '/') === 'avatars';
    }

    /** An old avatar can be retained for its owner without remaining public. */
    private function isCurrentAvatar(Media $media): bool
    {
        return User::where('avatar', 'media:'.$this->rootId($media))->exists();
    }

    private function mayViewWithoutViewer(Media $media): bool
    {
        if ($this->isAvatar($media)) {
            return $this->isCurrentAvatar($media);
        }

        $folder = trim((string) $media->folder, '/');

        if ($folder === 'stories' || str_starts_with($folder, 'stories/')) {
            $id = $this->rootId($media);
            $story = Story::where('image', 'media:'.$id)
                ->orWhere('video', 'media:'.$id)
                ->first();

            return $story !== null && $story->created_at->gte(now()->subHours(Story::LIFETIME_HOURS));
        }

        if ($folder === 'posts' || $folder === 'comments') {
            $id = $this->rootId($media);
            $alive = $folder === 'posts'
                ? Post::query()->where('image', 'media:'.$id)->exists()
                : Comment::where('audio', 'media:'.$id)->exists();

            return $alive;
        }

        return true;
    }

    private function mayView(User $user, Media $media): bool
    {
        if ($media->user_id === $user->id) {
            return true;
        }

        $folder = trim((string) $media->folder, '/');

        if ($this->isAvatar($media)) {
            return $this->isCurrentAvatar($media);
        }

        if ($folder === 'covers') {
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

        // An event cover follows the event: public ones are for everyone signed
        // in, a private one only for its host and the people they invited.
        if ($folder === 'events') {
            $event = \App\Models\Event::where('cover', 'media:'.$media->id)->first();

            return $event !== null && $event->canSee($user);
        }

        // A post picture or a comment's voice note follows the post's own door.
        // The block list alone was not enough: a picture written inside a closed
        // group, or on a private account's post, was fetchable by its id.
        if ($folder === 'posts' || $folder === 'comments') {
            $id = $this->rootId($media);
            $post = $folder === 'posts'
                ? \App\Models\Post::query()->where('image', 'media:'.$id)->first()
                : \App\Models\Comment::where('audio', 'media:'.$id)->first()?->post;

            if ($post === null) {
                return false;
            }

            $owner = $post->user;

            if ($owner !== null && ($user->hasBlocked($owner) || $owner->hasBlocked($user))) {
                return false;
            }

            return $post->visibleToViewer($user) && $post->containerAllows($user);
        }

        return false;
    }
}
