@extends('layouts.app', ['title' => __('بوست').' - '.$post->user->name])

@section('og')
    @include('partials.og', [
        'ogType' => 'article',
        'ogTitle' => $post->user->name.' - '.__('وصال'),
        'ogDescription' => $post->body ?: __('بوست من :name على وصال', ['name' => $post->user->name]),
        'ogImage' => $post->imageUrl(),
        'ogUrl' => route('posts.show', $post),
    ])
@endsection

@section('content')
<div class="space-y-5">
    @include('partials.post', ['post' => $post, 'showAll' => true])

    @if($post->original()->edited_at && $post->original()->revisions()->exists())
        <div class="glass p-4">
            <div class="flex items-center gap-2 mb-2">
                <x-icon name="edit" :size="18"/>
                <span class="font-bold">{{ __('سجل التعديلات') }}</span>
            </div>
            @foreach($post->original()->revisions()->limit(5)->get() as $revision)
                <div class="glass p-3 mb-2" style="font-size:.9rem">
                    <div class="muted" style="font-size:.75rem">{{ $revision->created_at?->diffForHumans() }}</div>
                    <div style="white-space:pre-wrap;word-break:break-word">{{ $revision->body }}</div>
                </div>
            @endforeach
        </div>
    @endif

    @if(($chats ?? collect())->isNotEmpty())
        <div class="glass p-4">
            <form method="POST" action="{{ route('posts.share', $post->original()) }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <x-icon name="send" :size="18"/>
                <span class="font-bold">{{ __('ابعت البوست في محادثة') }}</span>
                <select name="username" class="glass px-2 py-1" style="border-radius:10px;background:transparent;color:inherit">
                    @foreach($chats as $partner)
                        <option value="{{ $partner->username }}">{{ $partner->name }}</option>
                    @endforeach
                </select>
                <button class="btn" style="padding:.45rem 1.1rem">{{ __('ابعت') }}</button>
            </form>
        </div>
    @endif

    @if($likers->isNotEmpty())
        <div class="glass p-4">
            <div class="flex items-center gap-2 mb-3">
                <x-icon name="heart" :size="18"/>
                <span class="font-bold">{{ __('أعجب بالبوست') }}</span>
                <a href="{{ route('posts.likes', $post->original()) }}" class="muted text-sm">{{ $post->original()->likes->count() }}</a>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach($likers as $like)
                    @continue(! $like->user)
                    <a href="{{ route('profile.show', $like->user) }}" class="glass glass-hover flex items-center gap-2 px-2 py-1" style="border-radius:999px">
                        <img src="{{ $like->user->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
                        <span class="text-sm">{{ $like->user->name }}</span>
                    </a>
                @endforeach
            </div>
            @if($post->original()->likes->count() > $likers->count())
                <a href="{{ route('posts.likes', $post->original()) }}" class="muted text-xs mt-2 inline-block">
                    {{ __('و :n كمان', ['n' => $post->original()->likes->count() - $likers->count()]) }}
                </a>
            @endif
        </div>
    @endif

    @if(($reposters ?? collect())->isNotEmpty())
        <div class="glass p-4">
            <div class="flex items-center gap-2 mb-3">
                <x-icon name="repeat" :size="18"/>
                <span class="font-bold">{{ __('عملوا ريبوست') }}</span>
                <a href="{{ route('posts.reposts', $post->original()) }}" class="muted text-sm">{{ $post->original()->reposts->count() }}</a>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach($reposters as $share)
                    @continue(! $share->user)
                    <a href="{{ route('profile.show', $share->user) }}" class="glass glass-hover flex items-center gap-2 px-2 py-1" style="border-radius:999px">
                        <img src="{{ $share->user->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
                        <span class="text-sm">{{ $share->user->name }}</span>
                    </a>
                @endforeach
            </div>
            @if($post->original()->reposts->count() > $reposters->count())
                <a href="{{ route('posts.reposts', $post->original()) }}" class="muted text-xs mt-2 inline-block">
                    {{ __('و :n كمان', ['n' => $post->original()->reposts->count() - $reposters->count()]) }}
                </a>
            @endif
        </div>
    @endif
</div>
@endsection
