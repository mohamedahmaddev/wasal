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
