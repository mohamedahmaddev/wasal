<?php

namespace App\Services;

use App\Events\PostReposted;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PostService
{
    public function create(User $author, string $body, ?UploadedFile $image = null): Post
    {
        $post = $author->posts()->create([
            'body' => $body,
            'image' => $image?->store('posts', 'public'),
        ]);

        $tagIds = collect(Post::extractHashtags($body))
            ->map(fn (string $tag) => Hashtag::firstOrCreate(['name' => $tag])->id);

        $post->hashtags()->sync($tagIds);

        return $post;
    }

    public function delete(Post $post): void
    {
        if ($post->image) {
            Storage::disk('public')->delete($post->image);
        }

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
