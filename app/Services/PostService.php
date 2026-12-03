<?php

namespace App\Services;

use App\Events\PostReposted;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

class PostService
{
    public function __construct(private MediaService $media) {}

    public function create(User $author, string $body, ?UploadedFile $image = null): Post
    {
        $post = $author->posts()->create([
            'body' => $body,
            'image' => $this->media->store($image, 'posts'),
        ]);

        $tagIds = collect(Post::extractHashtags($body))
            ->map(fn (string $tag) => Hashtag::firstOrCreate(['name' => $tag])->id);

        $post->hashtags()->sync($tagIds);
        Cache::forget('trending');

        return $post;
    }

    public function delete(Post $post): void
    {
        $this->media->delete($post->image);

        $post->delete();
    }

    /** @return 'created'|'removed' */
    public function toggleRepost(User $user, Post $post): string
    {
        // Reposts always point at the original post.
        if ($post->repost_of_id) {
            $post = $post->repostOf;
        }

        $existing = Post::where('user_id', $user->id)->where('repost_of_id', $post->id)->first();

        if ($existing) {
            $existing->delete();

            return 'removed';
        }

        abort_if($post->user_id === $user->id, 422, __('مينفعش تعمل ريبوست لبوستك.'));

        $repost = Post::create([
            'user_id' => $user->id,
            'body' => '',
            'repost_of_id' => $post->id,
        ]);

        PostReposted::dispatch($post, $repost, $user);

        return 'created';
    }
}
