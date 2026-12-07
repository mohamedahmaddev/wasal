@extends('layouts.app', ['title' => __('المحفوظات - وصال')])

@section('content')
<div class="space-y-4">
    <div class="glass p-5">
        <h1 class="text-xl font-bold flex items-center gap-2"><x-icon name="archive" :size="22"/>{{ __('المحفوظات') }}</h1>
        <p class="muted text-sm mt-1">{{ __('البوستات اللي حفظتها من قايمة البوست، بترتيب آخر حفظ.') }}</p>
    </div>

    <form method="GET" action="{{ route('posts.saved') }}" class="glass p-2 flex items-center gap-2">
        <x-icon name="search" :size="18" class="muted"/>
        <input name="q" value="{{ $q }}" autocomplete="off" class="flex-1" style="border-radius:999px" placeholder="{{ __('دوّر في المحفوظات...') }}" aria-label="{{ __('دوّر في المحفوظات') }}">
        @if($q !== '')
            <a href="{{ route('posts.saved') }}" class="ib" style="width:36px;height:36px" title="{{ __('إغلاق') }}"><x-icon name="x" :size="16"/></a>
        @endif
        <button class="ib" style="width:36px;height:36px" title="{{ __('دوّر') }}" aria-label="{{ __('دوّر') }}"><x-icon name="search" :size="16"/></button>
    </form>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="glass p-6 text-center muted">{{ $q !== '' ? __('مفيش حاجة محفوظة فيها «:q».', ['q' => $q]) : __('مفيش حاجة محفوظة لسه. افتح قايمة أي بوست واضغط «حفظ البوست».') }}</div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
