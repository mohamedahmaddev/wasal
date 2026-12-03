@php($p = $post->repostOf ?? $post)
<article class="glass p-5 fade-up">
    @if($post->repostOf)
        <div class="text-xs mb-3 font-semibold flex items-center gap-2" style="color:var(--acc)">
            <x-icon name="repeat" :size="16"/>
            <a href="{{ route('profile.show', $post->user) }}">{{ $post->user->name }}</a> {{ __('أعاد النشر') }}
        </div>
    @endif

    <div class="flex items-center justify-between mb-3">
        <a href="{{ route('profile.show', $p->user) }}" class="flex items-center gap-3 min-w-0">
            <img src="{{ $p->user->avatarUrl() }}" class="w-11 h-11 rounded-full object-cover" alt="">
            <div class="min-w-0">
                <div class="font-bold truncate">{{ $p->user->name }}</div>
                <div class="text-xs muted" dir="ltr">{{ '@'.$p->user->username }} · {{ $p->created_at->diffForHumans() }}</div>
            </div>
        </a>
        @if(auth()->id() === $post->user_id)
            <form method="POST" action="{{ route('posts.destroy', $post) }}" onsubmit="return confirm('{{ __('تمسح البوست؟') }}')">
                @csrf @method('DELETE')
                <button class="ib" style="color:#fb7185;width:38px;height:38px" title="{{ __('مسح') }}"><x-icon name="trash" :size="18"/></button>
            </form>
        @endif
    </div>

    @if($p->body)
        <a href="{{ route('posts.show', $p) }}" class="block"><p class="mb-3 leading-8" style="word-break:break-word">{!! $p->linkedBody() !!}</p></a>
    @endif
    @if($p->image)
        <img src="{{ $p->imageUrl() }}" class="postimg mb-3" alt="" loading="lazy">
    @endif

    <div class="flex items-center gap-2 flex-wrap">
        <form method="POST" action="{{ route('posts.like', $p) }}" data-like>
            @csrf
            <button class="ab like {{ $p->isLikedBy(auth()->user()) ? 'on' : '' }}"><x-icon name="heart" :size="18"/><span class="count">{{ $p->likes->count() }}</span></button>
        </form>
        <a href="{{ route('posts.show', $p) }}" class="ab"><x-icon name="comment" :size="18"/>{{ $p->comments->count() }}</a>
        @if(auth()->id() !== $p->user_id)
            <form method="POST" action="{{ route('posts.repost', $p) }}">@csrf<button class="ab"><x-icon name="repeat" :size="18"/>{{ $p->reposts->count() }}</button></form>
        @else
            <span class="ab" style="opacity:.6;cursor:default"><x-icon name="repeat" :size="18"/>{{ $p->reposts->count() }}</span>
        @endif
    </div>

    <div class="mt-4 space-y-2">
        @foreach((($showAll ?? false) ? $p->comments : $p->comments->take(3)) as $comment)
            @include('partials.comment', ['comment' => $comment, 'post' => $p])
        @endforeach
        <form method="POST" action="{{ route('posts.comments.store', $p) }}" class="flex gap-2 items-center">
            @csrf
            <input name="body" required placeholder="{{ __('اكتب تعليق...') }}" class="flex-1 text-sm" style="border-radius:999px">
            <button class="ib grad" style="color:var(--onacc)" title="{{ __('تعليق') }}"><x-icon name="send" :size="18"/></button>
        </form>
    </div>
</article>
