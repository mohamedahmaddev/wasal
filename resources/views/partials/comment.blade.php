<div class="flex items-start gap-2 text-sm bg-gray-50 rounded-lg p-2" data-comment-id="{{ $comment->id }}">
    <img src="{{ $comment->user->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
    <div class="flex-1">
        <a href="{{ route('profile.show', $comment->user) }}" class="font-bold text-gray-700">{{ $comment->user->name }}</a>
        <span class="text-gray-700">{{ $comment->body }}</span>
    </div>
    @if(auth()->id() === $comment->user_id || auth()->id() === $post->user_id)
        <form method="POST" action="{{ route('comments.destroy', $comment) }}" data-comment-delete>
            @csrf @method('DELETE')
            <button class="muted hover:opacity-70" title="x"><x-icon name="x" :size="14"/></button>
        </form>
    @endif
</div>
