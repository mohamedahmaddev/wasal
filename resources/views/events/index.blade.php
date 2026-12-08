@extends('layouts.app', ['title' => __('المناسبات')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="clock" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('المناسبات') }}</h1>
            <p class="text-xs muted">{{ __('اللي جاي على وصال') }}</p>
        </div>
        @auth
            <a href="{{ route('events.create') }}" class="btn" style="padding:.55rem 1.1rem"><x-icon name="plus" :size="16"/>{{ __('اعمل مناسبة') }}</a>
        @endauth
    </div>

    @forelse($events as $event)
        <a href="{{ route('events.show', $event) }}" class="glass glass-hover p-4 block">
            <div class="flex items-start gap-3">
                @if($event->cover)
                    <img src="{{ $event->coverUrl() }}" class="w-20 h-20 rounded-2xl object-cover shrink-0" alt="">
                @else
                    <span class="ib shrink-0" style="width:64px;height:64px"><x-icon name="clock" :size="26"/></span>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="font-bold truncate">{{ $event->title }}</div>
                    <div class="text-xs muted mt-1 flex items-center gap-1"><x-icon name="clock" :size="13"/>{{ $event->starts_at->translatedFormat('D j M · g:i A') }}</div>
                    @if($event->place)
                        <div class="text-xs muted mt-1 flex items-center gap-1"><x-icon name="pin" :size="13"/>{{ $event->place }}</div>
                    @endif
                    <div class="text-xs muted mt-1 flex items-center gap-1"><x-icon name="users" :size="13"/>{{ __('جاي: :count', ['count' => $event->going_count]) }} · {{ __('مهتمين: :count', ['count' => $event->interested_count]) }}</div>
                </div>
            </div>
        </a>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="clock" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('لسه مفيش مناسبات قدامنا.') }}</div>
            <div class="text-sm muted mb-5">{{ __('أول ما حد يعمل مناسبة هتلاقيها هنا.') }}</div>
            @auth
                <a href="{{ route('events.create') }}" class="btn"><x-icon name="plus" :size="18"/>{{ __('اعمل مناسبة') }}</a>
            @endauth
        </div>
    @endforelse

    {{ $events->withQueryString()->links() }}
</div>
@endsection
