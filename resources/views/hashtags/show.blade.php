@extends('layouts.app', ['title' => '#'.$hashtag->name])

@section('content')
<div class="space-y-5">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="hash" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold" dir="auto">#{{ $hashtag->name }}</h1>
            <p class="text-xs muted">{{ $posts->total() }} {{ __('بوست بالهاشتاج ده') }} · {{ $followers }} {{ __('متابع') }}</p>
        </div>
        <form method="POST" action="{{ route('hashtags.follow', $hashtag) }}">
            @csrf
            <button class="btn {{ $following ? 'btn-soft on' : '' }}" title="{{ $following ? __('إلغاء متابعة الهاشتاج') : __('متابعة الهاشتاج') }}">
                <x-icon :name="$following ? 'check' : 'plus'" :size="16"/>{{ $following ? __('بتتابع') : __('تابع') }}
            </button>
        </form>
    </div>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="hash" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('مفيش بوستات بالهاشتاج ده لسه.') }}</div>
            <div class="text-sm muted mb-5">{{ __('أول ما حد يكتب #'.$hashtag->name.' هيظهر هنا.') }}</div>
            <a href="{{ route('explore') }}" class="btn"><x-icon name="compass" :size="18"/>{{ __('استكشف بوستات تانية') }}</a>
        </div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
