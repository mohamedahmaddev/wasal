@extends('layouts.app', ['title' => __('أعجب بالبوست').' - '.$post->user->name])

@section('content')
<div class="space-y-5">
    <div class="glass p-4">
        <div class="flex items-center gap-2 mb-3">
            <x-icon name="heart" :size="18"/>
            <span class="font-bold">{{ __('أعجب بالبوست') }}</span>
            <span class="muted text-sm">{{ $likes->total() }}</span>
            <a href="{{ route('posts.show', $post) }}" class="ms-auto text-sm">{{ __('ارجع للبوست') }}</a>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach($likes as $like)
                @continue(! $like->user)
                <a href="{{ route('profile.show', $like->user) }}" class="glass glass-hover flex items-center gap-2 px-2 py-1" style="border-radius:999px">
                    <img src="{{ $like->user->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
                    <span class="text-sm {{ $like->user->nameClass(auth()->user()) }}">{{ $like->user->name }}</span>
                </a>
            @endforeach
        </div>
        @if($likes->isEmpty())
            <p class="muted text-sm">{{ __('محدش عمل لايك لسه.') }}</p>
        @endif
    </div>
    {{ $likes->links() }}
</div>
@endsection
