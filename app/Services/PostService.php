<?php

namespace App\Services;

use App\Events\PostReposted;
use App\Models\Post;
use App\Models\User;
use App\Repositories\Contracts\PostRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

class PostService
{
    public function __construct(
        private PostRepositoryInterface $posts,
        private MediaService $media,
    ) {}

    public function create(User $author, string $body, ?UploadedFile $image = null): Post
    {
        $post = $this->posts->create($author, [
            'body' => $body,
            'image' => $this->media->store($image, 'posts'),
        ]);

        $this->posts->syncHashtags($post, Post::extractHashtags($body));
        Cache::forget('trending');

        return $post;
    }

    public function delete(Post $post): void
    {
        $this->media->delete($post->image);
        $this->posts->delete($post);
    }

    /** @return 'created'|'removed' */
    public function toggleRepost(User $user, Post $post): string
    {
        if ($post->repost_of_id) {
            $post = $post->repostOf;
        }

        $existing = $this->posts->findRepost($user, $post);

        if ($existing) {
            $this->posts->delete($existing);

            return 'removed';
        }

        abort_if($post->user_id === $user->id, 422, __('مينفعش تعمل ريبوست لبوستك.'));

        $repost = $this->posts->createRepost($user, $post);

        PostReposted::dispatch($post, $repost, $user);

        return 'created';
    }
}
