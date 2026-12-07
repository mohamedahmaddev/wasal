@extends('layouts.app', ['title' => __('بوست').' - '.$post->user->name])

@section('content')
<div class="space-y-5">
    @include('partials.post', ['post' => $post, 'showAll' => true])

    @if($likers->isNotEmpty())
        <div class="glass p-4">
            <div class="flex items-center gap-2 mb-3">
                <x-icon name="heart" :size="18"/>
                <span class="font-bold">{{ __('أعجب بالبوست') }}</span>
                <span class="muted text-sm">{{ $post->original()->likes->count() }}</span>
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
                <p class="muted text-xs mt-2">{{ __('و :n كمان', ['n' => $post->original()->likes->count() - $likers->count()]) }}</p>
            @endif
        </div>
    @endif
</div>
@endsection
