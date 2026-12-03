@extends('layouts.app', ['title' => __('ستوريات').' '.$profileUser->name])

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between">
        <a href="{{ route('profile.show', $profileUser) }}" class="flex items-center gap-3">
            <img src="{{ $profileUser->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
            <span class="font-bold text-gray-800">{{ $profileUser->name }}</span>
        </a>
        <a href="{{ route('feed') }}" class="text-gray-400 hover:text-gray-600">✕</a>
    </div>

    @forelse($stories as $story)
        <div class="bg-gray-900 rounded-2xl shadow overflow-hidden relative">
            @if($story->image)
                <img src="{{ $story->imageUrl() }}" class="w-full max-h-[70vh] object-contain" alt="">
            @endif
            @if($story->body)
                <div class="p-6 text-white text-lg text-center {{ $story->image ? 'absolute bottom-0 inset-x-0 bg-black/50' : '' }}">{{ $story->body }}</div>
            @endif
            <div class="absolute top-3 start-3 text-xs text-white/80 bg-black/40 rounded px-2 py-1">{{ $story->created_at->diffForHumans() }}</div>
            @if(auth()->id() === $story->user_id)
                <form method="POST" action="{{ route('stories.destroy', $story) }}" class="absolute top-3 end-3">
                    @csrf @method('DELETE')
                    <button class="text-xs text-white bg-red-500/80 rounded px-2 py-1">{{ __('مسح') }}</button>
                </form>
            @endif
        </div>
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">{{ __('مفيش ستوريات لسه.') }}</div>
    @endforelse
</div>
@endsection
