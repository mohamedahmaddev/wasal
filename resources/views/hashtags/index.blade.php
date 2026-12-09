@extends('layouts.app', ['title' => __('كل الهاشتاجات - وصال')])

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl font-bold flex items-center gap-2"><x-icon name="hash" :size="22"/>{{ __('كل الهاشتاجات') }}</h1>
        <span class="muted text-xs">{{ __(':n هاشتاج', ['n' => $hashtags->total()]) }}</span>
    </div>

    <form method="GET" action="{{ route('hashtags.index') }}" class="glass p-2 flex items-center gap-2">
        <x-icon name="search" :size="18" class="muted"/>
        <input name="q" value="{{ $q }}" placeholder="{{ __('دوّر على هاشتاج') }}" class="flex-1" style="background:transparent;border:0;outline:none">
        <button class="btn" style="padding:.45rem 1rem">{{ __('دوّر') }}</button>
    </form>

    @if($following->isNotEmpty())
        <div class="glass p-4">
            <div class="flex items-center gap-2 mb-3">
                <x-icon name="hash" :size="18"/>
                <span class="font-bold">{{ __('بتتابعها') }}</span>
                <span class="muted text-xs">{{ __(':n هاشتاج', ['n' => $following->count()]) }}</span>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach($following as $tag)
                    <a href="{{ route('hashtags.show', $tag) }}" class="glass glass-hover px-3 py-1 text-sm" style="border-radius:999px" dir="auto">#{{ $tag->name }}</a>
                @endforeach
            </div>
        </div>
    @endif

    @forelse($hashtags as $tag)
        <a href="{{ route('hashtags.show', $tag) }}" class="glass glass-hover p-4 flex items-center gap-3">
            <span class="w-10 h-10 rounded-full flex items-center justify-center" style="background:var(--soft);color:var(--acc)"><x-icon name="hash" :size="18"/></span>
            <span class="flex-1 min-w-0">
                <span class="font-bold" dir="auto">#{{ $tag->name }}</span>
                <span class="block text-xs muted">{{ __(':n بوست', ['n' => $tag->posts_count]) }}</span>
            </span>
            <x-icon name="chev-l" :size="18"/>
        </a>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="hash" :size="26"/></div>
            @if($q !== '')
                <div class="font-bold mb-1">{{ __('مفيش هاشتاج بالاسم ده.') }}</div>
                <div class="text-sm muted mb-5">{{ __('جرّب كلمة تانية، أو شوف كل الهاشتاجات.') }}</div>
                <a href="{{ route('hashtags.index') }}" class="btn"><x-icon name="hash" :size="18"/>{{ __('كل الهاشتاجات') }}</a>
            @else
                <div class="font-bold mb-1">{{ __('لسه مفيش هاشتاجات.') }}</div>
                <div class="text-sm muted mb-5">{{ __('أول ما حد يكتب #حاجة في بوست، هتلاقيها هنا.') }}</div>
                <a href="{{ route('feed') }}" class="btn"><x-icon name="home" :size="18"/>{{ __('رجوع للرئيسية') }}</a>
            @endif
        </div>
    @endforelse

    {{ $hashtags->links() }}
</div>
@endsection
