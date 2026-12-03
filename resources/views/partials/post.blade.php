<div class="bg-white rounded-2xl shadow p-5">
    <div class="flex items-center justify-between mb-3">
        <a href="{{ route('profile.show', $post->user) }}" class="flex items-center gap-3">
            <img src="{{ $post->user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
            <div>
                <div class="font-bold text-gray-800">{{ $post->user->name }}</div>
                <div class="text-xs text-gray-400" dir="ltr">{{ '@'.$post->user->username }} · {{ $post->created_at->diffForHumans() }}</div>
            </div>
        </a>
        @if(auth()->id() === $post->user_id)
            <form method="POST" action="{{ route('posts.destroy', $post) }}" onsubmit="return confirm('تمسح البوست؟')">
                @csrf @method('DELETE')
                <button class="text-red-400 hover:text-red-600 text-sm">مسح</button>
            </form>
        @endif
    </div>

    <p class="text-gray-800 whitespace-pre-line mb-3">{{ $post->body }}</p>

    @if($post->image)
        <img src="{{ $post->imageUrl() }}" class="rounded-xl w-full object-cover max-h-96 mb-3" alt="">
    @endif

    <div class="flex items-center gap-6 border-t pt-3 text-sm">
        <form method="POST" action="{{ route('posts.like', $post) }}">
            @csrf
            <button class="flex items-center gap-1 {{ $post->isLikedBy(auth()->user()) ? 'text-red-500' : 'text-gray-500' }} hover:text-red-500">
                {{ $post->isLikedBy(auth()->user()) ? '❤️' : '🤍' }} {{ $post->likes->count() }}
            </button>
        </form>
        <span class="text-gray-500">💬 {{ $post->comments->count() }}</span>
    </div>

    <div class="mt-3 space-y-2">
        @foreach($post->comments->take(3) as $comment)
            <div class="flex items-start gap-2 text-sm bg-gray-50 rounded-lg p-2">
                <img src="{{ $comment->user->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
                <div class="flex-1">
                    <a href="{{ route('profile.show', $comment->user) }}" class="font-bold text-gray-700">{{ $comment->user->name }}</a>
                    <span class="text-gray-700">{{ $comment->body }}</span>
                </div>
                @if(auth()->id() === $comment->user_id || auth()->id() === $post->user_id)
                    <form method="POST" action="{{ route('comments.destroy', $comment) }}">
                        @csrf @method('DELETE')
                        <button class="text-red-300 hover:text-red-500 text-xs">×</button>
                    </form>
                @endif
            </div>
        @endforeach
        <form method="POST" action="{{ route('posts.comments.store', $post) }}" class="flex gap-2">
            @csrf
            <input name="body" required placeholder="اكتب تعليق..." class="flex-1 border rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500">
            <button class="bg-teal-700 text-white rounded-lg px-4 text-sm hover:bg-teal-800">تعليق</button>
        </form>
    </div>
</div>
