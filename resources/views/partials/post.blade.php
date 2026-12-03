@php($p = $post->repostOf ?? $post)
<div class="bg-white rounded-2xl shadow p-5">
    @if($post->repostOf)
        <div class="text-xs text-teal-700 mb-3 font-bold">
            🔁 <a href="{{ route('profile.show', $post->user) }}" class="hover:underline">{{ $post->user->name }}</a> {{ __('أعاد النشر') }}
        </div>
    @endif

    <div class="flex items-center justify-between mb-3">
        <a href="{{ route('profile.show', $p->user) }}" class="flex items-center gap-3">
            <img src="{{ $p->user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
            <div>
                <div class="font-bold text-gray-800">{{ $p->user->name }}</div>
                <div class="text-xs text-gray-400" dir="ltr">{{ '@'.$p->user->username }} · {{ $p->created_at->diffForHumans() }}</div>
            </div>
        </a>
        @if(auth()->id() === $post->user_id)
            <form method="POST" action="{{ route('posts.destroy', $post) }}" onsubmit="return confirm('{{ __('تمسح البوست؟') }}')">
                @csrf @method('DELETE')
                <button class="text-red-400 hover:text-red-600 text-sm">{{ __('مسح') }}</button>
            </form>
        @endif
    </div>

    @if($p->body)
        <a href="{{ route('posts.show', $p) }}" class="block">
            <p class="text-gray-800 mb-3">{!! $p->linkedBody() !!}</p>
        </a>
    @endif

    @if($p->image)
        <img src="{{ $p->imageUrl() }}" class="rounded-xl w-full object-cover max-h-96 mb-3" alt="">
    @endif

    <div class="flex items-center gap-6 border-t pt-3 text-sm">
        <form method="POST" action="{{ route('posts.like', $p) }}">
            @csrf
            <button class="flex items-center gap-1 {{ $p->isLikedBy(auth()->user()) ? 'text-red-500' : 'text-gray-500' }} hover:text-red-500">
                {{ $p->isLikedBy(auth()->user()) ? '❤️' : '🤍' }} {{ $p->likes->count() }}
            </button>
        </form>
        <a href="{{ route('posts.show', $p) }}" class="text-gray-500">💬 {{ $p->comments->count() }}</a>
        @if(auth()->id() !== $p->user_id)
            <form method="POST" action="{{ route('posts.repost', $p) }}">
                @csrf
                <button class="text-gray-500 hover:text-teal-600">🔁 {{ $p->reposts->count() }}</button>
            </form>
        @else
            <span class="text-gray-400">🔁 {{ $p->reposts->count() }}</span>
        @endif
    </div>

    <div class="mt-3 space-y-2">
        @foreach((($showAll ?? false) ? $p->comments : $p->comments->take(3)) as $comment)
            @include('partials.comment', ['comment' => $comment, 'post' => $p])
        @endforeach
        <form method="POST" action="{{ route('posts.comments.store', $p) }}" class="flex gap-2">
            @csrf
            <input name="body" required placeholder="{{ __('اكتب تعليق...') }}" class="flex-1 border rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500">
            <button class="bg-teal-700 text-white rounded-lg px-4 text-sm hover:bg-teal-800">{{ __('تعليق') }}</button>
        </form>
    </div>
</div>
