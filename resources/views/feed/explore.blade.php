@extends('layouts.app', ['title' => __('استكشاف - وصال')])

@section('content')
<div class="space-y-5">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="compass" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('استكشاف') }}</h1>
            <p class="text-xs muted">{{ __('أحدث البوستات على وصال') }}</p>
        </div>
    </div>

    {{-- The app has had this strip above the explore feed; the website only
         ever showed the posts, so a new account had nothing to grab hold of. --}}
    @if($trending->isNotEmpty())
        <div class="glass p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-bold text-sm">{{ __('الهاشتاجات الترند') }}</h2>
                <a href="{{ route('hashtags.index') }}" class="text-xs" style="color:var(--acc)">{{ __('كل الهاشتاجات') }}</a>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach($trending as $tag)
                    <a href="{{ route('hashtags.show', $tag) }}"
                       class="glass px-3 py-1.5 text-xs"
                       style="border-radius:999px"
                       data-trending-tag="{{ $tag->name }}">#{{ $tag->name }} · {{ $tag->posts_count }}</a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="grid grid-cols-3 gap-2">
        <a href="{{ route('groups.index') }}" class="glass p-3 text-center text-xs flex flex-col items-center gap-2">
            <x-icon name="users" :size="20"/>{{ __('الجروبات') }}
        </a>
        <a href="{{ route('pages.index') }}" class="glass p-3 text-center text-xs flex flex-col items-center gap-2">
            <x-icon name="globe" :size="20"/>{{ __('الصفحات') }}
        </a>
        <a href="{{ route('search') }}" class="glass p-3 text-center text-xs flex flex-col items-center gap-2">
            <x-icon name="search" :size="20"/>{{ __('دوّر') }}
        </a>
    </div>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="compass" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('مفيش بوستات لسه.') }}</div>
            <div class="text-sm muted mb-5">{{ __('كن أول واحد ينشر حاجة على وصال.') }}</div>
            <a href="{{ route('feed') }}" class="btn"><x-icon name="send" :size="18"/>{{ __('اكتب بوست') }}</a>
        </div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
