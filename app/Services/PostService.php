<?php

namespace App\Services;

use App\Data\CreatePostData;
use App\Events\FeedPostCreated;
use App\Events\PostEngagement;
use App\Events\PostReposted;
use App\Models\Post;
use App\Models\User;
use App\Repositories\Contracts\PostRepositoryInterface;
use Illuminate\Support\Facades\Cache;

class PostService
{
    public function __construct(
        private PostRepositoryInterface $posts,
        private MediaService $media,
    ) {}

    public function create(User $author, CreatePostData $data): Post
    {
        $post = $this->posts->create($author, [
            'body' => $data->body,
            'image' => $this->media->store($data->image, 'posts'),
        ]);

        // Two answers or more make a poll; one answer is just text.
        if (count($data->pollOptions) >= 2) {
            $poll = $post->poll()->create(['ends_at' => $data->pollEndsAt]);

            foreach ($data->pollOptions as $position => $label) {
                $poll->options()->create(['label' => $label, 'position' => $position]);
            }
        }

        $this->posts->syncHashtags($post, Post::extractHashtags($data->body));
        Cache::forget('trending_ids');

        FeedPostCreated::dispatch($post);

        return $post;
    }

    /** Fix a typo in your own post. The interactions stay; only the words change. */
    public function update(Post $post, string $body): Post
    {
        if ((string) $post->body !== $body) {
            $post->recordRevision();
        }

        $post->update(['body' => $body, 'edited_at' => now()]);

        $this->posts->syncHashtags($post, Post::extractHashtags($body));
        Cache::forget('trending_ids');

        return $post;
    }

    public function delete(Post $post): void
    {
        $this->media->delete($post->image);
        $this->posts->delete($post);
    }

    /** @return 'created'|'removed' */
    public function toggleRepost(User $user, Post $post, ?string $caption = null): string
    {
        if ($post->repost_of_id) {
            $post = $post->repostOf;
        }

        $existing = $this->posts->findRepost($user, $post);

        if ($existing) {
            $this->posts->delete($existing);

            PostEngagement::dispatch($post->id, $user->id);

            return 'removed';
        }

        abort_if($post->user_id === $user->id, 422, __('مينفعش تعمل ريبوست لبوستك.'));

        $caption = trim((string) $caption);
        $repost = $this->posts->createRepost($user, $post, $caption === '' ? [] : ['body' => $caption]);

        PostReposted::dispatch($post, $repost, $user);
        PostEngagement::dispatch($post->id, $user->id);
        FeedPostCreated::dispatch($repost);

        return 'created';
    }
}
